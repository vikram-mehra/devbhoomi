<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CartSpendTier;
use App\Models\Setting;
use App\Services\CartSpendOfferService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CartSpendOfferAdminController extends Controller
{
    public function index()
    {
        $tiers = CartSpendTier::query()->ordered()->get();
        $enabled = app(CartSpendOfferService::class)->isEnabled();
        $heading = app(CartSpendOfferService::class)->heading();

        return view('admin.cart-spend-offers', compact('tiers', 'enabled', 'heading'));
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'enabled' => 'nullable|boolean',
            'heading' => 'nullable|string|max:120',
        ]);

        Setting::setValue(CartSpendOfferService::SETTING_ENABLED, $request->boolean('enabled') ? '1' : '0');
        Setting::setValue(CartSpendOfferService::SETTING_HEADING, trim((string) ($data['heading'] ?? '')));
        CartSpendOfferService::clearCache();

        return back()->with('status', __('Cart spend offer settings saved.'));
    }

    public function store(Request $request)
    {
        CartSpendTier::create($this->validated($request));

        return back()->with('status', __('Spend tier added.'));
    }

    public function update(Request $request, CartSpendTier $tier)
    {
        $tier->update($this->validated($request, $tier));

        return back()->with('status', __('Spend tier updated.'));
    }

    public function destroy(CartSpendTier $tier)
    {
        $tier->delete();

        return back()->with('status', __('Spend tier deleted.'));
    }

    public function toggle(CartSpendTier $tier)
    {
        $tier->update(['is_active' => ! $tier->is_active]);

        return back()->with('status', __('Spend tier status updated.'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, ?CartSpendTier $tier = null): array
    {
        $data = $request->validate([
            'min_amount' => [
                'required',
                'numeric',
                'min:1',
                Rule::unique('cart_spend_tiers', 'min_amount')->ignore($tier?->id),
            ],
            'discount_percent' => 'required|numeric|min:0.01|max:90',
            'is_active' => 'nullable|boolean',
        ]);

        $data['is_active'] = $request->boolean('is_active', true);
        $data['sort_order'] = (int) round((float) $data['min_amount']);

        return $data;
    }
}
