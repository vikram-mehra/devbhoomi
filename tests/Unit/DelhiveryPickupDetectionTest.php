<?php

namespace Tests\Unit;

use App\Services\DelhiveryService;
use Tests\TestCase;

class DelhiveryPickupDetectionTest extends TestCase
{
    public function test_picked_status_from_webhook_payload(): void
    {
        $delhivery = new DelhiveryService();

        $this->assertTrue($delhivery->shipmentIndicatesStorePickup([
            'Status' => [
                'Status' => 'Picked up',
                'StatusType' => 'UD',
            ],
        ]));

        $this->assertTrue($delhivery->shipmentIndicatesStorePickup([
            'Status' => ['Status' => 'In Transit', 'StatusType' => 'UD'],
            'Scans' => [[
                'ScanDetail' => [
                    'Scan' => 'Shipped',
                    'ScanType' => 'UD',
                    'Instructions' => 'Shipment picked up',
                ],
            ]],
        ]));

        $this->assertFalse($delhivery->shipmentIndicatesStorePickup([
            'Status' => ['Status' => 'Manifested', 'StatusType' => 'UD'],
        ]));

        $this->assertFalse($delhivery->shipmentIndicatesStorePickup([
            'Status' => ['Status' => 'Not Picked', 'StatusType' => 'UD'],
        ]));
    }
}
