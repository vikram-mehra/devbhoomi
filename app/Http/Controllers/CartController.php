<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Services\CheckoutPricingService;
use App\Services\ShippingService;
use App\Services\GoogleAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index(CartService $cart, CheckoutPricingService $pricing, ShippingService $shipping)
    {
        $items = $cart->query()->get();
        $summary = $shipping->totalsForCart($items, $pricing, $this->estimatePincode());
        $spendOffer = app(\App\Services\CartSpendOfferService::class)->progress($summary['subtotal']);
        $spendDiscount = (float) ($spendOffer['discount'] ?? 0);
        $summary['spend_offer'] = $spendOffer;
        $summary['spend_discount'] = $spendDiscount;
        $summary['total'] = max(0, round($summary['total'] - $spendDiscount, 2));

        return view('market.cart', compact('items') + $summary);
    }

    public function summary(CartService $cart, CheckoutPricingService $pricing, ShippingService $shipping): JsonResponse
    {
        $items = $cart->query()->get();

        return response()->json($shipping->apiResponse($pricing->inclusiveSubtotal($items), $this->estimatePincode(), $items));
    }

    public function add(
        Request $request,
        CartService $cart,
        CheckoutPricingService $pricing,
        ShippingService $shipping
    ) {
        $request->validate([
            'product_variant_id' => 'required|exists:product_variants,id',
            'qty' => 'integer|min:1|max:10',
            'buy_now' => 'nullable|boolean',
        ]);
        $qty = (int) ($request->qty ?? 1);
        $variant = ProductVariant::query()->findOrFail((int) $request->product_variant_id);
        if (! $variant->isBuyable()) {
            if ($request->wantsJson()) {
                return response()->json(['error' => __('This option is unavailable or out of stock.')], 422);
            }
            return back()->with('error', __('This option is unavailable or out of stock.'));
        }

        $maxStock = min(10, (int) $variant->stock_qty);
        $existingItem = $cart->query()->where('product_variant_id', (int) $request->product_variant_id)->first();
        $existingQty = (int) ($existingItem?->qty ?? 0);
        if ($existingQty >= $maxStock) {
            $msg = __('Maximum :qty units allowed for this product.', ['qty' => $maxStock]);
            if ($request->wantsJson()) {
                return response()->json(['error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }
        if ($existingQty + $qty > $maxStock) {
            $allowed = $maxStock - $existingQty;
            $msg = __('You can only add :qty more unit(s) of this product (maximum :max allowed).', ['qty' => $allowed, 'max' => $maxStock]);
            if ($request->wantsJson()) {
                return response()->json(['error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        if ($qty > (int) $variant->stock_qty || ($existingQty + $qty) > (int) $variant->stock_qty) {
            $msg = __('Maximum :qty units allowed for this product.', ['qty' => $maxStock]);
            if ($request->wantsJson()) {
                return response()->json(['error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }
        $cart->add((int) $request->product_variant_id, $qty);
        GoogleAnalyticsService::flashAddToCart($variant, $qty, $request->boolean('buy_now'));

        if ($request->boolean('buy_now')) {
            if (\App\Services\HolidayModeService::isEnabled()) {
                if ($request->wantsJson()) {
                    return response()->json([
                        'error' => \App\Services\HolidayModeService::message(),
                        'holiday_mode' => true,
                    ], 403);
                }

                return redirect()->route('cart.index')->with('error', \App\Services\HolidayModeService::message());
            }

            return redirect()->route('checkout.index');
        }

        if ($request->wantsJson()) {
            $items = $cart->query()->get();
            $cartItem = $items->firstWhere('product_variant_id', (int) $request->product_variant_id);
            $totals = $shipping->apiResponse($pricing->inclusiveSubtotal($items), $this->estimatePincode(), $items);
            $html = view('market.partials.cart-drawer-items', [
                'layoutCartItems' => $items,
                'layoutSpendOffer' => $totals['spend_offer'] ?? [],
            ])->render();

            return response()->json([
                'success' => true,
                'message' => __('Item added to cart'),
                'cart_item_id' => $cartItem?->id,
                'qty' => $cartItem?->qty ?? $qty,
                'html' => $html,
                'totals' => $totals,
                'items' => $items->map(fn ($it) => [
                    'id' => $it->id,
                    'product_variant_id' => $it->product_variant_id,
                    'qty' => $it->qty,
                    'stock' => (int) ($it->variant->stock_qty ?? 10),
                    'max_qty' => min(10, (int) ($it->variant->stock_qty ?? 10)),
                ]),
                'ga_events' => session()->pull('ga_events', [])
            ]);
        }

        return back()->with('mk_cart_toast', true);
    }

    public function update(
        Request $request,
        CartItem $item,
        CartService $cart,
        CheckoutPricingService $pricing,
        ShippingService $shipping
    ) {
        $this->authorizeItem($item, $cart);
        $request->validate(['qty' => 'required|integer|min:1|max:10']);
        
        $oldQty = (int) $item->qty;
        $newQty = (int) $request->qty;

        $variant = $item->variant;
        $maxStock = min(10, (int) ($variant?->stock_qty ?? 10));
        if ($variant && $newQty > $maxStock) {
            $msg = __('Maximum :qty units allowed for this product.', ['qty' => $maxStock]);
            if ($request->wantsJson()) {
                return response()->json(['error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        $item->update(['qty' => $newQty]);
        if (auth()->check()) {
            $cart->recordUserActivity((int) auth()->id());
        }

        if ($newQty > $oldQty) {
            $variant = $item->variant;
            $variant->loadMissing('product');
            GoogleAnalyticsService::flashAddToCart($variant, $newQty - $oldQty);
        }

        if ($request->wantsJson()) {
            $items = $cart->query()->get();
            $totals = $shipping->apiResponse($pricing->inclusiveSubtotal($items), $this->estimatePincode(), $items);
            $html = view('market.partials.cart-drawer-items', [
                'layoutCartItems' => $items,
                'layoutSpendOffer' => $totals['spend_offer'] ?? [],
            ])->render();

            return response()->json([
                'success' => true,
                'html' => $html,
                'totals' => $totals,
                'items' => $items->map(fn ($it) => [
                    'id' => $it->id,
                    'product_variant_id' => $it->product_variant_id,
                    'qty' => $it->qty,
                    'stock' => (int) ($it->variant->stock_qty ?? 10),
                    'max_qty' => min(10, (int) ($it->variant->stock_qty ?? 10)),
                ]),
                'ga_events' => session()->pull('ga_events', [])
            ]);
        }

        return back()->with('status', 'Cart updated');
    }

    public function destroy(
        Request $request,
        CartItem $item,
        CartService $cart,
        CheckoutPricingService $pricing,
        ShippingService $shipping
    ) {
        $this->authorizeItem($item, $cart);
        $item->delete();
        if (auth()->check()) {
            $cart->recordUserActivity((int) auth()->id());
        }

        if ($request->wantsJson()) {
            $items = $cart->query()->get();
            $totals = $shipping->apiResponse($pricing->inclusiveSubtotal($items), $this->estimatePincode(), $items);
            $html = view('market.partials.cart-drawer-items', [
                'layoutCartItems' => $items,
                'layoutSpendOffer' => $totals['spend_offer'] ?? [],
            ])->render();

            return response()->json([
                'success' => true,
                'html' => $html,
                'totals' => $totals,
                'items' => $items->map(fn ($it) => [
                    'id' => $it->id,
                    'product_variant_id' => $it->product_variant_id,
                    'qty' => $it->qty,
                    'stock' => (int) ($it->variant->stock_qty ?? 10),
                    'max_qty' => min(10, (int) ($it->variant->stock_qty ?? 10)),
                ])
            ]);
        }

        return back()->with('status', 'Removed');
    }

    protected function estimatePincode(): ?string
    {
        if (! auth()->check()) {
            return null;
        }

        return optional(auth()->user()->addresses()->orderByDesc('is_default')->first())->pincode;
    }

    protected function authorizeItem(CartItem $item, CartService $cart): void
    {
         
        if (auth()->check()) {
            abort_unless((int) $item->user_id === (int) auth()->id(), 403);
        } else {
            abort_unless($item->session_id === $cart->sessionKey(), 403);
        }
    }
}
