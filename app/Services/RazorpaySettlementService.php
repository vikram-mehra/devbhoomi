<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentLink;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RazorpaySettlementService
{
    /**
     * Mark an order paid after Razorpay capture (browser verify or webhook).
     * Recovers orders that were cancelled/failed after abandon if money actually captured.
     *
     * @return bool True when this call newly marked the order paid.
     */
    public function settleCaptured(Order $order, string $paymentId, string $source = 'razorpay'): bool
    {
        $sendMail = false;
        $newlyPaid = false;

        DB::transaction(function () use ($order, $paymentId, $source, &$sendMail, &$newlyPaid) {
            $locked = Order::query()->where('id', $order->id)->lockForUpdate()->firstOrFail();
            if ($locked->payment_status === 'paid') {
                if (! $locked->razorpay_payment_id && Str::startsWith($paymentId, 'pay_')) {
                    $locked->forceFill(['razorpay_payment_id' => $paymentId, 'payment_ref' => $locked->payment_ref ?: $paymentId])->save();
                }

                return;
            }

            $wasRestored = StockMovement::query()
                ->where('order_id', $locked->id)
                ->whereIn('type', [
                    StockMovement::TYPE_PAYMENT_FAILED_RESTORE,
                    StockMovement::TYPE_CANCEL_RESTORE,
                ])
                ->exists();

            if ($wasRestored) {
                $locked->load('items.variant');
                foreach ($locked->items as $item) {
                    if ($item->variant && (int) $item->variant->stock_qty >= (int) $item->qty) {
                        try {
                            app(StockLedgerService::class)->deductForOrderLine($item->variant, (int) $item->qty, $locked);
                        } catch (\Throwable $e) {
                            Log::channel('razorpay')->warning('Stock re-deduct skipped on Razorpay settlement.', [
                                'order_id' => $locked->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                }
            }

            $locked->update([
                'status' => in_array($locked->status, ['pending', 'placed', 'cancelled'], true)
                    ? 'confirmed'
                    : $locked->status,
                'payment_method' => 'razorpay',
                'payment_status' => 'paid',
                'payment_ref' => $paymentId,
                'razorpay_payment_id' => Str::startsWith($paymentId, 'pay_') ? $paymentId : $locked->razorpay_payment_id,
                'confirmed_at' => $locked->confirmed_at ?: now(),
            ]);

            $this->markPaymentLinksPaid($locked, $paymentId);

            app(CouponService::class)->redeemForOrder($locked->fresh());
            $sendMail = true;
            $newlyPaid = true;

            Log::channel('razorpay')->info('Razorpay payment settled.', [
                'order_id' => $locked->id,
                'order_number' => $locked->order_number,
                'payment_id' => $paymentId,
                'source' => $source,
            ]);

            DB::table('order_activity_logs')->insert([
                'order_id' => $locked->id,
                'user_id' => auth()->id(),
                'activity' => 'Payment captured',
                'description' => 'Razorpay payment '.$paymentId.' captured ('.$source.'). Order confirmed.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        if ($sendMail) {
            app(OrderConfirmationMailService::class)->dispatchForOrder($order->fresh());
        }

        return $newlyPaid;
    }

    public function recordFailedAttempt(Order $order, string $reason = '', ?string $paymentId = null): void
    {
        if ($order->payment_status === 'paid') {
            return;
        }

        $desc = 'Razorpay payment attempt failed.';
        if ($paymentId) {
            $desc .= ' Payment ID: '.$paymentId.'.';
        }
        if ($reason !== '') {
            $desc .= ' '.$reason;
        }
        $desc .= ' Order left unpaid so the customer can retry. If money was deducted, capture webhook will confirm it.';

        try {
            DB::table('order_activity_logs')->insert([
                'order_id' => $order->id,
                'user_id' => null,
                'activity' => 'Payment attempt failed',
                'description' => $desc,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function findOrderFromPayload(array $payload, bool $allowFetch = true): ?Order
    {
        $payment = data_get($payload, 'payload.payment.entity');
        $rzOrder = data_get($payload, 'payload.order.entity');
        $payment = is_array($payment) ? $payment : [];
        $rzOrder = is_array($rzOrder) ? $rzOrder : [];

        $payId = trim((string) ($payment['id'] ?? ''));
        $rzpOrderId = trim((string) ($payment['order_id'] ?? $rzOrder['id'] ?? ''));
        $notes = is_array($payment['notes'] ?? null)
            ? $payment['notes']
            : (is_array($rzOrder['notes'] ?? null) ? $rzOrder['notes'] : []);

        if ($payId !== '') {
            $byPay = Order::query()->where('razorpay_payment_id', $payId)->first();
            if ($byPay) {
                return $byPay;
            }
        }

        if ($rzpOrderId !== '') {
            $byTxn = Order::query()->where('transaction_id', $rzpOrderId)->first();
            if ($byTxn) {
                return $byTxn;
            }
        }

        $localId = (int) ($notes['local_order_id'] ?? 0);
        if ($localId > 0) {
            $byId = Order::query()->find($localId);
            if ($byId) {
                return $byId;
            }
        }

        $orderNumber = trim((string) ($notes['order_number'] ?? ''));
        $receipt = trim((string) ($rzOrder['receipt'] ?? ''));
        if ($orderNumber === '' && $receipt !== '') {
            $orderNumber = Str::startsWith($receipt, 'PL-') ? substr($receipt, 3) : $receipt;
        }
        if ($orderNumber !== '') {
            $byNumber = Order::query()->where('order_number', $orderNumber)->first();
            if ($byNumber) {
                return $byNumber;
            }
        }

        if ($allowFetch && $rzpOrderId !== '' && $notes === [] && $receipt === '') {
            $fetched = $this->fetchRazorpayOrder($rzpOrderId);
            if ($fetched) {
                return $this->findOrderFromPayload([
                    'payload' => [
                        'payment' => ['entity' => ['id' => $payId, 'order_id' => $rzpOrderId, 'notes' => $fetched['notes'] ?? []]],
                        'order' => ['entity' => $fetched],
                    ],
                ], false);
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function fetchRazorpayOrder(string $rzpOrderId): ?array
    {
        $key = config('services.razorpay.key');
        $secret = config('services.razorpay.secret');
        if (! $key || ! $secret) {
            return null;
        }

        try {
            $api = new \Razorpay\Api\Api($key, $secret);
            $rz = $api->order->fetch($rzpOrderId);
            $data = is_array($rz) ? $rz : (method_exists($rz, 'toArray') ? $rz->toArray() : []);

            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            Log::channel('razorpay')->info('Razorpay webhook could not fetch order '.$rzpOrderId.': '.$e->getMessage());

            return null;
        }
    }

    protected function markPaymentLinksPaid(Order $order, string $paymentId): void
    {
        $link = $order->paymentLinks()
            ->whereIn('status', [PaymentLink::STATUS_ACTIVE, PaymentLink::STATUS_EXPIRED])
            ->latest('id')
            ->first();

        if (! $link) {
            return;
        }

        $link->update([
            'status' => PaymentLink::STATUS_PAID,
            'paid_at' => now(),
            'payment_ref' => $paymentId,
            'amount' => $order->payableAmount(),
        ]);

        $order->paymentLinks()
            ->where('id', '!=', $link->id)
            ->where('status', PaymentLink::STATUS_ACTIVE)
            ->update(['status' => PaymentLink::STATUS_CANCELLED]);
    }
}
