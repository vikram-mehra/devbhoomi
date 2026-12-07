<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        if ($user && ! $user->canAccessAdminModule('dashboard')) {
            return redirect($user->adminHomeUrl());
        }

        $paid = Order::query()->paid();

        $revenue = (float) (clone $paid)->sum('total');
        $ordersCount = (clone $paid)->count();
        $pendingOrders = (clone $paid)->where('status', 'pending')->count();
        $deliveredOrders = (clone $paid)->where('status', 'delivered')->count();
        $todayOrders = (clone $paid)->whereDate('created_at', now()->toDateString())->count();
        $vendors = Vendor::count();
        $users = User::where('role', User::ROLE_USER)->count();
        $products = Product::count();

        $recent = (clone $paid)->with('user')->latest()->take(10)->get();

        $byStatus = (clone $paid)->select('status', DB::raw('count(*) as c'))->groupBy('status')->pluck('c', 'status');

        $chartDays = collect(range(6, 0))->map(function ($i) {
            return now()->subDays($i)->toDateString();
        });
        $chartFrom = now()->subDays(6)->startOfDay();
        $ordersByDayRaw = (clone $paid)
            ->where('created_at', '>=', $chartFrom)
            ->get(['created_at'])
            ->groupBy(function (Order $order) {
                return optional($order->created_at)->timezone(config('app.timezone'))->toDateString();
            })
            ->map->count();
        $ordersByDay = $chartDays->mapWithKeys(function ($day) use ($ordersByDayRaw) {
            return [$day => (int) ($ordersByDayRaw[$day] ?? 0)];
        });
        $chartMax = max(1, (int) $ordersByDay->max());

        return view('admin.dashboard', compact(
            'revenue', 'ordersCount', 'pendingOrders', 'deliveredOrders', 'todayOrders', 'vendors', 'users', 'products', 'recent', 'byStatus',
            'ordersByDay', 'chartMax', 'chartDays'
        ));
    }
}
