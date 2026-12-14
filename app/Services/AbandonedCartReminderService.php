<?php

namespace App\Services;

use App\Mail\AbandonedCartReminderMail;
use App\Models\AbandonedCartReminder;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AbandonedCartReminderService
{
    public function claim(
        int $userId,
        Carbon $cutoff,
        Carbon $claimExpiresBefore,
        int $stage = 1
    ): ?string {
        if (! config('abandoned_cart.enabled')) {
            return null;
        }

        $sentColumn = $this->sentColumn($stage);
        $targetKey = AbandonedCartReminder::cartKey($userId);

        return DB::transaction(function () use ($userId, $cutoff, $claimExpiresBefore, $sentColumn, $stage, $targetKey) {
            $user = User::query()->whereKey($userId)->lockForUpdate()->first();
            if (! $this->canReceive($user)) {
                return null;
            }

            $items = CartItem::query()
                ->where('user_id', $userId)
                ->with('variant.product')
                ->lockForUpdate()
                ->get();

            if ($items->isEmpty() || $items->contains(function (CartItem $item) use ($cutoff) {
                return $item->updated_at === null || $item->updated_at->gt($cutoff);
            })) {
                return null;
            }

            $reminder = AbandonedCartReminder::query()
                ->where('target_key', $targetKey)
                ->lockForUpdate()
                ->first();

            if ($reminder) {
                if ($reminder->{$sentColumn} !== null) {
                    return null;
                }
                if ($stage > 1 && $reminder->{$this->sentColumn($stage - 1)} === null) {
                    return null;
                }
                if ($reminder->claim_token !== null
                    && ($reminder->claimed_at === null || $reminder->claimed_at->gt($claimExpiresBefore))) {
                    return null;
                }
            } elseif ($stage > 1) {
                return null;
            }

            $validItems = $items->filter(function (CartItem $item) {
                return $this->isEligibleProduct($item->variant, (int) $item->qty);
            });
            if ($validItems->isEmpty()) {
                return null;
            }

            $lastActivity = $items->max('updated_at');
            if ($this->hasCompletedOrderSince($userId, $lastActivity)) {
                return null;
            }

            $claim = (string) Str::uuid();
            if ($reminder) {
                $reminder->update([
                    'claim_token' => $claim,
                    'claimed_at' => now(),
                ]);
            } else {
                AbandonedCartReminder::create([
                    'type' => AbandonedCartReminder::TYPE_CART,
                    'target_key' => $targetKey,
                    'user_id' => $userId,
                    'order_id' => null,
                    'claim_token' => $claim,
                    'claimed_at' => now(),
                ]);
            }

            return $claim;
        });
    }

    public function send(int $userId, string $claim, int $stage = 1): bool
    {
        $sentColumn = $this->sentColumn($stage);

        return DB::transaction(function () use ($userId, $claim, $stage, $sentColumn) {
            return $this->sendClaimedCart($userId, $claim, $stage, $sentColumn);
        });
    }

    protected function sendClaimedCart(int $userId, string $claim, int $stage, string $sentColumn): bool
    {
        $targetKey = AbandonedCartReminder::cartKey($userId);

        $user = User::query()->whereKey($userId)->lockForUpdate()->first();
        if (! $this->canReceive($user)) {
            $this->release($userId, $claim);

            return false;
        }

        $reminder = AbandonedCartReminder::query()
            ->where('target_key', $targetKey)
            ->lockForUpdate()
            ->first();

        if (! $reminder
            || $reminder->claim_token !== $claim
            || $reminder->{$sentColumn} !== null) {
            $this->release($userId, $claim);

            return false;
        }

        $items = CartItem::query()
            ->where('user_id', $userId)
            ->with(['variant.product.flashSale', 'variant.galleryImages'])
            ->lockForUpdate()
            ->get();

        if ($items->isEmpty()) {
            $this->release($userId, $claim);

            return false;
        }

        $lastActivity = $items->max('updated_at');
        $cutoff = now()->subMinutes($this->delayMinutes($stage));
        if ($lastActivity === null
            || $lastActivity->gt($cutoff)
            || $this->hasCompletedOrderSince($userId, $lastActivity)) {
            $this->release($userId, $claim);

            return false;
        }

        $validItems = $items->filter(function (CartItem $item) {
            return $this->isEligibleProduct($item->variant, (int) $item->qty);
        })->values();

        if ($validItems->isEmpty()) {
            $this->release($userId, $claim);

            return false;
        }

        $subtotal = \App\Support\Rupee::round($validItems->sum(function (CartItem $item) {
            return $item->cartUnitPrice() * $item->qty;
        }));
        $emailItems = $validItems->map(function (CartItem $item) {
            $unitPrice = $item->cartUnitPrice();

            return [
                'name' => $item->variant->product->name,
                'image_url' => $item->variant->variantImageUrl(),
                'variant_label' => $item->variant->label(),
                'qty' => $item->qty,
                'line_total' => \App\Support\Rupee::round($unitPrice * $item->qty),
            ];
        });

        if (! $this->canReceive($user)
            || $this->hasCompletedOrderSince($userId, $lastActivity)
            || $reminder->claim_token !== $claim
            || $reminder->{$sentColumn} !== null) {
            $this->release($userId, $claim);

            return false;
        }

        Mail::to($user->email)->send(new AbandonedCartReminderMail(
            $user,
            $emailItems,
            $subtotal,
            route('cart.index'),
            null,
            $stage
        ));

        DB::table('abandoned_cart_reminders')
            ->where('target_key', $targetKey)
            ->where('claim_token', $claim)
            ->whereNull($sentColumn)
            ->update([
                'claim_token' => null,
                'claimed_at' => null,
                $sentColumn => now(),
                'updated_at' => now(),
            ]);

        return true;
    }

    public function claimOrder(
        int $orderId,
        Carbon $cutoff,
        Carbon $claimExpiresBefore,
        int $stage = 1
    ): ?string {
        if (! config('abandoned_cart.enabled')) {
            return null;
        }

        $sentColumn = $this->sentColumn($stage);
        $targetKey = AbandonedCartReminder::orderKey($orderId);

        return DB::transaction(function () use ($orderId, $cutoff, $claimExpiresBefore, $sentColumn, $stage, $targetKey) {
            $order = Order::query()
                ->with('items.variant.product')
                ->whereKey($orderId)
                ->lockForUpdate()
                ->first();
            if (! $order || ! $this->isUnpaidOrderEligible($order) || $order->created_at->gt($cutoff)) {
                return null;
            }

            $user = User::query()->whereKey($order->user_id)->lockForUpdate()->first();
            if (! $this->canReceive($user)) {
                return null;
            }

            $reminder = AbandonedCartReminder::query()
                ->where('target_key', $targetKey)
                ->lockForUpdate()
                ->first();

            if ($reminder) {
                if ($reminder->{$sentColumn} !== null) {
                    return null;
                }
                if ($stage > 1 && $reminder->{$this->sentColumn($stage - 1)} === null) {
                    return null;
                }
                if ($reminder->claim_token !== null
                    && ($reminder->claimed_at === null || $reminder->claimed_at->gt($claimExpiresBefore))) {
                    return null;
                }
            } elseif ($stage > 1) {
                return null;
            }

            if ($order->items->filter(function (OrderItem $item) {
                return $this->isEligibleProduct($item->variant, (int) $item->qty);
            })->isEmpty()
                || $this->hasCompletedOrderSince((int) $order->user_id, $order->created_at)) {
                return null;
            }

            $claim = (string) Str::uuid();
            if ($reminder) {
                $reminder->update([
                    'claim_token' => $claim,
                    'claimed_at' => now(),
                ]);
            } else {
                AbandonedCartReminder::create([
                    'type' => AbandonedCartReminder::TYPE_ORDER,
                    'target_key' => $targetKey,
                    'user_id' => $order->user_id,
                    'order_id' => $orderId,
                    'claim_token' => $claim,
                    'claimed_at' => now(),
                ]);
            }

            return $claim;
        });
    }

    public function sendOrder(int $orderId, string $claim, int $stage = 1): bool
    {
        $sentColumn = $this->sentColumn($stage);

        return DB::transaction(function () use ($orderId, $claim, $stage, $sentColumn) {
            return $this->sendClaimedOrder($orderId, $claim, $stage, $sentColumn);
        });
    }

    protected function sendClaimedOrder(int $orderId, string $claim, int $stage, string $sentColumn): bool
    {
        $targetKey = AbandonedCartReminder::orderKey($orderId);

        $order = Order::query()
            ->with('items.variant.product')
            ->whereKey($orderId)
            ->lockForUpdate()
            ->first();
        $user = $order
            ? User::query()->whereKey($order->user_id)->lockForUpdate()->first()
            : null;
        $reminder = AbandonedCartReminder::query()
            ->where('target_key', $targetKey)
            ->lockForUpdate()
            ->first();

        if (! $order
            || ! $reminder
            || ! $this->canReceive($user)
            || ! $this->isUnpaidOrderEligible($order)
            || $reminder->claim_token !== $claim
            || $reminder->{$sentColumn} !== null
            || $order->created_at->gt(now()->subMinutes($this->delayMinutes($stage)))
            || $order->items->filter(function (OrderItem $item) {
                return $this->isEligibleProduct($item->variant, (int) $item->qty);
            })->isEmpty()
            || $this->hasCompletedOrderSince((int) $order->user_id, $order->created_at)) {
            $this->releaseOrder($orderId, $claim);

            return false;
        }

        $emailItems = $order->items->filter(function (OrderItem $item) {
            return $this->isEligibleProduct($item->variant, (int) $item->qty);
        })->map(function (OrderItem $item) {
            return [
                'name' => $item->product_name,
                'image_url' => $item->product_image,
                'variant_label' => $item->variant_label,
                'qty' => $item->qty,
                'line_total' => (float) $item->line_total,
            ];
        });
        $subtotal = round($emailItems->sum('line_total'), 2);

        if (! $this->canReceive($user)
            || ! $this->isUnpaidOrderEligible($order)
            || $reminder->claim_token !== $claim
            || $reminder->{$sentColumn} !== null
            || $this->hasCompletedOrderSince((int) $order->user_id, $order->created_at)) {
            $this->releaseOrder($orderId, $claim);

            return false;
        }

        Mail::to($user->email)->send(new AbandonedCartReminderMail(
            $user,
            $emailItems,
            $subtotal,
            route('pay.razorpay', $order),
            (float) $order->total,
            $stage
        ));

        DB::table('abandoned_cart_reminders')
            ->where('target_key', $targetKey)
            ->where('claim_token', $claim)
            ->whereNull($sentColumn)
            ->update([
                'claim_token' => null,
                'claimed_at' => null,
                $sentColumn => now(),
                'updated_at' => now(),
            ]);

        return true;
    }

    public function release(int $userId, string $claim): void
    {
        DB::table('abandoned_cart_reminders')
            ->where('target_key', AbandonedCartReminder::cartKey($userId))
            ->where('claim_token', $claim)
            ->update([
                'claim_token' => null,
                'claimed_at' => null,
                'updated_at' => now(),
            ]);
    }

    public function releaseOrder(int $orderId, string $claim): void
    {
        DB::table('abandoned_cart_reminders')
            ->where('target_key', AbandonedCartReminder::orderKey($orderId))
            ->where('claim_token', $claim)
            ->update([
                'claim_token' => null,
                'claimed_at' => null,
                'updated_at' => now(),
            ]);
    }

    protected function isUnpaidOrderEligible(Order $order): bool
    {
        return $order->payment_method === 'razorpay'
            && in_array($order->payment_status, ['pending', 'unpaid'], true)
            && ! in_array($order->status, ['cancelled', 'returned'], true)
            && ((float) $order->total - (float) $order->wallet_used) > 0;
    }

    protected function canReceive(?User $user): bool
    {
        return config('abandoned_cart.enabled')
            && $user !== null
            && filter_var(trim((string) $user->email), FILTER_VALIDATE_EMAIL) !== false;
    }

    protected function isEligibleProduct(?ProductVariant $variant, int $qty): bool
    {
        return $qty > 0
            && $variant !== null
            && $variant->product !== null
            && $variant->product->is_active
            && $variant->isBuyable()
            && $qty <= (int) $variant->stock_qty;
    }

    protected function delayMinutes(int $stage): int
    {
        $delays = config('abandoned_cart.stages', []);
        if (! isset($delays[$stage])) {
            throw new \InvalidArgumentException("Unknown abandoned-cart reminder stage: {$stage}");
        }

        return (int) $delays[$stage];
    }

    protected function sentColumn(int $stage): string
    {
        return AbandonedCartReminder::stageColumn($stage);
    }

    protected function hasCompletedOrderSince(int $userId, ?Carbon $lastActivity): bool
    {
        if ($lastActivity === null) {
            return false;
        }

        return Order::query()
            ->where('user_id', $userId)
            ->where('payment_status', 'paid')
            ->whereNotIn('status', ['cancelled', 'returned'])
            ->where(function ($query) use ($lastActivity) {
                $query->where('created_at', '>=', $lastActivity)
                    ->orWhere('updated_at', '>=', $lastActivity);
            })
            ->exists();
    }
}
