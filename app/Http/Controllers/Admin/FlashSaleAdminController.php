<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FlashSale;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\Request;

class FlashSaleAdminController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $status = (string) $request->get('status', '');

        $flashSales = FlashSale::query()
            ->with(['product' => function ($query) {
                $query->with(['images', 'variants']);
            }])
            ->when($q !== '', function ($query) use ($q) {
                $query->whereHas('product', function ($pq) use ($q) {
                    $pq->where('name', 'like', '%'.$q.'%')
                        ->orWhere('sku', 'like', '%'.$q.'%');
                });
            })
            ->when($status === 'active', function ($query) {
                $query->where('is_active', true)
                    ->where('starts_at', '<=', now())
                    ->where('ends_at', '>=', now());
            })
            ->when($status === 'upcoming', function ($query) {
                $query->where('is_active', true)
                    ->where('starts_at', '>', now());
            })
            ->when($status === 'expired', function ($query) {
                $query->where('ends_at', '<', now());
            })
            ->when($status === 'inactive', function ($query) {
                $query->where('is_active', false);
            })
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'base_price']);

        return view('admin.flash-sales', compact('flashSales', 'products', 'q', 'status'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_ids' => 'required|array|min:1',
            'product_ids.*' => 'required|exists:products,id',
            'discount_percent' => 'required|numeric|min:1|max:99',
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after:starts_at',
            'is_active' => 'nullable|boolean',
        ]);

        $discountPercent = (float) $validated['discount_percent'];
        $startsAt = Carbon::parse($validated['starts_at']);
        $endsAt = Carbon::parse($validated['ends_at']);
        $isActive = $request->boolean('is_active', true);

        $products = Product::whereIn('id', $validated['product_ids'])->get();
        $count = 0;

        foreach ($products as $product) {
            $salePrice = round((float) $product->base_price * (1 - ($discountPercent / 100)), 2);

            FlashSale::updateOrCreate(
                ['product_id' => $product->id],
                [
                    'discount_percent' => $discountPercent,
                    'sale_price' => $salePrice,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'is_active' => $isActive,
                ]
            );
            $count++;
        }

        return redirect()->route('admin.flash-sales.index')
            ->with('status', __(':count product(s) added to flash sale with :pct% discount.', ['count' => $count, 'pct' => $discountPercent]));
    }

    public function update(Request $request, FlashSale $flashSale)
    {
        $validated = $request->validate([
            'discount_percent' => 'required|numeric|min:1|max:99',
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after:starts_at',
            'is_active' => 'nullable|boolean',
        ]);

        $discountPercent = (float) $validated['discount_percent'];
        $startsAt = Carbon::parse($validated['starts_at']);
        $endsAt = Carbon::parse($validated['ends_at']);
        $isActive = $request->boolean('is_active');

        $product = $flashSale->product;
        $salePrice = $product ? round((float) $product->base_price * (1 - ($discountPercent / 100)), 2) : null;

        $flashSale->update([
            'discount_percent' => $discountPercent,
            'sale_price' => $salePrice,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'is_active' => $isActive,
        ]);

        return redirect()->route('admin.flash-sales.index')
            ->with('status', __('Flash sale updated.'));
    }

    public function toggle(FlashSale $flashSale)
    {
        $flashSale->update(['is_active' => ! $flashSale->is_active]);

        return back()->with('status', $flashSale->is_active ? __('Flash sale activated.') : __('Flash sale deactivated.'));
    }

    public function destroy(FlashSale $flashSale)
    {
        $flashSale->delete();

        return redirect()->route('admin.flash-sales.index')
            ->with('status', __('Flash sale removed.'));
    }
}
