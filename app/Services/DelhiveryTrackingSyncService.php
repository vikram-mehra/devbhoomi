<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\OrderTrackingEvent;
use App\Models\Shipment;
use App\Models\ShipmentTrackingEvent;
use App\Services\Courier\Support\StatusMapper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class DelhiveryTrackingSyncService
{
    public function __construct(protected DelhiveryService $delhivery)
    {
    }

    /**
     * Persist a Delhivery webhook payload. Unknown AWBs are ignored (200 to Delhivery).
     *
     * @param  array<string, mixed>  $payload
     */
    public function applyWebhook(array $payload): bool
    {
        $shipment = $this->delhivery->extractShipment($payload);
        if (! $shipment) {
            Log::info('Delhivery webhook ignored: no shipment object.');

            return false;
        }

        $order = $this->findOrderForShipment($shipment);
        if (! $order) {
            Log::info('Delhivery webhook ignored: no matching order.', [
                'awb' => $shipment['AWB'] ?? null,
                'reference' => $shipment['ReferenceNo'] ?? null,
            ]);

            return false;
        }

        return $this->applyShipment($order, $shipment, 'webhook');
    }

    /**
     * @return array{ok: bool, error: ?string, status: ?string}
     */
    public function pollOrder(Order $order, bool $force = false): array
    {
        $awb = $order->awb();
        if (! $awb) {
            return $this->pollResult(false, 'missing_awb');
        }

        if (! $force && ! $order->needsDelhiveryPoll()) {
            return $this->pollResult(false, 'skipped_recent');
        }

        if (! $this->delhivery->enabled()) {
            return $this->pollResult(false, 'missing_token');
        }

        $order->forceFill(['delhivery_last_attempt_at' => now()])->save();

        $result = $this->delhivery->fetchShipmentByWaybill($awb);
        if (! $result['ok'] || ! $result['shipment']) {
            return $this->pollResult(false, $result['error'] ?? 'not_found');
        }

        $this->applyShipment($order->fresh() ?: $order, $result['shipment'], 'poll');
        $status = is_array($result['shipment']['Status'] ?? null) ? $result['shipment']['Status'] : [];

        return $this->pollResult(true, null, trim((string) ($status['Status'] ?? '')) ?: 'Updated');
    }

    /**
     * @return array{ok: bool, error: ?string, status: ?string}
     */
    public function pollResult(bool $ok, ?string $error = null, ?string $status = null): array
    {
        return ['ok' => $ok, 'error' => $error, 'status' => $status];
    }

    public function pollErrorMessage(?string $error): string
    {
        return match ($error) {
            'missing_token' => __('Delhivery API token is not configured.'),
            'unauthorized' => __('Delhivery rejected the API token. Check test/live credentials.'),
            'invalid_awb' => __('Delhivery says this AWB is invalid.'),
            'not_found' => __('Delhivery has no shipment for this AWB yet.'),
            'http_error' => __('Delhivery tracking API returned an error.'),
            'timeout_or_network' => __('Could not reach Delhivery. Check the API URL and network.'),
            'missing_awb' => __('No AWB / waybill is saved on this order.'),
            'skipped_recent' => __('Tracking was checked recently. Try again in a few minutes.'),
            'invalid_response' => __('Delhivery returned an unexpected response.'),
            default => $error ? (string) $error : __('Delhivery did not return tracking.'),
        };
    }

    /**
     * @return Collection<int, Order>
     */
    public function staleInTransitOrders(int $limit = 40): Collection
    {
        return Order::query()
            ->whereNotNull('tracking_id')
            ->where('tracking_id', '!=', '')
            ->whereNotIn('status', ['delivered', 'cancelled', 'returned'])
            ->where(function ($query) {
                $query->whereNull('delhivery_last_attempt_at')
                    ->orWhere('delhivery_last_attempt_at', '<=', now()->subHours(2));
            })
            ->orderBy('delhivery_last_attempt_at')
            ->limit($limit)
            ->get();
    }

    public function resetStoredTracking(Order $order): void
    {
        $order->trackingEvents()->delete();
        $order->forceFill([
            'delhivery_status' => null,
            'delhivery_status_type' => null,
            'delhivery_location' => null,
            'delhivery_origin' => null,
            'delhivery_destination' => null,
            'delhivery_expected_delivery' => null,
            'delhivery_last_synced_at' => null,
            'delhivery_last_attempt_at' => null,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $shipment
     */
    public function applyShipment(Order $order, array $shipment, string $source): bool
    {
        $status = is_array($shipment['Status'] ?? null) ? $shipment['Status'] : [];
        $statusName = trim((string) ($status['Status'] ?? ''));
        $statusType = strtoupper(trim((string) ($status['StatusType'] ?? '')));
        $location = trim((string) ($status['StatusLocation'] ?? ''));
        $awb = trim((string) ($shipment['AWB'] ?? $order->awb() ?? ''));

        $expected = $shipment['ExpectedDeliveryDate'] ?? ($shipment['PromisedDeliveryDate'] ?? null);
        $expectedAt = null;
        if ($expected) {
            try {
                $expectedAt = Carbon::parse((string) $expected);
            } catch (\Throwable $e) {
                $expectedAt = null;
            }
        }

        $order->forceFill([
            'delhivery_status' => $statusName !== '' ? $statusName : $order->delhivery_status,
            'delhivery_status_type' => $statusType !== '' ? $statusType : $order->delhivery_status_type,
            'delhivery_location' => $location !== '' ? $location : $order->delhivery_location,
            'delhivery_origin' => trim((string) ($shipment['Origin'] ?? '')) ?: $order->delhivery_origin,
            'delhivery_destination' => trim((string) ($shipment['Destination'] ?? '')) ?: $order->delhivery_destination,
            'delhivery_expected_delivery' => $expectedAt ?: $order->delhivery_expected_delivery,
            'delhivery_last_synced_at' => now(),
            'delhivery_last_attempt_at' => now(),
        ]);

        if ($awb !== '' && trim((string) $order->tracking_id) === '') {
            $order->tracking_id = $awb;
        }
        if (! $order->courier_name) {
            $order->courier_name = 'Delhivery';
        }

        $this->syncOrderStatus($order, $statusType, $statusName);
        $order->save();

        $this->storeEvents($order, $shipment, $source, $awb);
        $this->syncCourierShipment($order, $shipment, $statusName, $statusType, $awb, $source);

        if ($source === 'webhook' && $this->delhivery->shipmentIndicatesStorePickup($shipment)) {
            $this->sendDispatchMailOnPickup($order->fresh() ?: $order);
        }

        return true;
    }

    protected function sendDispatchMailOnPickup(Order $order): void
    {
        if ($order->dispatched_mail_sent_at) {
            return;
        }

        try {
            app(OrderDispatchMailService::class)->sendIfDispatched($order, false);
        } catch (\Throwable $e) {
            Log::error('Automatic dispatch email after Delhivery pickup failed.', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'error' => $e->getMessage(),
            ]);
            report($e);
        }
    }

    /**
     * @param  array<string, mixed>  $shipment
     */
    protected function findOrderForShipment(array $shipment): ?Order
    {
        $awb = trim((string) ($shipment['AWB'] ?? ''));
        $reference = trim((string) ($shipment['ReferenceNo'] ?? ''));

        if ($awb !== '') {
            $order = Order::query()->where('tracking_id', $awb)->first();
            if ($order) {
                return $order;
            }

            $shipmentRow = Shipment::query()
                ->where(function ($query) use ($awb) {
                    $query->where('awb', $awb)->orWhere('tracking_number', $awb);
                })
                ->orderByDesc('id')
                ->first();
            if ($shipmentRow) {
                return $shipmentRow->order;
            }
        }

        if ($reference !== '') {
            return Order::query()->where('order_number', $reference)->first();
        }

        return null;
    }

    protected function syncOrderStatus(Order $order, string $statusType, string $statusName): void
    {
        if (in_array($order->status, ['cancelled', 'returned'], true)) {
            return;
        }

        $mapped = $this->delhivery->mapStatus($statusType, $statusName);
        $rank = [
            'pending' => 1,
            'confirmed' => 2,
            'processing' => 3,
            'packed' => 4,
            'shipped' => 5,
            'delivered' => 6,
            'returned' => 6,
            'cancelled' => 6,
        ];

        $current = $rank[$order->status] ?? 0;
        $next = $rank[$mapped] ?? 0;
        if ($next <= $current) {
            return;
        }

        $order->status = $mapped;
        if ($mapped === 'shipped' && ! $order->shipped_at) {
            $order->shipped_at = now();
        }
        if ($mapped === 'delivered' && ! $order->delivered_at) {
            $order->delivered_at = now();
            $order->delivery_date = now()->toDateString();
        }
    }

    /**
     * @param  array<string, mixed>  $shipment
     */
    protected function storeEvents(Order $order, array $shipment, string $source, string $awb): void
    {
        $rows = [];
        foreach ($shipment['Scans'] ?? [] as $row) {
            $detail = is_array($row['ScanDetail'] ?? null) ? $row['ScanDetail'] : (is_array($row) ? $row : []);
            $title = trim((string) ($detail['Scan'] ?? ($detail['ScanType'] ?? '')));
            if ($title === '') {
                continue;
            }
            $rows[] = [
                'status' => $title,
                'status_type' => strtoupper(trim((string) ($detail['ScanType'] ?? ''))),
                'location' => trim((string) ($detail['ScannedLocation'] ?? '')),
                'instructions' => trim((string) ($detail['Instructions'] ?? '')),
                'scanned_at' => $detail['ScanDateTime'] ?? ($detail['StatusDateTime'] ?? null),
            ];
        }

        if ($rows === []) {
            $status = is_array($shipment['Status'] ?? null) ? $shipment['Status'] : [];
            $title = trim((string) ($status['Status'] ?? ''));
            if ($title !== '') {
                $rows[] = [
                    'status' => $title,
                    'status_type' => strtoupper(trim((string) ($status['StatusType'] ?? ''))),
                    'location' => trim((string) ($status['StatusLocation'] ?? '')),
                    'instructions' => trim((string) ($status['Instructions'] ?? '')),
                    'scanned_at' => $status['StatusDateTime'] ?? null,
                ];
            }
        }

        foreach ($rows as $row) {
            $scannedAt = null;
            if (! empty($row['scanned_at'])) {
                try {
                    $scannedAt = Carbon::parse((string) $row['scanned_at']);
                } catch (\Throwable $e) {
                    $scannedAt = null;
                }
            }

            $fingerprint = sha1(implode('|', [
                $order->id,
                $awb,
                $row['status'],
                $row['location'],
                $scannedAt ? $scannedAt->toIso8601String() : '',
            ]));

            OrderTrackingEvent::query()->firstOrCreate(
                [
                    'order_id' => $order->id,
                    'fingerprint' => $fingerprint,
                ],
                [
                    'awb' => $awb !== '' ? $awb : null,
                    'status' => $row['status'],
                    'status_type' => $row['status_type'] !== '' ? $row['status_type'] : null,
                    'location' => $row['location'] !== '' ? $row['location'] : null,
                    'instructions' => $row['instructions'] !== '' ? $row['instructions'] : null,
                    'scanned_at' => $scannedAt,
                    'source' => $source,
                ]
            );
        }
    }

    /**
     * Keep the order-list Shipment column in sync with Delhivery tracking.
     *
     * @param  array<string, mixed>  $shipmentPayload
     */
    protected function syncCourierShipment(
        Order $order,
        array $shipmentPayload,
        string $statusName,
        string $statusType,
        string $awb,
        string $source
    ): void {
        $mapped = StatusMapper::delhivery($statusName, $statusType);
        $row = $this->resolveShipmentRow($order, $awb);

        if (! $row) {
            $row = Shipment::create([
                'order_id' => $order->id,
                'courier_partner' => 'delhivery',
                'awb' => $awb !== '' ? $awb : null,
                'tracking_number' => $awb !== '' ? $awb : null,
                'status' => $mapped,
                'delivered_at' => $mapped === ShipmentStatus::DELIVERED ? now() : null,
                'raw_response' => ['source' => $source],
            ]);
        } else {
            $payload = [
                'status' => $mapped,
                'failure_reason' => null,
            ];
            if ($awb !== '') {
                $payload['awb'] = $awb;
                $payload['tracking_number'] = $awb;
            }
            if (! $row->courier_partner) {
                $payload['courier_partner'] = 'delhivery';
            }
            if ($mapped === ShipmentStatus::DELIVERED && ! $row->delivered_at) {
                $payload['delivered_at'] = now();
            }
            $row->forceFill($payload)->save();
        }

        $this->storeShipmentEvents($row, $shipmentPayload, $mapped, $statusName);
    }

    protected function resolveShipmentRow(Order $order, string $awb): ?Shipment
    {
        if ($awb !== '') {
            $match = Shipment::query()
                ->where('order_id', $order->id)
                ->where(function ($query) use ($awb) {
                    $query->where('awb', $awb)->orWhere('tracking_number', $awb);
                })
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->first();
            if ($match) {
                return $match;
            }
        }

        return $order->latestShipment()->first();
    }

    /**
     * @param  array<string, mixed>  $shipmentPayload
     */
    protected function storeShipmentEvents(Shipment $shipment, array $shipmentPayload, string $mappedStatus, string $statusName): void
    {
        $scans = $shipmentPayload['Scans'] ?? [];
        if (! is_array($scans) || $scans === []) {
            $this->rememberShipmentEvent(
                $shipment,
                $mappedStatus,
                $statusName,
                trim((string) data_get($shipmentPayload, 'Status.StatusLocation', '')),
                now()
            );

            return;
        }

        foreach ($scans as $row) {
            $detail = is_array($row['ScanDetail'] ?? null) ? $row['ScanDetail'] : (is_array($row) ? $row : []);
            $title = trim((string) ($detail['Scan'] ?? ($detail['ScanType'] ?? '')));
            if ($title === '') {
                continue;
            }
            $eventTime = null;
            if (! empty($detail['ScanDateTime']) || ! empty($detail['StatusDateTime'])) {
                try {
                    $eventTime = Carbon::parse((string) ($detail['ScanDateTime'] ?? $detail['StatusDateTime']));
                } catch (\Throwable $e) {
                    $eventTime = null;
                }
            }
            $this->rememberShipmentEvent(
                $shipment,
                StatusMapper::delhivery($title, (string) ($detail['ScanType'] ?? '')),
                $title,
                trim((string) ($detail['ScannedLocation'] ?? '')),
                $eventTime
            );
        }
    }

    protected function rememberShipmentEvent(
        Shipment $shipment,
        string $status,
        string $courierStatus,
        string $location,
        $eventTime
    ): void {
        $time = $eventTime ?: now();
        $exists = ShipmentTrackingEvent::query()
            ->where('shipment_id', $shipment->id)
            ->where('courier_status', $courierStatus !== '' ? $courierStatus : null)
            ->where('location', $location !== '' ? $location : null)
            ->where('event_time', $time)
            ->exists();
        if ($exists) {
            return;
        }

        ShipmentTrackingEvent::create([
            'shipment_id' => $shipment->id,
            'status' => $status,
            'courier_status' => $courierStatus !== '' ? $courierStatus : null,
            'location' => $location !== '' ? $location : null,
            'event_time' => $time,
        ]);
    }
}
