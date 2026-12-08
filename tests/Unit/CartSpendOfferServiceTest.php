<?php

namespace Tests\Unit;

use App\Models\Coupon;
use App\Services\CartSpendOfferService;
use Tests\TestCase;

class CartSpendOfferServiceTest extends TestCase
{
    public function test_headline_points_to_next_tier(): void
    {
        $service = $this->serviceWithCoupons();
        $progress = $service->progress(300);

        $this->assertTrue($progress['enabled']);
        $this->assertSame(0.0, $progress['discount']);
        $this->assertSame(0.0, $progress['discount_percent']);
        $this->assertSame(200.0, $progress['remaining']);
        $this->assertStringContainsString('500', $progress['headline']);
        $this->assertStringContainsString('10', $progress['headline']);
    }

    public function test_unlocked_tier_does_not_auto_apply_discount(): void
    {
        $service = $this->serviceWithCoupons();
        $progress = $service->progress(500);

        $this->assertSame(0.0, $progress['discount_percent']);
        $this->assertSame(0.0, $progress['discount']);
        $this->assertSame(500.0, $progress['remaining']);
        $this->assertStringContainsString('15', $progress['headline']);
        $this->assertNotSame('', $progress['unlocked_label']);
        $this->assertTrue($progress['tiers'][0]['unlocked']);
        $this->assertFalse($progress['tiers'][1]['unlocked']);
    }

    public function test_fill_does_not_cross_checkbox_before_tier_amount(): void
    {
        $service = $this->serviceWithCoupons();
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

    public function test_highest_tier_unlocks_fully_without_auto_discount(): void
    {
        $service = $this->serviceWithCoupons();
        $progress = $service->progress(1200);

        $this->assertSame(0.0, $progress['discount_percent']);
        $this->assertSame(0.0, $progress['discount']);
        $this->assertSame(0.0, $progress['remaining']);
        $this->assertSame(100, $progress['progress_percent']);
    }

    public function test_applied_percent_coupon_sets_line_percent_only(): void
    {
        $service = $this->serviceWithCoupons();
        $coupon = new Coupon(['type' => 'percent', 'value' => 10, 'min_cart' => 500, 'code' => 'SAVE10']);
        $combined = $service->combineWithCoupon(500, 50.0, $coupon);

        $this->assertSame(0.0, $combined['spend']);
        $this->assertSame(50.0, $combined['coupon']);
        $this->assertSame(50.0, $combined['total']);
        $this->assertSame(10.0, $combined['progress']['discount_percent']);
    }

    protected function serviceWithCoupons(): CartSpendOfferService
    {
        $service = $this->getMockBuilder(CartSpendOfferService::class)
            ->onlyMethods(['isEnabled', 'trackerCoupons', 'heading'])
            ->getMock();
        $service->method('isEnabled')->willReturn(true);
        $service->method('heading')->willReturn('Buy More, Save More');
        $service->method('trackerCoupons')->willReturn(collect([
            new Coupon(['id' => 1, 'code' => 'SAVE10', 'min_cart' => 500, 'type' => 'percent', 'value' => 10, 'is_active' => true]),
            new Coupon(['id' => 2, 'code' => 'SAVE15', 'min_cart' => 1000, 'type' => 'percent', 'value' => 15, 'is_active' => true]),
        ]));

        return $service;
    }
}
