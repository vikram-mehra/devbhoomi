<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class CartSpendOfferService
{
    public const SETTING_ENABLED = 'cart_spend_offer_enabled';

    public const SETTING_HEADING = 'cart_spend_offer_heading';

    /**
     * @return array<string, mixed>
     */
    public function progress(float $subtotal): array
    {
        $subtotal = max(0.0, (float) \App\Support\Rupee::round($subtotal));
        $coupons = $this->isEnabled() ? $this->trackerCoupons() : collect();

        $empty = [
            'enabled' => false,
            'heading' => $this->heading(),
            'subtotal' => $subtotal,
            'remaining' => 0.0,
            'headline' => '',
            'unlocked_label' => '',
            'discount' => 0.0,
            'discount_percent' => 0.0,
            'progress_percent' => 0,
            'tiers' => [],
        ];

        if ($coupons->isEmpty()) {
            return $empty;
        }

        $unlocked = null;
        $next = null;
        foreach ($coupons as $coupon) {
            $min = (float) $coupon->min_cart;
            if ($subtotal + 0.0001 >= $min) {
                $unlocked = $coupon;
            } elseif ($next === null) {
                $next = $coupon;
            }
        }

        $remaining = $next ? max(0.0, round((float) $next->min_cart - $subtotal, 2)) : 0.0;
        $headline = $this->headline($next, $remaining, $unlocked);
        $unlockedLabel = $unlocked
            ? __('Yeahh! :offer unlocked! Apply the coupon at checkout.', ['offer' => $this->offerPhrase($unlocked)])
            : '';

        $tierCount = max(1, $coupons->count());
        $tierPayload = $coupons->values()->map(function (Coupon $coupon, int $index) use ($subtotal, $tierCount) {
            $min = (float) $coupon->min_cart;

            return [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'min_amount' => $min,
                'discount_percent' => $coupon->type === 'percent' ? (float) $coupon->value : 0.0,
                'unlocked' => $subtotal + 0.0001 >= $min,
                'label' => $this->tierLabel($coupon),
                'shop_label' => __('Shop ₹:amount', ['amount' => $this->rupeeInt($min)]),
                'position_percent' => $this->tickPosition($index, $tierCount),
            ];
        })->values()->all();

        return [
            'enabled' => true,
            'heading' => $this->heading(),
            'subtotal' => $subtotal,
            'remaining' => $remaining,
            'headline' => $headline,
            'unlocked_label' => $unlockedLabel,
            'discount' => 0.0,
            'discount_percent' => 0.0,
            'progress_percent' => $this->fillPercent($subtotal, $tierPayload, $unlocked, $next),
            'tiers' => $tierPayload,
        ];
    }

    public function discountFor(float $subtotal): float
    {
        return 0.0;
    }

    /**
     * @return array{spend: float, coupon: float, total: float, progress: array<string, mixed>}
     */
    public function combineWithCoupon(float $subtotal, float $couponDiscount, ?Coupon $coupon = null): array
    {
        $progress = $this->progress($subtotal);
        $couponAmt = max(0.0, (float) \App\Support\Rupee::round($couponDiscount));
        if ($coupon && $coupon->type === 'percent' && $couponAmt > 0) {
            $progress['discount_percent'] = (float) $coupon->value;
        }

        return [
            'spend' => 0.0,
            'coupon' => $couponAmt,
            'total' => $couponAmt,
            'progress' => $progress,
        ];
    }

    public function isEnabled(): bool
    {
        return Setting::getValue(self::SETTING_ENABLED, '1') !== '0';
    }

    public function heading(): string
    {
        $value = trim((string) Setting::getValue(self::SETTING_HEADING, ''));

        return $value !== '' ? $value : __('Buy More, Save More');
    }

    /**
     * Public coupons with a minimum order amount power the progress tracker.
     *
     * @return Collection<int, Coupon>
     */
    public function trackerCoupons(): Collection
    {
        return Cache::remember('cart_spend_offer.coupons', 300, function () {
            $coupons = Coupon::query()
                ->public()
                ->activeValid()
                ->where('min_cart', '>', 0)
                ->where('first_order_only', false)
                ->with(['products:id', 'menuItems:id'])
                ->orderBy('min_cart')
                ->orderByDesc('value')
                ->orderBy('id')
                ->get()
                ->filter(fn (Coupon $coupon) => ! $coupon->hasProductRestrictions())
                ->unique(fn (Coupon $coupon) => number_format((float) $coupon->min_cart, 2, '.', ''))
                ->values();

            return $coupons;
        });
    }

    public static function clearCache(): void
    {
        Cache::forget('cart_spend_offer.coupons');
    }

    protected function headline(?Coupon $next, float $remaining, ?Coupon $unlocked): string
    {
        if ($next) {
            return __('Add items worth ₹:remaining more to reach ₹:target and get :offer', [
                'remaining' => $this->rupeeInt($remaining),
                'target' => $this->rupeeInt((float) $next->min_cart),
                'offer' => $this->offerPhrase($next),
            ]);
        }

        if ($unlocked) {
            return __('Highest offer unlocked — :offer. Apply the coupon at checkout.', [
                'offer' => $this->offerPhrase($unlocked),
            ]);
        }

        return '';
    }

    protected function offerPhrase(Coupon $coupon): string
    {
        if ($coupon->type === 'percent') {
            return $this->prettyPercent($coupon->value).'% '.__('off');
        }

        return '₹'.$this->rupeeInt((float) $coupon->value).' '.__('off');
    }

    protected function tierLabel(Coupon $coupon): string
    {
        if ($coupon->type === 'percent') {
            return $this->prettyPercent($coupon->value).'% '.__('OFF');
        }

        return '₹'.$this->rupeeInt((float) $coupon->value).' '.__('OFF');
    }

    protected function prettyPercent($value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    }

    protected function rupeeInt(float $amount): string
    {
        return number_format((int) round($amount), 0);
    }

    protected function tickPosition(int $index, int $count, int $inset = 8): int
    {
        if ($count <= 1) {
            return $inset;
        }

        return (int) round($inset + ($index / ($count - 1)) * (100 - (2 * $inset)));
    }

    /**
     * @param  array<int, array<string, mixed>>  $tiers
     */
    protected function fillPercent(float $subtotal, array $tiers, $unlocked, $next): int
    {
        if ($subtotal <= 0 || $tiers === []) {
            return 0;
        }

        if ($next === null && $unlocked) {
            return 100;
        }

        if (! $unlocked) {
            $firstPos = (int) ($tiers[0]['position_percent'] ?? 8);
            $firstMin = max(0.01, (float) ($tiers[0]['min_amount'] ?? 1));
            $ratio = min(0.99, max(0, $subtotal / $firstMin));

            return (int) max(0, min($firstPos - 1, round($ratio * $firstPos)));
        }

        $prev = null;
        $nxt = null;
        foreach ($tiers as $tier) {
            if ($subtotal + 0.0001 >= (float) $tier['min_amount']) {
                $prev = $tier;
            } elseif ($nxt === null) {
                $nxt = $tier;
            }
        }

        if (! $prev || ! $nxt) {
            return 100;
        }

        $prevPos = (int) $prev['position_percent'];
        $nextPos = (int) $nxt['position_percent'];
        $range = max(0.01, (float) $nxt['min_amount'] - (float) $prev['min_amount']);
        $ratio = min(0.99, max(0.0, ($subtotal - (float) $prev['min_amount']) / $range));

        return (int) min($nextPos - 1, max($prevPos, round($prevPos + ($ratio * ($nextPos - $prevPos)))));
    }
}
