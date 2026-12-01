<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Review;
use App\Services\ProductStorefrontService;
use Illuminate\Http\Request;

class ReviewAdminController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->get('status', 'all');
        $rating = $request->get('rating');
        $search = trim((string) $request->get('q', ''));

        $q = Review::query()->with(['product.images', 'user']);

        if ($status === 'pending') {
            $q->where('is_approved', false);
        } elseif ($status === 'approved') {
            $q->where('is_approved', true);
        }

        if ($rating !== null && $rating !== '' && in_array((int) $rating, [1, 2, 3, 4, 5], true)) {
            $q->where('rating', (int) $rating);
        }

        if ($search !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
            $q->where(function ($qq) use ($term) {
                $qq->where('title', 'like', $term)
                    ->orWhere('body', 'like', $term)
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $term))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term));
            });
        }

        $reviews = $q->orderBy('is_approved', 'asc')
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        $counts = [
            'all' => Review::count(),
            'pending' => Review::where('is_approved', false)->count(),
            'approved' => Review::where('is_approved', true)->count(),
        ];

        return view('admin.reviews', compact('reviews', 'counts', 'status', 'rating', 'search'));
    }

    public function approve(Review $review)
    {
        if (! $review->is_approved) {
            $review->update(['is_approved' => true]);
            $this->recalculateProductRating($review->product_id);
        }

        return back()->with('status', __('Review approved and is now visible on the product page.'));
    }

    public function unapprove(Review $review)
    {
        if ($review->is_approved) {
            $review->update(['is_approved' => false]);
            $this->recalculateProductRating($review->product_id);
        }

        return back()->with('status', __('Review moved back to pending and hidden from the website.'));
    }

    public function bulkApprove(Request $request)
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('review_ids', []))));
        if ($ids === []) {
            return back()->with('error', __('Please select at least one review to approve.'));
        }

        $reviews = Review::whereIn('id', $ids)->get(['id', 'product_id', 'is_approved']);
        $productIds = $reviews->pluck('product_id')->unique()->all();

        Review::whereIn('id', $ids)->update(['is_approved' => true]);

        foreach ($productIds as $pid) {
            $this->recalculateProductRating((int) $pid);
        }

        return back()->with('status', __(':count review(s) approved and published.', ['count' => count($ids)]));
    }

    public function destroy(Review $review)
    {
        $productId = (int) $review->product_id;
        $review->delete();
        $this->recalculateProductRating($productId);

        return back()->with('status', __('Review deleted.'));
    }

    private function recalculateProductRating(int $productId): void
    {
        $product = Product::find($productId);
        if (! $product) {
            return;
        }

        $stats = Review::where('product_id', $productId)
            ->where('is_approved', true)
            ->selectRaw('AVG(rating) as avg_rating, COUNT(*) as total')
            ->first();

        $product->update([
            'rating_avg' => round((float) ($stats->avg_rating ?? 0), 2),
            'rating_count' => (int) ($stats->total ?? 0),
        ]);

        app(ProductStorefrontService::class)->flushHomeCaches();
    }
}
