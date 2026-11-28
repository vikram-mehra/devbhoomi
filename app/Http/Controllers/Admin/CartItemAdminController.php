<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CartItemAdminController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:admin']);
    }

    public function index(Request $request)
    {
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $search = trim((string) $request->input('search', ''));
        $userId = $request->input('user_id');
        $dateField = $request->input('date_field', 'updated_at') === 'created_at' ? 'created_at' : 'updated_at';

        // Base query: Only customers who added items to cart (identified accounts)
        $query = CartItem::query()
            ->whereNotNull('user_id')
            ->with([
                'user',
                'variant.product' => function ($pq) {
                    $pq->with(['images', 'flashSale']);
                },
            ]);

        // Date range filter
        if (filled($dateFrom)) {
            $query->whereDate("cart_items.{$dateField}", '>=', $dateFrom);
        }
        if (filled($dateTo)) {
            $query->whereDate("cart_items.{$dateField}", '<=', $dateTo);
        }

        // Specific customer filter
        if (filled($userId)) {
            $query->where('cart_items.user_id', $userId);
        }

        // Search filter (Customer Name, Email, Phone, Product Name, SKU)
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($uq) use ($search) {
                    $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                })->orWhereHas('variant', function ($vq) use ($search) {
                    $vq->where('sku', 'like', "%{$search}%")
                        ->orWhere('size', 'like', "%{$search}%")
                        ->orWhereHas('product', function ($pq) use ($search) {
                            $pq->where('name', 'like', "%{$search}%");
                        });
                });
            });
        }

        // Sort
        $sort = $request->input('sort', 'latest');
        if ($sort === 'oldest') {
            $query->orderBy("cart_items.{$dateField}", 'asc');
        } elseif ($sort === 'qty_desc') {
            $query->orderByDesc('cart_items.qty');
        } else {
            $query->orderByDesc("cart_items.{$dateField}");
        }

        // Compute summary metrics (based on the current filtered scope)
        $statsQuery = clone $query;
        $allFilteredItems = $statsQuery->get();

        $stats = [
            'total_items' => $allFilteredItems->count(),
            'total_units' => $allFilteredItems->sum('qty'),
            'total_customers' => $allFilteredItems->pluck('user_id')->filter()->unique()->count(),
            'total_cart_value' => $allFilteredItems->sum(function (CartItem $item) {
                $variant = $item->variant;
                if (! $variant) {
                    return 0;
                }
                $price = $variant->effectivePrice();

                return $price * (int) $item->qty;
            }),
        ];

        $cartItems = $query->paginate(25)->withQueryString();

        $filteredUser = filled($userId) ? User::find($userId) : null;

        return view('admin.cart-items', compact(
            'cartItems',
            'stats',
            'dateFrom',
            'dateTo',
            'dateField',
            'search',
            'sort',
            'filteredUser'
        ));
    }

    public function export(Request $request): StreamedResponse
    {
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $search = trim((string) $request->input('search', ''));
        $userId = $request->input('user_id');
        $dateField = $request->input('date_field', 'updated_at') === 'created_at' ? 'created_at' : 'updated_at';

        $query = CartItem::query()
            ->whereNotNull('user_id')
            ->with(['user', 'variant.product'])
            ->orderByDesc("cart_items.{$dateField}");

        if (filled($dateFrom)) {
            $query->whereDate("cart_items.{$dateField}", '>=', $dateFrom);
        }
        if (filled($dateTo)) {
            $query->whereDate("cart_items.{$dateField}", '<=', $dateTo);
        }
        if (filled($userId)) {
            $query->where('cart_items.user_id', $userId);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($uq) use ($search) {
                    $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                })->orWhereHas('variant', function ($vq) use ($search) {
                    $vq->where('sku', 'like', "%{$search}%")
                        ->orWhere('size', 'like', "%{$search}%")
                        ->orWhereHas('product', function ($pq) use ($search) {
                            $pq->where('name', 'like', "%{$search}%");
                        });
                });
            });
        }

        $filename = 'customer-cart-products-'.now()->format('Y-m-d_His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Cart Item ID',
                'Customer ID',
                'Customer Name',
                'Customer Email',
                'Customer Phone',
                'Product Name',
                'Variant / Size',
                'SKU',
                'Quantity',
                'Unit Price (INR)',
                'Line Total (INR)',
                'Stock Available',
                'Added Date',
                'Last Updated',
            ]);

            $query->chunk(100, function ($items) use ($handle) {
                foreach ($items as $item) {
                    $user = $item->user;
                    $variant = $item->variant;
                    $product = $variant?->product;
                    $price = $variant ? (float) $variant->effectivePrice() : 0.0;
                    $total = $price * (int) $item->qty;

                    fputcsv($handle, [
                        $item->id,
                        $user?->id ?? '',
                        $user?->name ?? 'Guest / Deleted',
                        $user?->email ?? '',
                        $user?->phone ?? '',
                        $product?->name ?? 'Product Unavailable',
                        $variant?->label() ?? '',
                        $variant?->sku ?? '',
                        $item->qty,
                        number_format($price, 2, '.', ''),
                        number_format($total, 2, '.', ''),
                        $variant?->stock_qty ?? 0,
                        $item->created_at?->format('Y-m-d H:i:s') ?? '',
                        $item->updated_at?->format('Y-m-d H:i:s') ?? '',
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
