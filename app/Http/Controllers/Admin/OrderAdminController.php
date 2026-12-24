<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Models\Setting;
use App\Services\Courier\CourierManager;
use App\Services\CouponService;
use App\Services\DelhiveryTrackingSyncService;
use App\Services\OrderDispatchMailService;
use App\Services\StockLedgerService;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class OrderAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = Order::query()
            ->with(['user', 'items', 'shippingAddress', 'latestShipment'])
            ->whereIn('payment_status', ['paid', 'refunded']);

        if (filled($request->user_id)) {
            $query->where('user_id', $request->user_id);
        }
        if (filled($request->order_id)) {
            $query->where(function ($q) use ($request) {
                $q->where('id', $request->order_id)
                    ->orWhere('order_number', 'like', '%'.$request->order_id.'%');
            });
        }
        if (filled($request->customer_name)) {
            $query->where(function ($q) use ($request) {
                $q->where('customer_name', 'like', '%'.$request->customer_name.'%')
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', '%'.$request->customer_name.'%'));
            });
        }
        if (filled($request->mobile)) {
            $query->where(function ($q) use ($request) {
                $q->where('customer_phone', 'like', '%'.$request->mobile.'%')
                    ->orWhereHas('shippingAddress', fn ($sq) => $sq->where('phone', 'like', '%'.$request->mobile.'%'));
            });
        }
        if (in_array($request->payment_status, ['paid', 'refunded'], true)) {
            $query->where('payment_status', $request->payment_status);
        }
        $orderStatus = trim((string) $request->input('order_status', ''));
        if ($orderStatus !== '') {
            $query->where('status', $orderStatus);
        }
        if (filled($request->date_from)) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if (filled($request->date_to)) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $orders = $query->latest()->paginate(20)->withQueryString();

        $settledBase = Order::query()->whereIn('payment_status', ['paid', 'refunded']);
        $stats = [
            'total_orders' => (int) (clone $settledBase)->count(),
            'pending_orders' => (int) (clone $settledBase)->where('status', 'pending')->count(),
            'delivered_orders' => (int) (clone $settledBase)->where('status', 'delivered')->count(),
            'total_revenue' => (float) Order::where('payment_status', 'paid')->sum('total'),
            'today_orders' => (int) (clone $settledBase)->whereDate('created_at', now()->toDateString())->count(),
        ];

        $couriers = app(CourierManager::class)->availableDrivers();
        $filteredUser = filled($request->user_id) ? \App\Models\User::find($request->user_id) : null;

        return view('admin.orders.index', compact('orders', 'stats', 'couriers', 'filteredUser'));
    }

    public function show(Order $order)
    {
        $order->load(['user', 'items.variant.product', 'shippingAddress', 'activityLogs.user', 'trackingEvents', 'latestShipment']);

        return view('admin.orders.show', compact('order'));
    }

    public function updateStatus(Request $request, Order $order)
    {
        $request->validate([
            'status' => ['required', 'string', Rule::in(Order::allowedStatusValues())],
        ]);
        $previous = $order->status;
        $order->update(['status' => $request->status]);

        if ($request->status === 'confirmed' && $previous !== 'confirmed') {
            $order->confirmed_at = now();
            $order->save();
        }
        if ($request->status === 'shipped' && $previous !== 'shipped') {
            $order->shipped_at = now();
            $order->save();
        }
        if ($request->status === 'delivered' && $previous !== 'delivered') {
            $order->delivered_at = now();
            $order->delivery_date = now()->toDateString();
            $order->save();
        }

        if ($request->status === 'cancelled' && $previous !== 'cancelled') {
            app(StockLedgerService::class)->restoreOrderCancellation($order->fresh(), optional($request->user())->id);
        }

        app(CouponService::class)->syncUsageWithOrder($order->fresh());

        $this->sendOrderStatusEmail($order, $previous);

        return back()->with('status', 'Order status updated.');
    }

    public function updatePayment(Request $request, Order $order)
    {
        $request->validate(['payment_status' => ['required', 'string', Rule::in(array_keys(Order::paymentStatusOptions()))]]);
        $order->update(['payment_status' => $request->payment_status]);
        app(CouponService::class)->syncUsageWithOrder($order->fresh());

        return back()->with('status', 'Payment status updated.');
    }

    public function updateShipping(Request $request, Order $order, DelhiveryTrackingSyncService $sync)
    {
        $data = $request->validate([
            'courier_name' => ['nullable', 'string', 'max:80'],
            'tracking_id' => ['nullable', 'string', 'max:40'],
        ]);

        $awb = trim((string) ($data['tracking_id'] ?? ''));
        $courier = trim((string) ($data['courier_name'] ?? ''));
        if ($awb !== '' && $courier === '') {
            $courier = 'Delhivery';
        }

        $previousAwb = trim((string) $order->tracking_id);
        $order->update([
            'courier_name' => $courier !== '' ? $courier : null,
            'tracking_id' => $awb !== '' ? $awb : null,
        ]);

        if ($previousAwb !== $awb) {
            $sync->resetStoredTracking($order->fresh() ?: $order);
            $order->update([
                'courier_name' => $courier !== '' ? $courier : null,
                'tracking_id' => $awb !== '' ? $awb : null,
            ]);
        }

        if ($awb === '') {
            return back()->with('status', 'Shipping details updated.');
        }

        $freshOrder = $order->fresh(['latestShipment']) ?: $order;
        if ($previousAwb !== $awb && ! in_array($freshOrder->status, ['cancelled', 'returned', 'delivered'], true)) {
            if (! $freshOrder->shipped_at) {
                $freshOrder->forceFill(['shipped_at' => now()])->saveQuietly();
            }
        }

        $prefix = $freshOrder->usesDelhiveryCourier()
            ? 'Delhivery AWB saved.'
            : __('AWB saved.');

        return $this->respondWithTrackingRefresh($sync, $freshOrder, $prefix, app(CourierManager::class));
    }

    public function refreshTracking(Order $order, DelhiveryTrackingSyncService $sync, CourierManager $manager)
    {
        $order->loadMissing('latestShipment');
        if (! $order->awb()) {
            return back()->with('error', __('Save an AWB first, then refresh tracking.'));
        }

        return $this->respondWithTrackingRefresh($sync, $order, __('Tracking refresh requested.'), $manager);
    }

    protected function respondWithTrackingRefresh(
        DelhiveryTrackingSyncService $sync,
        Order $order,
        string $prefix,
        CourierManager $manager
    ) {
        if (! $order->usesDelhiveryCourier()) {
            return $this->respondWithCourierTrackingPoll($manager, $order, $prefix);
        }

        return $this->respondWithTrackingPoll($sync, $order, $prefix);
    }

    protected function respondWithTrackingPoll(DelhiveryTrackingSyncService $sync, Order $order, string $prefix)
    {
        try {
            $result = $sync->pollOrder($order, true);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', $prefix.' '.__('Delhivery request failed: :message', ['message' => $e->getMessage()]));
        }

        if ($result['ok']) {
            $status = $result['status'] ? ' '.$result['status'].'.' : '.';

            return back()->with('status', $prefix.' '.__('Delhivery tracking updated:').$status);
        }

        return back()->with('error', $prefix.' '.$sync->pollErrorMessage($result['error']));
    }

    protected function respondWithCourierTrackingPoll(CourierManager $manager, Order $order, string $prefix)
    {
        $shipment = $order->latestShipment;
        if (! $shipment) {
            return back()->with('error', $prefix.' '.__('No courier shipment found for this order.'));
        }

        $courier = $shipment->partnerLabel() ?: $order->courierDisplayName() ?: __('Courier');

        try {
            $result = $manager->trackShipment($shipment);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', $prefix.' '.__(':courier request failed: :message', [
                'courier' => $courier,
                'message' => $e->getMessage(),
            ]));
        }

        if ($result->success) {
            $status = $result->courierStatus ?: $result->status ?: __('Updated');

            return back()->with('status', $prefix.' '.__(':courier tracking updated:', ['courier' => $courier]).' '.$status.'.');
        }

        return back()->with('error', $prefix.' '.($result->message ?: __('Tracking could not be updated.')));
    }

    public function bulkUpdateStatus(Request $request)
    {
        if (! $request->filled('status') && $request->filled('order_status')) {
            $request->merge(['status' => $request->input('order_status')]);
        }

        $validated = $request->validate([
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['integer', Rule::exists('orders', 'id')],
            'status' => ['required', Rule::in(Order::allowedStatusValues())],
        ]);

        foreach (Order::whereIn('id', $validated['order_ids'])->get() as $order) {
            $previous = $order->status;
            $order->update(['status' => $validated['status']]);

            if ($validated['status'] === 'confirmed' && $previous !== 'confirmed') {
                $order->confirmed_at = now();
                $order->save();
            }
            if ($validated['status'] === 'shipped' && $previous !== 'shipped') {
                $order->shipped_at = now();
                $order->save();
            }
            if ($validated['status'] === 'delivered' && $previous !== 'delivered') {
                $order->delivered_at = now();
                $order->delivery_date = now()->toDateString();
                $order->save();
            }

            if ($validated['status'] === 'cancelled' && $previous !== 'cancelled') {
                app(StockLedgerService::class)->restoreOrderCancellation($order->fresh(), optional($request->user())->id);
            }

            app(CouponService::class)->syncUsageWithOrder($order->fresh());

            $this->sendOrderStatusEmail($order, $previous);
        }

        return back()->with('status', 'Bulk status updated successfully.');
    }

    public function bulkUpdateShipping(Request $request)
    {
        $validated = $request->validate([
            'order_ids' => ['required', 'array', 'min:1'],
            'order_ids.*' => ['integer', Rule::exists('orders', 'id')],
            'courier_name' => ['nullable', 'array'],
            'tracking_id' => ['nullable', 'array'],
        ]);

        foreach ($validated['order_ids'] as $id) {
            $order = Order::find($id);
            if ($order) {
                $awb = trim((string) $request->input("tracking_id.$id"));
                $courier = trim((string) $request->input("courier_name.$id"));
                if ($awb !== '' && $courier === '') {
                    $courier = 'Delhivery';
                }
                $previousAwb = trim((string) $order->tracking_id);
                $order->update([
                    'courier_name' => $courier !== '' ? $courier : null,
                    'tracking_id' => $awb !== '' ? $awb : null,
                ]);
                if ($previousAwb !== $awb) {
                    app(DelhiveryTrackingSyncService::class)->resetStoredTracking($order->fresh() ?: $order);
                    $order->update([
                        'courier_name' => $courier !== '' ? $courier : null,
                        'tracking_id' => $awb !== '' ? $awb : null,
                    ]);
                    if ($awb !== '' && ! in_array($order->status, ['cancelled', 'returned', 'delivered'], true)) {
                        if (! $order->shipped_at) {
                            $order->forceFill(['shipped_at' => now()])->saveQuietly();
                        }
                    }
                }
            }
        }

        return back()->with('status', 'Shipping details updated for selected orders.');
    }

    public function export(Request $request)
    {
        $type = $request->input('type', 'csv');
        $orders = Order::with('user')
            ->whereIn('payment_status', ['paid', 'refunded'])
            ->latest()
            ->get();
        $filename = 'orders-'.now()->format('Ymd-His').($type === 'excel' ? '.xls' : '.csv');

        $headers = [
            'Content-Type' => $type === 'excel' ? 'application/vnd.ms-excel' : 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        return response()->stream(function () use ($orders, $type) {
            $out = fopen('php://output', 'w');
            if ($type === 'excel') {
                fwrite($out, "Order ID\tCustomer\tPhone\tProducts\tAmount\tPayment\tPayment Status\tOrder Status\tDate\n");
                foreach ($orders as $order) {
                    fwrite($out, implode("\t", [
                        $order->order_number,
                        $order->customer_name ?: ($order->user->name ?? 'N/A'),
                        $order->customer_phone ?: 'N/A',
                        $order->items()->count(),
                        (float) $order->total,
                        strtoupper((string) $order->payment_method),
                        ucfirst((string) $order->payment_status),
                        Order::statusLabel($order->status),
                        optional($order->created_at)->format('d-m-Y H:i'),
                    ])."\n");
                }

                return;
            }

            fputcsv($out, ['Order ID', 'Customer', 'Phone', 'Products', 'Amount', 'Payment', 'Payment Status', 'Order Status', 'Date']);
            foreach ($orders as $order) {
                fputcsv($out, [
                    $order->order_number,
                    $order->customer_name ?: ($order->user->name ?? 'N/A'),
                    $order->customer_phone ?: 'N/A',
                    $order->items()->count(),
                    (float) $order->total,
                    strtoupper((string) $order->payment_method),
                    ucfirst((string) $order->payment_status),
                    Order::statusLabel($order->status),
                    optional($order->created_at)->format('d-m-Y H:i'),
                ]);
            }
            fclose($out);
        }, Response::HTTP_OK, $headers);
    }

    public function printInvoice(Order $order)
    {
        $order->load(['user', 'items.variant.product', 'shippingAddress']);
        $company = $this->companyData();

        return view('admin.orders.invoice', compact('order', 'company'));
    }

    public function downloadInvoicePdf(Order $order)
    {
        $order->load(['user', 'items.variant.product', 'shippingAddress']);
        $company = $this->companyData();
        $html = view('admin.orders.invoice-pdf', compact('order', 'company'))->render();

        return response($html, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="invoice-'.$order->order_number.'.html"',
        ]);
    }

    public function printShippingLabel(Order $order)
    {
        $order->load(['user', 'items.variant.product', 'shippingAddress']);
        $company = $this->companyData();

        $totalWeight = 0;
        foreach ($order->items as $item) {
            $weight = $item->weight_kg ?: optional(optional($item->variant)->product)->weight_kg ?: 0;
            $totalWeight += $weight * $item->qty;
        }

        return view('admin.orders.shipping-label', compact('order', 'company', 'totalWeight'));
    }

    public function delhiveryShippingLabel(Order $order, \App\Services\Shipping\DelhiveryShippingLabelService $labelService)
    {
        $order->load(['user', 'items.variant.product', 'shippingAddress', 'address', 'latestShipment']);

        if (! $order->hasDelhiveryAwb()) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->with('error', __('Delhivery shipping label is available only after a Delhivery AWB is generated.'));
        }

        $pdfBinary = $labelService->generatePdf($order);
        $filename = 'delhivery-shipping-label-'.$order->order_number.'.pdf';

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Content-Length' => (string) strlen($pdfBinary),
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function shadowfaxShippingLabel(Order $order, \App\Services\Shipping\ShadowfaxShippingLabelService $labelService)
    {
        $order->load(['user', 'items.variant.product', 'shippingAddress', 'address', 'latestShipment']);

        if (! $order->hasShadowfaxAwb()) {
            return redirect()
                ->route('admin.orders.show', $order)
                ->with('error', __('Shadowfax shipping label is available only after a Shadowfax AWB is generated.'));
        }

        $pdfBinary = $labelService->generatePdf($order);
        $filename = 'shadowfax-shipping-label-'.$order->order_number.'.pdf';

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Content-Length' => (string) strlen($pdfBinary),
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function sendDispatchMail(Order $order, OrderDispatchMailService $dispatchMail)
    {
        if (! $order->customerDisplayEmail()) {
            return back()->with('error', __('Customer email is missing on this order.'));
        }

        $sent = $dispatchMail->sendIfDispatched($order, true);

        return $sent
            ? back()->with('status', __('Order dispatched email with tracking ID has been sent to :email.', ['email' => $order->customerDisplayEmail()]))
            : back()->with('error', __('Could not send dispatch email. Please check mail configuration and logs.'));
    }

    private function sendOrderStatusEmail(Order $order, ?string $previousStatus): void
    {
        try {
            $recipient = $order->customerDisplayEmail();
            if (! $recipient) {
                return;
            }
            Mail::to($recipient)->send(new OrderStatusUpdatedMail($order, $previousStatus));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function companyData(): array
    {
        return [
            'name' => Setting::getValue('company_name', config('app.name')),
            'logo' => Setting::getValue('site_logo_url', ''),
            'gst' => Setting::getValue('company_gst', 'GSTIN-NA'),
            'phone' => Setting::getValue('company_phone', ''),
            'email' => Setting::getValue('company_email', ''),
            'address' => Setting::getValue('company_address', ''),
        ];
    }
}
