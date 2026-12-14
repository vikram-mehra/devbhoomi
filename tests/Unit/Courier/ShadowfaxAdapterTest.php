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

    protected function adapter(): ShadowfaxAdapter
    {
        return new ShadowfaxAdapter([
            'api_url' => 'https://dale.shadowfax.in',
            'api_token' => 'test-token',
            'warehouse_id' => '77',
            'timeout' => 5,
        ]);
    }

    protected function request(): ShipmentRequest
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
            'Gahat Dal'
        );
    }
}
