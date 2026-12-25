<?php

namespace App\Services\Courier\Adapters;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Services\Courier\Clients\ShadowfaxClient;
use App\Services\Courier\DTOs\AddressData;
use App\Services\Courier\DTOs\LabelResult;
use App\Services\Courier\DTOs\ServiceabilityResult;
use App\Services\Courier\DTOs\ShipmentRequest;
use App\Services\Courier\DTOs\ShipmentResult;
use App\Services\Courier\DTOs\TrackingResult;
use App\Services\Courier\Exceptions\ShipmentCreationException;
use App\Services\Courier\Support\CourierHttp;
use App\Services\Courier\Support\StatusMapper;

class ShadowfaxAdapter extends AbstractCourierAdapter
{
    protected ShadowfaxClient $client;

    public function __construct(array $config, ?ShadowfaxClient $client = null)
    {
        parent::__construct($config);
        $this->client = $client ?: new ShadowfaxClient($config);
    }

    public function key(): string
    {
        return 'shadowfax';
    }

    public function createShipment(ShipmentRequest $request): ShipmentResult
    {
        try {
            $response = $this->client->createOrder($this->buildOrderPayload($request));
        } catch (\Throwable $e) {
            return ShipmentResult::fail($request->orderId, $request->orderNumber, $this->safeMessage($e), 'api_error');
        }

        return $this->mapCreateResponse($request, $response);
    }

    public function cancelShipment(Shipment $shipment): ShipmentResult
    {
        $awb = $shipment->trackingNumber();
        if (! $awb) {
            return ShipmentResult::fail((int) $shipment->order_id, (string) optional($shipment->order)->order_number, 'Missing AWB.', 'missing_awb');
        }

        try {
            $response = $this->client->cancel($awb);
        } catch (\Throwable $e) {
            return ShipmentResult::fail((int) $shipment->order_id, (string) optional($shipment->order)->order_number, $this->safeMessage($e), 'api_error');
        }

        return new ShipmentResult(true, (int) $shipment->order_id, optional($shipment->order)->order_number, $shipment->shipment_id, $awb, null, null, ShipmentStatus::CANCELLED, 'Cancelled', null, $response);
    }

    public function trackShipment(string $awb): TrackingResult
    {
        try {
            $response = $this->client->track($awb);
        } catch (\Throwable $e) {
            return new TrackingResult(false, $awb, null, null, null, $this->safeMessage($e));
        }

        $data = $this->dataBag($response);
        $statusName = (string) (
            $data['status_display']
            ?? $data['current_status']
            ?? $data['status']
            ?? $data['order_status']
            ?? data_get($response, 'current_status')
            ?? ''
        );
        $events = $this->mapEvents($response);
        $lastEvent = $events !== [] ? $events[array_key_last($events)] : [];
        $location = (string) (
            $data['location']
            ?? $data['current_location']
            ?? ($lastEvent['location'] ?? '')
            ?? ''
        );

        return new TrackingResult(
            true,
            (string) ($this->extractAwb($response) ?: $awb),
            $this->normalizeTrackingStatus($statusName),
            $statusName !== '' ? $statusName : null,
            $location !== '' ? $location : null,
            null,
            $events,
            $response
        );
    }

    public function generateLabel(Shipment $shipment): LabelResult
    {
        $awb = $shipment->trackingNumber();
        if (! $awb) {
            return new LabelResult(false, null, 'Missing AWB.');
        }

        try {
            $response = $this->client->packingSlip($awb);
        } catch (\Throwable $e) {
            return new LabelResult(false, null, $this->safeMessage($e));
        }

        $url = (string) (
            data_get($response, 'data.label_url')
            ?: data_get($response, 'data.packing_slip_url')
            ?: data_get($response, 'label_url')
            ?: data_get($response, 'packing_slip_url')
            ?: ''
        );

        return new LabelResult($url !== '', $url !== '' ? $url : null, $url !== '' ? null : 'Label URL missing.', $response);
    }

    public function checkServiceability(string $pincode, float $weight, string $paymentMethod): ServiceabilityResult
    {
        $pickup = preg_replace('/\D+/', '', (string) config('couriers.pickup.pincode', '')) ?? '';
        if ($pickup === '') {
            $pickup = $pincode;
        }

        try {
            $response = $this->client->serviceability($pickup, $pincode);
        } catch (\Throwable $e) {
            return new ServiceabilityResult(false, $this->safeMessage($e));
        }

        $ok = (bool) (
            data_get($response, 'data.serviceable')
            ?? data_get($response, 'serviceable')
            ?? data_get($response, 'data.is_serviceable')
            ?? false
        );

        return new ServiceabilityResult($ok, $ok ? 'Serviceable' : 'Not serviceable', $response);
    }

    /**
     * Shadowfax push callback, e.g.
     * {"awb_number":"SF610198449AAA","order_id":"100001","event_timestamp":"2023-05-18 16:22:13",
     *  "current_location":"CHN_Ambattur_EXP","comments":"Item Delivered","status":"Delivered","event":"delivered"}
     * "status" is the display text and "event" the status code; both are used for mapping.
     */
    public function parseWebhook(array $payload): TrackingResult
    {
        $awb = trim((string) (
            $payload['awb_number']
            ?? $payload['awb']
            ?? data_get($payload, 'data.awb_number')
            ?? ''
        ));
        $statusName = trim((string) (
            $payload['status']
            ?? $payload['current_status']
            ?? $payload['status_display']
            ?? data_get($payload, 'data.current_status')
            ?? data_get($payload, 'data.status')
            ?? ''
        ));
        $eventCode = trim((string) (
            $payload['event']
            ?? $payload['status_id']
            ?? data_get($payload, 'data.event')
            ?? ''
        ));
        if ($statusName === '' && $eventCode !== '') {
            $statusName = ucwords(str_replace('_', ' ', $eventCode));
        }
        $location = trim((string) ($payload['current_location'] ?? $payload['location'] ?? data_get($payload, 'data.current_location') ?? ''));
        $comments = trim((string) ($payload['comments'] ?? $payload['remarks'] ?? ''));
        $eventTime = trim((string) ($payload['event_timestamp'] ?? $payload['timestamp'] ?? $payload['created'] ?? ''));

        $status = ($statusName !== '' || $eventCode !== '')
            ? $this->normalizeTrackingStatus($statusName, $eventCode !== '' ? $eventCode : null)
            : null;

        $events = [];
        if ($statusName !== '') {
            $events[] = [
                'status' => $status,
                'courier_status' => $statusName,
                'description' => $comments !== '' ? $comments : $statusName,
                'location' => $location,
                'event_time' => $eventTime !== '' ? $eventTime : null,
            ];
        }

        return new TrackingResult(
            $awb !== '',
            $awb !== '' ? $awb : null,
            $status,
            $statusName !== '' ? $statusName : null,
            $location !== '' ? $location : null,
            $awb !== '' ? null : 'Unrecognized Shadowfax webhook.',
            $events,
            $payload
        );
    }

    public function normalizeTrackingStatus(string $courierStatus, ?string $statusType = null): string
    {
        return StatusMapper::shadowfax($courierStatus, $statusType);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildOrderPayload(ShipmentRequest $request): array
    {
        $weightKg = max(0.1, round((float) $request->package->weight, 3));
        $paymentMode = $request->isCod() ? 'COD' : 'Prepaid';
        $cod = $request->isCod() ? round($request->codAmount, 2) : 0.0;
        $value = round($request->orderValue, 2);

        $payload = [
            'order_type' => 'marketplace',
            'order_details' => [
                'client_order_id' => $request->orderNumber,
                'actual_weight' => $weightKg,
                'volumetric_weight' => $weightKg,
                'product_value' => $value,
                'payment_mode' => $paymentMode,
                'cod_amount' => $cod,
                'total_amount' => $value,
            ],
            'pickup_details' => $this->addressPayload($request->shipper),
            'drop_details' => $this->addressPayload($request->consignee),
            'customer_details' => $this->addressPayload($request->consignee),
            'return_details' => array_merge($this->addressPayload($request->shipper), [
                'return_type' => 'origin',
            ]),
            'product_details' => $this->productDetails($request, $value),
        ];

        $warehouseId = trim((string) ($this->config['warehouse_id'] ?? ''));
        if ($warehouseId !== '') {
            $payload['warehouse_id'] = is_numeric($warehouseId) ? (int) $warehouseId : $warehouseId;
        }

        return $payload;
    }

    /**
     * One SKU entry per order line. Shadowfax reads the quantity from
     * additional_details.quantity and treats price as the UNIT price; the old
     * payload sent a single line with a top-level "quantity" (not part of their
     * schema) and the whole order value as price, so every order showed qty 1.
     *
     * @return list<array<string, mixed>>
     */
    protected function productDetails(ShipmentRequest $request, float $orderValue): array
    {
        $invoiceNo = $request->invoiceNumber ?: $request->orderNumber;
        $lines = [];

        foreach ($request->items as $item) {
            $qty = max(1, (int) $item['qty']);
            $lines[] = [
                'sku_name' => $item['name'],
                'sku_id' => $item['sku'],
                'price' => round((float) $item['unit_price'], 2),
                'quantity' => $qty,
                'hsn_code' => $item['hsn'] ?: $request->hsnCode,
                'invoice_no' => $invoiceNo,
                'additional_details' => [
                    'quantity' => $qty,
                ],
            ];
        }

        if ($lines !== []) {
            return $lines;
        }

        // Fallback when no order lines are available: one combined line.
        $qty = max(1, (int) $request->package->quantity);

        return [[
            'sku_name' => $request->productDescription,
            'sku_id' => $request->orderNumber,
            'price' => round($orderValue / $qty, 2),
            'quantity' => $qty,
            'hsn_code' => $request->hsnCode,
            'invoice_no' => $invoiceNo,
            'additional_details' => [
                'quantity' => $qty,
            ],
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    protected function addressPayload(AddressData $address): array
    {
        return [
            'name' => $address->name,
            'contact' => $address->phone,
            'phone' => $address->phone,
            'address_line_1' => $address->line(),
            'address_line_2' => (string) $address->addressLine2,
            'city' => $address->city,
            'state' => $address->state,
            'pincode' => $address->pincode,
        ];
    }

    /**
     * @param  array<string, mixed>  $response
     */
    protected function mapCreateResponse(ShipmentRequest $request, array $response): ShipmentResult
    {
        $awb = $this->extractAwb($response);
        $shipmentId = (string) (
            data_get($response, 'data.sfx_order_id')
            ?: data_get($response, 'data.order_id')
            ?: data_get($response, 'sfx_order_id')
            ?: data_get($response, 'order_id')
            ?: $awb
        );

        if ($awb === '') {
            return ShipmentResult::fail(
                $request->orderId,
                $request->orderNumber,
                $this->createFailureMessage($response),
                'create_failed',
                $response
            );
        }

        $label = (string) (
            data_get($response, 'data.label_url')
            ?: data_get($response, 'label_url')
            ?: ''
        );

        return ShipmentResult::ok(
            $request->orderId,
            $request->orderNumber,
            $awb,
            $response,
            $shipmentId !== '' ? $shipmentId : $awb,
            $label !== '' ? $label : null
        );
    }

    /**
     * @param  array<string, mixed>  $response
     */
    protected function extractAwb(array $response): string
    {
        $candidates = [
            data_get($response, 'order_details.awb_number'),
            data_get($response, 'data.awb_number'),
            data_get($response, 'data.awb'),
            data_get($response, 'data.awbNumber'),
            data_get($response, 'awb_number'),
            data_get($response, 'awb'),
            data_get($response, 'awbNumber'),
        ];

        foreach ($candidates as $value) {
            $awb = trim((string) $value);
            if ($awb !== '') {
                return $awb;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $response
     */
    protected function createFailureMessage(array $response): string
    {
        $hint = CourierHttp::errorHint($response);
        if ($hint !== '') {
            return $hint;
        }

        $nested = data_get($response, 'data.message') ?: data_get($response, 'errors.0');
        if (is_string($nested) && trim($nested) !== '') {
            return trim($nested);
        }

        return 'Shadowfax shipment creation failed.';
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    protected function dataBag(array $response): array
    {
        if (is_array($response['order_details'] ?? null)) {
            return $response['order_details'];
        }

        $data = $response['data'] ?? null;

        return is_array($data) ? $data : $response;
    }

    /**
     * @param  array<string, mixed>  $response
     * @return list<array<string, mixed>>
     */
    protected function mapEvents(array $response): array
    {
        $scans = $response['tracking_details']
            ?? data_get($response, 'data.tracking_details')
            ?? data_get($response, 'data.scans')
            ?? data_get($response, 'scans')
            ?? [];

        if (! is_array($scans)) {
            return [];
        }

        $events = [];
        foreach ($scans as $scan) {
            if (! is_array($scan)) {
                continue;
            }
            $status = (string) ($scan['status'] ?? $scan['status_display'] ?? $scan['event'] ?? $scan['remark'] ?? '');
            $events[] = [
                'status' => $status !== '' ? $this->normalizeTrackingStatus($status) : null,
                'courier_status' => $status !== '' ? $status : null,
                'description' => (string) ($scan['remarks'] ?? $scan['comment'] ?? $status),
                'location' => (string) ($scan['location'] ?? $scan['city'] ?? ''),
                'event_time' => $scan['created'] ?? $scan['event_time'] ?? $scan['timestamp'] ?? $scan['created_at'] ?? null,
            ];
        }

        return $events;
    }

    protected function safeMessage(\Throwable $e): string
    {
        if ($e instanceof ShipmentCreationException) {
            return $e->getMessage();
        }

        $hint = trim($e->getMessage());
        if ($hint !== '' && ! preg_match('/token|password|secret|authorization/i', $hint)) {
            return $hint;
        }

        return 'Courier request failed. Please try again or check courier configuration.';
    }
}
