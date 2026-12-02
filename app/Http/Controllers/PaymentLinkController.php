<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PaymentLink;
use App\Models\StockMovement;
use App\Services\CouponService;
use App\Services\GoogleAnalyticsService;
use App\Services\OrderConfirmationMailService;
use App\Services\StockLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentLinkController extends Controller
{
    public function show(string $token)
    {
        $paymentLink = PaymentLink::with(['order.items', 'order.shippingAddress', 'order.address', 'order.user'])
            ->where('token', $token)
            ->firstOrFail();

        $order = $paymentLink->order;
        abort_unless($order !== null, 404);

        $isPaid = $order->payment_status === 'paid' || $paymentLink->status === PaymentLink::STATUS_PAID;
        $isExpired = ! $isPaid && ($paymentLink->isExpired() || $paymentLink->status === PaymentLink::STATUS_CANCELLED);
        $isCancelled = ! $isPaid && in_array($order->status, ['cancelled', 'returned'], true);
        $payable = $order->payableAmount();
        $razorpayLive = $this->razorpayLive();
        $key = config('services.razorpay.key');

        $prefill = [
            'name' => $order->customerDisplayName(),
            'email' => (string) ($order->customerDisplayEmail() ?? ''),
            'contact' => preg_replace('/\D/', '', $order->customerDisplayPhone()),
        ];

        return view('market.pay-link', compact(
            'order',
            'paymentLink',
            'token',
            'isPaid',
            'isExpired',
            'isCancelled',
            'payable',
            'razorpayLive',
            'key',
            'prefill'
        ));
    }

    public function createRazorpayOrder(string $token)
    {
        if (\App\Services\HolidayModeService::isEnabled()) {
            return response()->json(['error' => 'holiday_mode', 'message' => \App\Services\HolidayModeService::message()], 403);
        }

        $paymentLink = PaymentLink::with('order')->where('token', $token)->firstOrFail();
        $order = $paymentLink->order;
        abort_unless($order !== null, 404);

        if ($order->payment_status === 'paid' || $paymentLink->status === PaymentLink::STATUS_PAID) {
            return response()->json(['error' => 'already_paid'], 422);
        }

        if (! $paymentLink->isActive() || in_array($order->status, ['cancelled', 'returned'], true)) {
            return response()->json(['error' => 'link_expired'], 422);
        }

        $payable = $order->payableAmount();
        if ($payable <= 0) {
            return response()->json(['error' => 'nothing_to_pay'], 422);
        }

        if (! $this->razorpayLive()) {
            return response()->json(['error' => 'gateway_not_configured'], 503);
        }

        try {
            $api = new \Razorpay\Api\Api(config('services.razorpay.key'), config('services.razorpay.secret'));
            $receipt = substr(preg_replace('/\s+/', '', 'PL-'.$order->order_number), 0, 40);
            $rz = $api->order->create([
                'receipt' => $receipt !== '' ? $receipt : (string) $order->id,
                'amount' => (int) round($payable * 100),
                'currency' => 'INR',
                'payment_capture' => 1,
            ]);

            return response()->json(['id' => $rz['id'], 'amount' => (int) $rz['amount']]);
        } catch (\Throwable $e) {
            Log::warning('Payment link Razorpay order create failed', [
                'order_id' => $order->id,
                'payment_link_id' => $paymentLink->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'order_create_failed'], 502);
        }
    }

    public function verify(Request $request, string $token)
    {
        $paymentLink = PaymentLink::with('order')->where('token', $token)->firstOrFail();
        $order = $paymentLink->order;
        abort_unless($order !== null, 404);

        if ($order->payment_status === 'paid') {
            return redirect()->route('pay.link.show', $token)->with('status', __('This order is already paid.'));
        }

        $request->validate([
            'razorpay_order_id' => 'required|string',
            'razorpay_payment_id' => 'required|string',
            'razorpay_signature' => 'required|string',
        ]);

        if (! $this->razorpayLive()) {
            return redirect()->route('pay.link.show', $token)->with('error', __('Payment gateway is not configured.'));
        }

        try {
            $api = new \Razorpay\Api\Api(config('services.razorpay.key'), config('services.razorpay.secret'));
            $api->utility->verifyPaymentSignature([
                'razorpay_order_id' => $request->razorpay_order_id,
                'razorpay_payment_id' => $request->razorpay_payment_id,
                'razorpay_signature' => $request->razorpay_signature,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Payment link Razorpay verify failed', [
                'order_id' => $order->id,
                'payment_link_id' => $paymentLink->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('pay.link.show', $token)
                ->with('error', __('Payment verification failed. If money was debited, please contact support with your order number.'));
        }

        $this->markPaid($paymentLink, $order, (string) $request->razorpay_payment_id);
        GoogleAnalyticsService::flashPurchase($order->fresh());

        return redirect()->route('pay.link.show', $token)
            ->with('status', __('Payment successful! Your order #:num is now confirmed.', ['num' => $order->order_number]));
    }

    public function dummyComplete(string $token)
    {
        abort_if($this->razorpayLive(), 403);

        $paymentLink = PaymentLink::with('order')->where('token', $token)->firstOrFail();
        $order = $paymentLink->order;
        abort_unless($order !== null, 404);

        if ($order->payment_status === 'paid') {
            return redirect()->route('pay.link.show', $token)->with('status', __('This order is already paid.'));
        }

        if (! $paymentLink->isActive()) {
            return redirect()->route('pay.link.show', $token)->with('error', __('This payment link has expired or been replaced.'));
        }

        $this->markPaid($paymentLink, $order, 'demo_pl_'.Str::lower(Str::random(12)));

        return redirect()->route('pay.link.show', $token)
            ->with('status', __('Payment successful (demo)! Your order #:num is now confirmed.', ['num' => $order->order_number]));
    }

    protected function razorpayLive(): bool
    {
        return (bool) (config('services.razorpay.key') && config('services.razorpay.secret'));
    }

    protected function markPaid(PaymentLink $paymentLink, Order $order, string $paymentRef): void
    {
        $sendMail = false;

        DB::transaction(function () use ($paymentLink, $order, $paymentRef, &$sendMail) {
            $locked = Order::query()->where('id', $order->id)->lockForUpdate()->firstOrFail();
            $wasPaid = $locked->payment_status === 'paid';

            $locked->update([
                'status' => in_array($locked->status, ['pending', 'placed', 'cancelled'], true) ? 'confirmed' : $locked->status,
                'payment_method' => 'razorpay',
                'payment_status' => 'paid',
                'payment_ref' => $paymentRef,
                'razorpay_payment_id' => Str::startsWith($paymentRef, 'pay_') ? $paymentRef : $locked->razorpay_payment_id,
                'confirmed_at' => $locked->confirmed_at ?: now(),
            ]);

            $paymentLink->update([
                'status' => PaymentLink::STATUS_PAID,
                'paid_at' => now(),
                'payment_ref' => $paymentRef,
                'amount' => $locked->payableAmount(),
            ]);

            $locked->paymentLinks()
                ->where('id', '!=', $paymentLink->id)
                ->where('status', PaymentLink::STATUS_ACTIVE)
                ->update(['status' => PaymentLink::STATUS_CANCELLED]);

            if (! $wasPaid) {
                $wasRestored = StockMovement::query()
                    ->where('order_id', $locked->id)
                    ->whereIn('type', [StockMovement::TYPE_PAYMENT_FAILED_RESTORE, StockMovement::TYPE_ORDER_CANCEL_RESTORE])
                    ->exists();

                if ($wasRestored) {
                    $locked->load('items.variant');
                    foreach ($locked->items as $item) {
                        if ($item->variant && (int) $item->variant->stock_qty >= (int) $item->qty) {
                            try {
                                app(StockLedgerService::class)->deductForOrderLine($item->variant, (int) $item->qty, $locked);
                            } catch (\Throwable $e) {
                                Log::warning('Stock re-deduct skipped on payment link settlement.', [
                                    'order_id' => $locked->id,
                                    'error' => $e->getMessage(),
                                ]);
                            }
                        }
                    }
                }

                app(CouponService::class)->redeemForOrder($locked->fresh());
                $sendMail = true;

                DB::table('order_activity_logs')->insert([
                    'order_id' => $locked->id,
                    'user_id' => auth()->id(),
                    'activity' => 'Paid via Payment Link',
                    'description' => 'Order paid via direct payment link (#'.$paymentLink->id.'). Payment Ref: '.$paymentRef.'.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        if ($sendMail) {
            app(OrderConfirmationMailService::class)->dispatchForOrder($order->fresh());
        }
    }
}
