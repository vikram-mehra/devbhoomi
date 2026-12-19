<?php

namespace App\Http\Controllers;

use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\OrderTrackingEvent;
use App\Models\Shipment;
use App\Services\Courier\CourierManager;
use App\Services\Courier\CourierResolver;
use App\Services\Courier\DTOs\TrackingResult;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Status push from couriers (Shadowfax, Blue Dart). URL to register with the courier:
 *   https://devbhoominaturals.com/webhooks/couriers/shadowfax?token=<SHADOWFAX_WEBHOOK_TOKEN>
 * Every call is written to storage/logs/courier-YYYY-MM-DD.log so you can see
 * whether the courier is actually calling and what happened.
 */
class CourierWebhookController extends Controller
{
    public function handle(Request $request, string $courier, CourierResolver $resolver, CourierManager $manager): Response
    {
        $courier = strtolower(trim($courier));
        $log = Log::channel('courier');

        if (! $this->tokenMatches($request, $courier)) {
            $log->warning('Courier webhook rejected: token missing or wrong.', [
                'courier' => $courier,
                'ip' => $request->ip(),
                'has_header_token' => $request->hasHeader('X-Webhook-Token'),
                'has_query_token' => $request->query->has('token'),
            ]);

            return response('Unauthorized', 401);
        }

        $payload = $request->all();

        try {
            $adapter = $resolver->resolve($courier);
            $result = $adapter->parseWebhook($payload);

            if (! $result->success || ! $result->awb) {
                $log->warning('Courier webhook ignored: no AWB in payload.', [
                    'courier' => $courier,
                    'keys' => array_keys($payload),
                ]);

                return response('Success', 200);
            }

            $shipment = $this->findOrCreateShipment($courier, $result->awb);

            if (! $shipment) {
                $log->warning('Courier webhook: AWB not found on any order.', [
                    'courier' => $courier,
                    'awb' => $result->awb,
                    'status' => $result->courierStatus,
                ]);

                return response('Success', 200);
            }

            $manager->applyTracking($shipment, $result);

            // Delhivery has its own sync for the order's scan history; other couriers
            // write it here so it shows under "Stored scan history" on the order page.
            if ($courier !== 'delhivery' && $shipment->order) {
                $this->storeOrderEvents($shipment->order, $courier, $result);
            }

            $log->info('Courier webhook applied.', [
                'courier' => $courier,
                'awb' => $result->awb,
                'order_id' => $shipment->order_id,
                'courier_status' => $result->courierStatus,
                'mapped_status' => $result->status,
            ]);
        } catch (\Throwable $e) {
            report($e);
            $log->error('Courier webhook failed.', [
                'courier' => $courier,
                'error' => $e->getMessage(),
            ]);
        }

        return response('Success', 200);
    }

    /**
     * Find the shipment for this AWB. If the AWB was typed onto an order by hand
     * (no shipment record yet), create a shipment record for that order so the
     * update can be applied.
     */
    protected function findOrCreateShipment(string $courier, string $awb): ?Shipment
    {
        $shipment = Shipment::query()
            ->where('awb', $awb)
            ->orWhere('tracking_number', $awb)
            ->latest('id')
            ->first();

        if ($shipment) {
            return $shipment;
        }

        $order = Order::query()->where('tracking_id', $awb)->latest('id')->first();
        if (! $order) {
            return null;
        }

        return Shipment::query()->firstOrCreate(
            ['request_reference' => substr('WEBHOOK-'.strtoupper($courier).'-'.$awb, 0, 80)],
            [
                'order_id' => $order->id,
                'courier_partner' => $courier,
                'awb' => $awb,
                'tracking_number' => $awb,
                'status' => ShipmentStatus::CREATED,
            ]
        );
    }

    protected function storeOrderEvents(Order $order, string $courier, TrackingResult $result): void
    {
        foreach ($result->events as $event) {
            $status = trim((string) ($event['courier_status'] ?? $result->courierStatus ?? ''));
            if ($status === '') {
                continue;
            }
            $location = trim((string) ($event['location'] ?? ''));
            $description = trim((string) ($event['description'] ?? ''));

            $scannedAt = null;
            if (! empty($event['event_time'])) {
                try {
                    $scannedAt = Carbon::parse((string) $event['event_time'], 'Asia/Kolkata');
                } catch (\Throwable $e) {
                    $scannedAt = null;
                }
            }
            $scannedAt = $scannedAt ?: now();

            $fingerprint = sha1(implode('|', [$order->id, $result->awb, $status, $location, $scannedAt->toIso8601String()]));

            OrderTrackingEvent::query()->firstOrCreate(
                ['order_id' => $order->id, 'fingerprint' => $fingerprint],
                [
                    'awb' => $result->awb,
                    'status' => $status,
                    'status_type' => $result->status,
                    'location' => $location !== '' ? $location : null,
                    'instructions' => $description !== '' && strcasecmp($description, $status) !== 0 ? $description : null,
                    'scanned_at' => $scannedAt,
                    'source' => $courier.'_webhook',
                ]
            );
        }
    }

    protected function tokenMatches(Request $request, string $courier): bool
    {
        $expected = trim((string) config('couriers.partners.'.$courier.'.webhook_token'));
        if ($expected === '') {
            return true;
        }

        $provided = trim((string) (
            $request->header('X-Webhook-Token')
            ?: $request->query('token')
            ?: ''
        ));

        return $provided !== '' && hash_equals($expected, $provided);
    }
}
