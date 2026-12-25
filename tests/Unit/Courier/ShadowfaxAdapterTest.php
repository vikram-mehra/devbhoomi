<?php

namespace Tests\Unit\Courier;

use App\Enums\ShipmentStatus;
use App\Services\Courier\Adapters\ShadowfaxAdapter;
use App\Services\Courier\DTOs\AddressData;
use App\Services\Courier\DTOs\PackageData;
use App\Services\Courier\DTOs\ShipmentRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShadowfaxAdapterTest extends TestCase
{
    public function test_missing_token_returns_clear_error(): void
    {
        $adapter = new ShadowfaxAdapter([
            'api_url' => 'https://dale.shadowfax.in',
            'api_token' => '',
            'timeout' => 5,
        ]);

        $result = $adapter->createShipment($this->request());

        $this->assertFalse($result->success);
        $this->assertStringContainsString('Shadowfax API token is not configured', $result->message);
    }

    public function test_create_shipment_maps_awb(): void
    {
        Http::fake([
            '*/api/v3/clients/orders*' => Http::response([
                'message' => 'Success',
                'data' => [
                    'awb_number' => 'SF1234567890',
                    'sfx_order_id' => 'sfx-99',
                    'client_order_id' => '100001',
                ],
            ], 200),
        ]);

        $result = $this->adapter()->createShipment($this->request());

        $this->assertTrue($result->success);
        $this->assertSame('SF1234567890', $result->awb);
        $this->assertSame(ShipmentStatus::CREATED, $result->status);
    }

    public function test_create_shipment_maps_failure(): void
    {
        Http::fake([
            '*/api/v3/clients/orders*' => Http::response([
                'success' => false,
                'message' => 'Pincode not serviceable',
            ], 200),
        ]);

        $result = $this->adapter()->createShipment($this->request());

        $this->assertFalse($result->success);
        $this->assertSame('Pincode not serviceable', $result->message);
    }

    public function test_payload_uses_order_address_and_prepaid(): void
    {
        Http::fake([
            '*/api/v3/clients/orders*' => Http::response([
                'data' => ['awb_number' => 'SF1'],
            ], 200),
        ]);

        $this->adapter()->createShipment($this->request());

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/v3/clients/orders')) {
                return false;
            }
            $json = $request->data();

            return ($json['order_details']['client_order_id'] ?? null) === '100001'
                && ($json['order_details']['payment_mode'] ?? null) === 'Prepaid'
                && ($json['drop_details']['pincode'] ?? null) === '248001'
                && ($json['pickup_details']['city'] ?? null) === 'Dehradun'
                && ($json['return_details']['pincode'] ?? null) === '248001'
                && ($json['return_details']['return_type'] ?? null) === 'origin'
                && ($json['warehouse_id'] ?? null) === 77;
        });
    }

    public function test_payload_sends_each_item_with_its_quantity(): void
    {
        Http::fake([
            '*/api/v3/clients/orders*' => Http::response([
                'message' => 'Success',
                'data' => ['awb_number' => 'SF2'],
            ], 200),
        ]);

        $request = $this->request([
            ['name' => 'Gahat Dal - 1kg', 'sku' => 'GAHAT-1KG', 'qty' => 3, 'unit_price' => 199.0, 'line_total' => 597.0, 'hsn' => '07139090'],
            ['name' => 'Jhangora - 500gm', 'sku' => 'VAR-12', 'qty' => 2, 'unit_price' => 150.0, 'line_total' => 300.0, 'hsn' => ''],
        ]);
        $this->adapter()->createShipment($request);

        Http::assertSent(function ($request) {
            $items = $request->data()['product_details'] ?? [];

            return count($items) === 2
                && $items[0]['sku_id'] === 'GAHAT-1KG'
                && $items[0]['price'] == 199.0
                && $items[0]['additional_details']['quantity'] === 3
                && $items[1]['additional_details']['quantity'] === 2
                && $items[1]['hsn_code'] === '21069099';
        });
    }

    public function test_failure_message_in_200_response_is_treated_as_failure(): void
    {
        Http::fake([
            '*/api/v3/clients/orders*' => Http::response([
                'message' => 'Failure',
                'errors' => ['Invalid pincode'],
            ], 200),
        ]);

        $result = $this->adapter()->createShipment($this->request());

        $this->assertFalse($result->success);
    }

    public function test_track_uses_v4_endpoint_and_maps_timeline(): void
    {
        Http::fake([
            '*/api/v4/clients/orders/*/track/' => Http::response([
                'message' => 'Success',
                'order_details' => [
                    'awb_number' => 'SF1234567890',
                    'status' => 'recd_at_fwd_hub',
                    'status_display' => 'Received At Forward Hub',
                ],
                'tracking_details' => [
                    [
                        'created' => '2026-06-09T10:30:00Z',
                        'location' => 'NOI_Noida_FM',
                        'status' => 'Picked Up',
                        'remarks' => 'Item picked up',
                    ],
                    [
                        'created' => '2026-06-09T18:45:00Z',
                        'location' => 'BANGALORE HUB',
                        'status' => 'Received At Forward Hub',
                        'remarks' => 'At hub',
                    ],
                ],
            ], 200),
        ]);

        $result = $this->adapter()->trackShipment('SF1234567890');

        $this->assertTrue($result->success);
        $this->assertSame('SF1234567890', $result->awb);
        $this->assertSame(ShipmentStatus::IN_TRANSIT, $result->status);
        $this->assertSame('Received At Forward Hub', $result->courierStatus);
        $this->assertSame('BANGALORE HUB', $result->location);
        $this->assertCount(2, $result->events);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && str_contains($request->url(), '/api/v4/clients/orders/SF1234567890/track/');
        });
    }

    public function test_webhook_maps_awb_and_status(): void
    {
        $result = $this->adapter()->parseWebhook([
            'awb_number' => 'SF999',
            'current_status' => 'Delivered',
            'location' => 'Dehradun',
        ]);

        $this->assertTrue($result->success);
        $this->assertSame('SF999', $result->awb);
        $this->assertSame(ShipmentStatus::DELIVERED, $result->status);
    }

    public function test_webhook_reads_shadowfax_push_callback_fields(): void
    {
        $result = $this->adapter()->parseWebhook([
            'awb_number' => 'SF610198449AAA',
            'order_id' => '100001',
            'event_timestamp' => '2023-05-18 16:22:13',
            'current_location' => 'CHN_Ambattur_EXP',
            'comments' => 'Item Delivered',
            'status' => 'Delivered',
            'event' => 'delivered',
        ]);

        $this->assertSame(ShipmentStatus::DELIVERED, $result->status);
        $this->assertSame('CHN_Ambattur_EXP', $result->location);
        $this->assertCount(1, $result->events);
        $this->assertSame('2023-05-18 16:22:13', $result->events[0]['event_time']);
    }

    public function test_returned_parcel_is_never_marked_delivered(): void
    {
        $result = $this->adapter()->parseWebhook([
            'awb_number' => 'SF1',
            'status' => 'RTS Delivered',
            'event' => 'rts_d',
        ]);

        $this->assertSame(ShipmentStatus::RTO, $result->status);
    }

    protected function adapter(): ShadowfaxAdapter
    {
        return new ShadowfaxAdapter([
            'api_url' => 'https://dale.shadowfax.in',
            'api_token' => 'test-token',
            'warehouse_id' => '77',
            'timeout' => 5,
        ]);
    }

    protected function request(array $items = []): ShipmentRequest
    {
        $consignee = new AddressData('Ravi', '9876543210', 'Lane 1', 'Dehradun', 'Uttarakhand', '248001');
        $shipper = new AddressData('Warehouse', '9000000000', 'Depot', 'Dehradun', 'Uttarakhand', '248001');

        return new ShipmentRequest(
            1,
            '100001',
            'PREPAID',
            499,
            0,
            'DEV-ORDER-1-SHADOWFAX',
            $consignee,
            $shipper,
            new PackageData(0.5, 14, 10, 6, 1),
            'Gahat Dal',
            null,
            null,
            '21069099',
            null,
            $items
        );
    }
}
