<?php

namespace App\Services;

use Illuminate\Support\Collection;

class CheckoutPricingService
{
    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\CartItem>  $items
     */
    public function subtotal(Collection $items): float
    {
        $subtotal = 0.0;
        foreach ($items as $item) {
            $item->variant->loadMissing('product');
            $gstPercent = (float) ($item->variant->product->gst ?? 0);
            $line = $item->cartUnitPrice() * $item->qty;
            if ($gstPercent > 0) {
                $tax = $line * ($gstPercent / (100 + $gstPercent));
                $subtotal += ($line - $tax);
            } else {
                $subtotal += $line;
            }
        }

        return \App\Support\Rupee::round($subtotal);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\CartItem>  $items
     */
    public function inclusiveSubtotal(Collection $items): float
    {
        return \App\Support\Rupee::round($items->sum(fn ($item) => $item->cartUnitPrice() * $item->qty));
    }

    /**
     * GST extracted from each product's gst % (inclusive of GST).
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\CartItem>  $items
     */
    public function taxAmount(Collection $items): float
    {
        $tax = 0.0;
        foreach ($items as $item) {
            $item->variant->loadMissing('product');
            $gstPercent = (float) ($item->variant->product->gst ?? 0);
            if ($gstPercent <= 0) {
                continue;
            }
            $line = $item->cartUnitPrice() * $item->qty;
            $tax += $line * ($gstPercent / (100 + $gstPercent));
        }

        return \App\Support\Rupee::round($tax);
    }

    public function grandTotal(float $subtotal, float $shipping, float $tax, float $discount): float
    {
        return \App\Support\Rupee::round(max(0, $subtotal + $shipping - $discount + $tax));
    }
}
