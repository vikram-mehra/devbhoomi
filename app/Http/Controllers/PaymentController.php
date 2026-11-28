<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\CouponService;
use App\Services\OrderConfirmationMailService;
use App\Services\StockLedgerService;
use App\Services\GoogleAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    public function razorpay(Order $order)
    {
        if (\App\Services\HolidayModeService::isEnabled()) {
            return redirect()->route('orders.show', $order)->with('error', \App\Services\HolidayModeService::message());
        }

        $this->authorizeOrder($order);
        abort_unless($order->payment_method === 'razorpay', 400);

        if ($redirect = $this->redirectIfPaymentSettled($order)) {
            return $redirect;
        }

        $payable = $this->payableAmount($order);
        if ($payable <= 0) {
            return redirect()->route('orders.show', $order);
        }

        if ($this->razorpayDummy()) {
            return view('market.pay-razorpay-dummy', compact('order', 'payable'));
        }

        $key = config('services.razorpay.key');

        $order->loadMissing('address', 'shippingAddress', 'user');
        $prefill = [
            'name' => (string) ($order->customer_name ?: $order->shippingAddress?->name ?: $order->address?->name ?: $order->user?->name ?: ''),
            'email' => (string) ($order->customer_email ?: $order->shippingAddress?->email ?: $order->user?->email ?: ''),
            'contact' => preg_replace('/\D/', '', (string) ($order->customer_phone ?: $order->shippingAddress?->phone ?: $order->address?->phone ?: $order->user?->phone ?: '')),
        ];

        return view('market.pay-razorpay', compact('order', 'payable', 'key', 'prefill'));
    }

    public function razorpayDummyComplete(Order $order)
    {
        if (\App\Services\HolidayModeService::isEnabled()) {
            return redirect()->route('orders.show', $order)->with('error', \App\Services\HolidayModeService::message());
        }

        $this->authorizeOrder($order);
        abort_unless($order->payment_method === 'razorpay', 400);
        abort_if($this->razorpayLive(), 403);

        if ($redirect = $this->redirectIfPaymentSettled($order)) {
            return $redirect;
        }

        $payable = $this->payableAmount($order);
        if ($payable <= 0) {
            return redirect()->route('orders.show', $order);
        }

        $this->markOrderPaid($order, 'demo_'.Str::lower(Str::random(14)));
        GoogleAnalyticsService::flashPurchase($order);

        return redirect()->route('orders.show', $order)->with('status', __('Payment successful (demo).'));
    }

    public function razorpayVerify(Request $request)
    {
        if (\App\Services\HolidayModeService::isEnabled()) {
            $order = Order::find($request->order_id);
            $target = $order ? route('orders.show', $order) : route('market.home');
            return redirect($target)->with('error', __('Payment confirmation blocked: store is currently in holiday mode.'));
        }

        $request->validate([
            'razorpay_order_id' => 'required|string',
            'razorpay_payment_id' => 'required|string',
            'razorpay_signature' => 'required|string',
            'order_id' => 'required|exists:orders,id',
        ]);

        $order = Order::findOrFail($request->order_id);
        $this->authorizeOrder($order);
        abort_unless($order->payment_method === 'razorpay', 400);

        if ($order->payment_status === 'paid') {
            return redirect()->route('orders.show', $order)->with('status', __('Payment successful.'));
        }

        $secret = config('services.razorpay.secret');
        $key = config('services.razorpay.key');
        if (! $secret || ! $key) {
            return redirect()->route('orders.show', $order)
                ->with('error', __('Payment gateway is not configured.'));
        }

        $api = new \Razorpay\Api\Api($key, $secret);
        try {
            $api->utility->verifyPaymentSignature([
                'razorpay_order_id' => $request->razorpay_order_id,
                'razorpay_payment_id' => $request->razorpay_payment_id,
                'razorpay_signature' => $request->razorpay_signature,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Razorpay verify failed', ['e' => $e->getMessage()]);

            $this->failUnpaidOrder($order);

            return redirect()->route('orders.show', $order)->with('error', __('Payment verification failed. If money was debited, contact support with your order number.'));
        }

        $this->markOrderPaid($order, $request->razorpay_payment_id);
        GoogleAnalyticsService::flashPurchase($order);

        return redirect()->route('orders.show', $order)->with('status', __('Payment successful.'));
    }

    public function razorpayAbandon(Order $order)
    {
        $this->authorizeOrder($order);
        abort_unless($order->payment_method === 'razorpay', 400);

        if ($order->payment_status !== 'paid') {
            $this->failUnpaidOrder($order);
        }

        return response()->json(['ok' => true]);
    }

    public function createRazorpayOrder(Order $order)
    {
        if (\App\Services\HolidayModeService::isEnabled()) {
            return response()->json(['error' => 'holiday_mode', 'message' => \App\Services\HolidayModeService::message()], 403);
        }

        $this->authorizeOrder($order);
        abort_unless($order->payment_method === 'razorpay', 400);

        if ($order->payment_status === 'paid') {
            return response()->json(['error' => 'already_paid'], 422);
        }

        if (! $this->orderIsPayable($order)) {
            return response()->json(['error' => 'not_payable'], 422);
        }

        $payable = $this->payableAmount($order);
        if ($payable <= 0) {
            return response()->json(['error' => 'nothing_to_pay'], 422);
        }

        if (! config('services.razorpay.secret') || ! config('services.razorpay.key')) {
            return response()->json(['error' => 'gateway_not_configured'], 503);
        }

        try {
            $api = new \Razorpay\Api\Api(config('services.razorpay.key'), config('services.razorpay.secret'));
            $receipt = substr(preg_replace('/\s+/', '', $order->order_number), 0, 40);
            $rz = $api->order->create([
                'receipt' => $receipt !== '' ? $receipt : (string) $order->id,
                'amount' => (int) round($payable * 100),
                'currency' => 'INR',
                'payment_capture' => 1,
            ]);

            return response()->json(['id' => $rz['id'], 'amount' => (int) $rz['amount']]);
        } catch (\Throwable $e) {
            Log::warning('Razorpay order create failed', ['e' => $e->getMessage()]);

            return response()->json(['error' => 'order_create_failed'], 502);
        }
    }

    protected function authorizeOrder(Order $order): void
    {
        if (auth()->check()) {
            if ($order->user_id && (int) $order->user_id === (int) auth()->id()) {
                return;
            }
        }

        $guestOrderId = session('guest_order_id');
        $guestOrderIds = session('guest_order_ids', []);
        if ($guestOrderId && (int) $guestOrderId === (int) $order->id) {
            return;
        }
        if (in_array((int) $order->id, array_map('intval', (array) $guestOrderIds), true)) {
            return;
        }

        abort(403);
    }

    protected function orderIsPayable(Order $order): bool
    {
        if ($order->payment_method !== 'razorpay') {
            return false;
        }

        if (in_array($order->payment_status, ['paid', 'failed', 'refunded'], true)) {
            return false;
        }

        if (in_array($order->status, ['cancelled', 'returned'], true)) {
            return false;
        }

        return $this->payableAmount($order) > 0;
    }

    protected function redirectIfPaymentSettled(Order $order)
    {
        if ($order->payment_status === 'paid') {
            return redirect()->route('orders.show', $order)
                ->with('status', __('This order is already paid.'));
        }

        if (! $this->orderIsPayable($order)) {
            return redirect()->route('orders.show', $order)
                ->with('error', __('This payment link is no longer valid. Please place a new order if you still want these items.'));
        }

        return null;
    }

    protected function payableAmount(Order $order): float
    {
        return max(0, (float) $order->total - (float) $order->wallet_used);
    }

    protected function razorpayLive(): bool
    {
        return (bool) (config('services.razorpay.key') && config('services.razorpay.secret'));
    }

    protected function razorpayDummy(): bool
    {
        return ! $this->razorpayLive();
    }

    protected function failUnpaidOrder(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = Order::query()->where('id', $order->id)->lockForUpdate()->first();
            if (! $locked || $locked->payment_status === 'paid') {
                return;
            }

            $locked->update([
                'payment_status' => 'failed',
                'status' => 'cancelled',
            ]);

            app(CouponService::class)->releaseForOrder($locked->fresh(), true);
        });

        app(StockLedgerService::class)->restoreUnpaidOrderStock($order->fresh(), 'Payment failed or abandoned');
    }

    protected function markOrderPaid(Order $order, string $paymentRef): void
    {
        $sendMail = false;

        DB::transaction(function () use ($order, $paymentRef, &$sendMail) {
            $locked = Order::query()->where('id', $order->id)->lockForUpdate()->firstOrFail();
            $wasPaid = $locked->payment_status === 'paid';

            $locked->update([
                'status' => 'confirmed',
                'payment_status' => 'paid',
                'payment_ref' => $paymentRef,
                'razorpay_payment_id' => Str::startsWith($paymentRef, 'pay_') ? $paymentRef : $locked->razorpay_payment_id,
            ]);

            if (! $wasPaid) {
                app(CouponService::class)->redeemForOrder($locked->fresh());
                $sendMail = true;
            }
        });

        if ($sendMail) {
            app(OrderConfirmationMailService::class)->dispatchForOrder($order->fresh());
        }
    }
}
