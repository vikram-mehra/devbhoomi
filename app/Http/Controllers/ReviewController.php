<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function store(Request $request, Product $product)
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:120',
            'body' => 'nullable|string|max:2000',
        ]);

        $existing = Review::where('product_id', $product->id)
            ->where('user_id', auth()->id())
            ->first();

        if ($existing) {
            if (! $existing->is_approved) {
                return back()->with('error', __('Your review for this product has already been submitted and is awaiting admin approval.'));
            }

            return back()->with('error', __('You already reviewed this product.'));
        }

        Review::create([
            'product_id' => $product->id,
            'user_id' => auth()->id(),
            'order_id' => $request->order_id,
            'rating' => $request->rating,
            'title' => $request->title,
            'body' => $request->body,
            'is_approved' => false,
        ]);

        return back()->with('status', __('Thanks for your review! It has been submitted and will be visible once approved by admin.'));
    }
}
