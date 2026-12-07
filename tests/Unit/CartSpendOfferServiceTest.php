<?php

namespace Tests\Unit;

use App\Models\CartSpendTier;
use App\Services\CartSpendOfferService;
use Tests\TestCase;

class CartSpendOfferServiceTest extends TestCase
{
    public function test_headline_points_to_next_tier(): void
    {
        $service = $this->serviceWithTiers();
        $progress = $service->progress(300);

        $this->assertTrue($progress['enabled']);
        $this->assertSame(0.0, $progress['discount']);
        $this->assertSame(200.0, $progress['remaining']);
        $this->assertStringContainsString('500', $progress['headline']);
        $this->assertStringContainsString('10', $progress['headline']);
    }

    public function test_unlocked_tier_applies_percent_and_points_to_next(): void
    {
        $service = $this->serviceWithTiers();
        $progress = $service->progress(500);

        $this->assertSame(10.0, $progress['discount_percent']);
        $this->assertSame(50.0, $progress['discount']);
        $this->assertSame(500.0, $progress['remaining']);
        $this->assertStringContainsString('15', $progress['headline']);
        $this->assertNotSame('', $progress['unlocked_label']);
    }

    public function test_fill_does_not_cross_checkbox_before_tier_amount(): void
    {
        $service = $this->serviceWithTiers();
        $beforeFirst = $service->progress(300);
        $atFirst = $service->progress(500);
        $beforeLast = $service->progress(999);

        $firstPos = (int) $beforeFirst['tiers'][0]['position_percent'];
        $lastPos = (int) $beforeFirst['tiers'][1]['position_percent'];

        $this->assertLessThan($firstPos, $beforeFirst['progress_percent']);
        $this->assertSame($firstPos, $atFirst['progress_percent']);
        $this->assertLessThan($lastPos, $beforeLast['progress_percent']);
        $this->assertGreaterThanOrEqual($firstPos, $beforeLast['progress_percent']);
    }

    public function test_highest_tier_unlocks_fully(): void
    {
        $service = $this->serviceWithTiers();
        $progress = $service->progress(1200);

        $this->assertSame(15.0, $progress['discount_percent']);
        $this->assertSame(180.0, $progress['discount']);
        $this->assertSame(0.0, $progress['remaining']);
        $this->assertSame(100, $progress['progress_percent']);
    }

    protected function serviceWithTiers(): CartSpendOfferService
    {
        $service = $this->getMockBuilder(CartSpendOfferService::class)
            ->onlyMethods(['isEnabled', 'activeTiers', 'heading'])
            ->getMock();
        $service->method('isEnabled')->willReturn(true);
        $service->method('heading')->willReturn('Buy More, Save More');
        $service->method('activeTiers')->willReturn(collect([
            new CartSpendTier(['min_amount' => 500, 'discount_percent' => 10, 'is_active' => true]),
            new CartSpendTier(['min_amount' => 1000, 'discount_percent' => 15, 'is_active' => true]),
        ]));

        return $service;
    }
}
