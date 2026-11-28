<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ReturnModel;
use App\Services\OrderTrackingService;

class OrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->only(['index']);
    }

    public function index()
    {
        $orders = Order::with(['items', 'latestShipment'])
            ->where('user_id', auth()->id())
            ->visibleInAccount()
            ->latest()
            ->paginate(15);

        return view('market.orders', compact('orders'));
    }

    public function show(Order $order)
    {
        if (auth()->check()) {
            if ($order->user_id && (int) $order->user_id === (int) auth()->id()) {
                // Authorized for logged in owner
            } elseif ($this->isAuthorizedGuestOrder($order)) {
                // Authorized via guest session
            } else {
                abort(403);
            }
        } else {
            abort_unless($this->isAuthorizedGuestOrder($order), 403);
        }

        $order->load(['items.variant.product', 'address', 'shippingAddress', 'trackingEvents']);
        $returnRequest = ReturnModel::query()->where('order_id', $order->id)->first();
        $shipment = app(OrderTrackingService::class)->shipmentForAuthorizedOrder($order);

        return view('market.order-show', compact('order', 'returnRequest', 'shipment'));
    }

    protected function isAuthorizedGuestOrder(Order $order): bool
    {
        $guestOrderId = session('guest_order_id');
        $guestOrderIds = session('guest_order_ids', []);

        if ($guestOrderId && (int) $guestOrderId === (int) $order->id) {
            return true;
        }

        return in_array((int) $order->id, array_map('intval', (array) $guestOrderIds), true);
    }
}
