<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\OrderPaymentLinkMail;
use App\Models\Order;
use App\Models\PaymentLink;
use App\Services\CouponService;
use App\Services\OrderConfirmationMailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PrepaymentOrderAdminController extends Controller
{
    public function index(Request $request)
    {
        $unpaidScope = function ($q) {
            $q->whereNull('payment_status')
                ->orWhereNotIn('payment_status', ['paid', 'refunded']);
        };

        $query = Order::query()
            ->with(['user', 'items', 'shippingAddress', 'address', 'latestPaymentLink'])
            ->where($unpaidScope);

        if (filled($request->order_id)) {
            $term = trim((string) $request->order_id);
            $query->where(function ($q) use ($term) {
                $q->where('id', $term)
                    ->orWhere('order_number', 'like', '%'.$term.'%');
            });
        }
        if (filled($request->customer)) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $request->customer)).'%';
            $query->where(function ($q) use ($term) {
                $q->where('customer_name', 'like', $term)
                    ->orWhere('customer_email', 'like', $term)
                    ->orWhere('customer_phone', 'like', $term)
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', $term)->orWhere('email', 'like', $term))
                    ->orWhereHas('shippingAddress', fn ($sq) => $sq->where('phone', 'like', $term));
            });
        }
        if (filled($request->payment_status)) {
            $query->where('payment_status', $request->payment_status);
        }
        if (filled($request->order_status)) {
            $query->where('status', $request->order_status);
        }
        if (filled($request->payment_method)) {
            $query->where('payment_method', $request->payment_method);
        }
        if (filled($request->date_from)) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if (filled($request->date_to)) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $orders = $query->latest()->paginate(20)->withQueryString();

        $baseUnpaid = Order::query()->where($unpaidScope);
        $stats = [
            'total_unpaid' => (int) (clone $baseUnpaid)->count(),
            'pending_unpaid' => (int) (clone $baseUnpaid)->where('payment_status', 'unpaid')->count(),
            'failed_payment' => (int) (clone $baseUnpaid)->where('payment_status', 'failed')->count(),
            'total_amount' => (float) (clone $baseUnpaid)->sum('total'),
            'active_links' => (int) PaymentLink::query()
                ->active()
                ->whereHas('order', fn ($oq) => $oq->whereNotIn('payment_status', ['paid', 'refunded']))
                ->count(),
        ];

        return view('admin.prepayment-orders.index', compact('orders', 'stats'));
    }

    public function edit(Order $order)
    {
        $order->load(['user', 'items.variant.product', 'shippingAddress', 'address', 'activityLogs.user', 'paymentLinks.creator']);

        return view('admin.prepayment-orders.edit', compact('order'));
    }

    public function update(Request $request, Order $order)
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'status' => ['required', 'string', Rule::in(Order::allowedStatusValues())],
            'payment_method' => ['required', 'string', Rule::in(['razorpay', 'cod'])],
            'payment_status' => ['required', 'string', Rule::in(array_keys(Order::paymentStatusOptions()))],
            'payment_ref' => ['nullable', 'string', 'max:120'],
            'shipping' => ['required', 'numeric', 'min:0', 'max:99999'],
            'discount' => ['required', 'numeric', 'min:0', 'max:999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'address_name' => ['nullable', 'string', 'max:120'],
            'address_phone' => ['nullable', 'string', 'max:30'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:120'],
            'address_state' => ['nullable', 'string', 'max:120'],
            'address_pincode' => ['nullable', 'string', 'max:20'],
            'items' => ['nullable', 'array'],
            'items.*.qty' => ['required', 'integer', 'min:0', 'max:99'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999'],
        ]);

        $wasPaid = $order->payment_status === 'paid';
        $justMarkedPaid = false;

        DB::transaction(function () use ($order, $data, $wasPaid, &$justMarkedPaid) {
            $order->load('items', 'shippingAddress');

            // Update order line items & recalculate subtotal
            $subtotal = 0.0;
            $itemsInput = $data['items'] ?? [];
            if (! empty($itemsInput)) {
                $remainingCount = 0;
                foreach ($order->items as $item) {
                    if (! isset($itemsInput[$item->id])) {
                        $subtotal += (float) $item->line_total;
                        $remainingCount++;
                        continue;
                    }
                    $qty = (int) $itemsInput[$item->id]['qty'];
                    $unitPrice = \App\Support\Rupee::round($itemsInput[$item->id]['unit_price']);

                    if ($qty <= 0 && $order->items->count() > 1) {
                        $item->delete();
                        continue;
                    }
                    $qty = max(1, $qty);
                    $lineTotal = \App\Support\Rupee::round($qty * $unitPrice);
                    $item->update([
                        'qty' => $qty,
                        'unit_price' => $unitPrice,
                        'line_total' => $lineTotal,
                    ]);
                    $subtotal += $lineTotal;
                    $remainingCount++;
                }
                if ($remainingCount === 0) {
                    $subtotal = (float) $order->subtotal;
                }
            } else {
                $subtotal = (float) $order->subtotal;
            }

            $shipping = \App\Support\Rupee::round($data['shipping']);
            $discount = \App\Support\Rupee::round($data['discount']);
            $subtotal = \App\Support\Rupee::round($subtotal);
            $total = max(0, \App\Support\Rupee::round($subtotal + $shipping - $discount));

            $newStatus = $data['status'];
            $newPaymentStatus = $data['payment_status'];

            if ($newPaymentStatus === 'paid' && ! $wasPaid) {
                $justMarkedPaid = true;
                if (in_array($newStatus, ['pending', 'placed', 'cancelled'], true)) {
                    $newStatus = 'confirmed';
                }
            }

            $order->update([
                'customer_name' => trim($data['customer_name']),
                'customer_email' => filled($data['customer_email'] ?? null) ? trim($data['customer_email']) : null,
                'customer_phone' => filled($data['customer_phone'] ?? null) ? trim($data['customer_phone']) : null,
                'status' => $newStatus,
                'payment_method' => $data['payment_method'],
                'payment_status' => $newPaymentStatus,
                'payment_ref' => filled($data['payment_ref'] ?? null) ? trim($data['payment_ref']) : $order->payment_ref,
                'subtotal' => $subtotal,
                'shipping' => $shipping,
                'discount' => $discount,
                'total' => $total,
                'notes' => $data['notes'] ?? null,
                'confirmed_at' => ($newStatus === 'confirmed' && ! $order->confirmed_at) ? now() : $order->confirmed_at,
            ]);

            // Sync active payment link amount or settle if marked paid
            if ($justMarkedPaid) {
                $order->paymentLinks()
                    ->where('status', PaymentLink::STATUS_ACTIVE)
                    ->update([
                        'status' => PaymentLink::STATUS_PAID,
                        'paid_at' => now(),
                        'payment_ref' => $order->payment_ref ?: $order->razorpay_payment_id,
                    ]);
            } else {
                $order->paymentLinks()
                    ->where('status', PaymentLink::STATUS_ACTIVE)
                    ->update([
                        'amount' => $order->payableAmount(),
                    ]);
            }

            if ($order->shippingAddress && filled($data['address_line1'] ?? null)) {
                $order->shippingAddress->update([
                    'name' => trim((string) ($data['address_name'] ?: $data['customer_name'])),
                    'phone' => trim((string) ($data['address_phone'] ?: $data['customer_phone'])),
                    'line1' => trim((string) $data['address_line1']),
                    'line2' => filled($data['address_line2'] ?? null) ? trim((string) $data['address_line2']) : null,
                    'city' => trim((string) ($data['address_city'] ?? '')),
                    'state' => trim((string) ($data['address_state'] ?? '')),
                    'pincode' => trim((string) ($data['address_pincode'] ?? '')),
                ]);
            }

            DB::table('order_activity_logs')->insert([
                'order_id' => $order->id,
                'user_id' => auth()->id(),
                'activity' => 'Prepayment order updated',
                'description' => sprintf(
                    'Order updated by Admin. Total: ₹%s (Subtotal: ₹%s, Shipping: ₹%s, Discount: ₹%s), Payment: %s.',
                    number_format($total, 0),
                    number_format($subtotal, 0),
                    number_format($shipping, 0),
                    number_format($discount, 0),
                    ucfirst($newPaymentStatus)
                ),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $fresh = $order->fresh();
        app(CouponService::class)->syncUsageWithOrder($fresh);

        if ($justMarkedPaid) {
            app(OrderConfirmationMailService::class)->dispatchForOrder($fresh);

            return redirect()
                ->route('admin.prepayment-orders.index')
                ->with('status', __('Order #:number marked as Paid and confirmed.', ['number' => $fresh->order_number]));
        }

        return back()->with('status', __('Prepayment order #:number updated successfully.', ['number' => $fresh->order_number]));
    }

    public function generatePaymentLink(Request $request, Order $order)
    {
        if ($order->payment_status === 'paid') {
            return back()->with('error', __('Order #:number is already paid.', ['number' => $order->order_number]));
        }

        if ($order->payableAmount() <= 0) {
            return back()->with('error', __('Order #:number has zero payable amount.', ['number' => $order->order_number]));
        }

        $expiryDays = max(1, min(30, (int) $request->input('expiry_days', 7)));
        $link = $this->createOrRefreshLink($order, $expiryDays);

        return back()
            ->with('status', __('Payment link generated for Order #:number (valid for :days days).', [
                'number' => $order->order_number,
                'days' => $expiryDays,
            ]))
            ->with('generated_payment_link', [
                'order_number' => $order->order_number,
                'url' => $link->effectiveUrl(),
            ]);
    }

    public function sendPaymentLinkEmail(Request $request, Order $order)
    {
        if ($order->payment_status === 'paid') {
            return back()->with('error', __('Order #:number is already paid.', ['number' => $order->order_number]));
        }

        $recipient = $order->customerDisplayEmail();
        if (! $recipient) {
            return back()->with('error', __('No customer email address is saved on Order #:number.', ['number' => $order->order_number]));
        }

        $link = $order->activePaymentLink();
        if (! $link) {
            $link = $this->createOrRefreshLink($order, 7);
            $order->refresh();
        }

        try {
            $order->loadMissing(['items', 'shippingAddress', 'address', 'user']);
            Mail::to($recipient)->send(new OrderPaymentLinkMail($order, $link));

            $link->forceFill(['sent_at' => now()])->save();

            DB::table('order_activity_logs')->insert([
                'order_id' => $order->id,
                'user_id' => auth()->id(),
                'activity' => 'Payment link emailed',
                'description' => 'Payment link emailed to '.$recipient.' for ₹'.number_format($order->payableAmount(), 0).'.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return back()->with('status', __('Payment link emailed to :email for Order #:number.', [
                'email' => $recipient,
                'number' => $order->order_number,
            ]));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('Could not send payment link email: :msg', ['msg' => $e->getMessage()]));
        }
    }

    private function createOrRefreshLink(Order $order, int $expiryDays = 7): PaymentLink
    {
        return DB::transaction(function () use ($order, $expiryDays) {
            // Cancel any previously active links for this order
            $order->paymentLinks()
                ->where('status', PaymentLink::STATUS_ACTIVE)
                ->update(['status' => PaymentLink::STATUS_CANCELLED]);

            $token = Str::random(40);
            $url = route('pay.link.show', $token);
            $expiresAt = now()->addDays($expiryDays);

            $orderUpdate = [
                'payment_method' => 'razorpay',
                'payment_status' => 'unpaid',
            ];

            // Reopen cancelled/failed unpaid order so customer can complete payment
            if ($order->status === 'cancelled') {
                $orderUpdate['status'] = 'pending';
            }

            $order->update($orderUpdate);

            $link = PaymentLink::create([
                'order_id' => $order->id,
                'created_by' => auth()->id(),
                'token' => $token,
                'url' => $url,
                'amount' => $order->payableAmount(),
                'status' => PaymentLink::STATUS_ACTIVE,
                'expires_at' => $expiresAt,
            ]);

            DB::table('order_activity_logs')->insert([
                'order_id' => $order->id,
                'user_id' => auth()->id(),
                'activity' => 'Payment link generated',
                'description' => 'Payment link generated for ₹'.number_format($order->payableAmount(), 0)
                    .' (expires '.$expiresAt->timezone(config('app.timezone'))->format('d M Y, h:i A').').',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $link;
        });
    }
}
