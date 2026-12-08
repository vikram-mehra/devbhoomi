<?php

namespace App\Services;

use App\Models\CartSpendTier;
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
        $subtotal = max(0.0, round($subtotal, 2));
        $enabled = $this->isEnabled() && $this->activeTiers()->isNotEmpty();
        $tiers = $enabled ? $this->activeTiers() : collect();

        $empty = [
            'enabled' => $enabled && $tiers->isNotEmpty(),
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

        if (! $enabled || $tiers->isEmpty()) {
            return $empty;
        }

        $unlocked = null;
        $next = null;
        foreach ($tiers as $tier) {
            if ($subtotal + 0.0001 >= (float) $tier->min_amount) {
                $unlocked = $tier;
            } elseif ($next === null) {
                $next = $tier;
            }
        }

        $discountPercent = $unlocked ? (float) $unlocked->discount_percent : 0.0;
        $discount = $discountPercent > 0 ? round($subtotal * ($discountPercent / 100), 2) : 0.0;

        $remaining = $next ? max(0.0, round((float) $next->min_amount - $subtotal, 2)) : 0.0;
        $headline = $this->headline($next, $remaining, $unlocked);
        $unlockedLabel = $unlocked
            ? __('Yeahh! :percent% Discount unlocked!', ['percent' => $this->prettyPercent($unlocked->discount_percent)])
            : '';

        $tierCount = max(1, $tiers->count());
        $tierPayload = $tiers->values()->map(function (CartSpendTier $tier, int $index) use ($subtotal, $tierCount) {
            $min = (float) $tier->min_amount;

            return [
                'id' => $tier->id,
                'min_amount' => $min,
                'discount_percent' => (float) $tier->discount_percent,
                'unlocked' => $subtotal + 0.0001 >= $min,
                'label' => $this->prettyPercent($tier->discount_percent).'% '.__('OFF'),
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
            'discount' => $discount,
            'discount_percent' => $discountPercent,
            'progress_percent' => $this->fillPercent($subtotal, $tierPayload, $unlocked, $next),
            'tiers' => $tierPayload,
        ];
    }

    public function discountFor(float $subtotal): float
    {
        return (float) $this->progress($subtotal)['discount'];
    }

    /**
     * @return array{spend: float, coupon: float, total: float, progress: array<string, mixed>}
     */
    public function combineWithCoupon(float $subtotal, float $couponDiscount): array
    {
        $progress = $this->progress($subtotal);
        $spend = (float) $progress['discount'];
        $coupon = max(0.0, round($couponDiscount, 2));

        return [
            'spend' => $spend,
            'coupon' => $coupon,
            'total' => round(min($subtotal, $spend + $coupon), 2),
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
     * @return Collection<int, CartSpendTier>
     */
    public function activeTiers(): Collection
    {
        return Cache::remember('cart_spend_tiers.active', 300, function () {
            return CartSpendTier::query()->active()->ordered()->get();
        });
    }

    public static function clearCache(): void
    {
        Cache::forget('cart_spend_tiers.active');
    }

    protected function headline(?CartSpendTier $next, float $remaining, ?CartSpendTier $unlocked): string
    {
        if ($next) {
            return __('Add items worth ₹:remaining more to reach ₹:target and get :percent% off', [
                'remaining' => $this->rupeeInt($remaining),
                'target' => $this->rupeeInt((float) $next->min_amount),
                'percent' => $this->prettyPercent($next->discount_percent),
            ]);
        }

        if ($unlocked) {
            return __('Highest offer unlocked — :percent% off on your cart', [
                'percent' => $this->prettyPercent($unlocked->discount_percent),
            ]);
        }

        return '';
    }

    protected function prettyPercent($value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    }

    protected function rupeeInt(float $amount): string
    {
        return number_format((int) round($amount), 0);
    }

    /**
     * Tick sits inset from the rail ends so a line shows before the first
     * checkbox and after the last.
     */
    protected function tickPosition(int $index, int $count, int $inset = 8): int
    {
        if ($count <= 1) {
            return $inset;
        }

        return (int) round($inset + ($index / ($count - 1)) * (100 - (2 * $inset)));
    }

    /**
     * Fill reaches a checkbox only after cart subtotal meets that tier.
     *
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
