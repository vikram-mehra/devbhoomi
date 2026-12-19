<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Models\Setting;

/**
 * 4x6 inch Shadowfax shipping label, drawn by the same PDF generator as the
 * Delhivery label (same layout, SHADOWFAX in the courier cell). Built from the
 * order and company settings, so it needs no extra Shadowfax API call.
 */
class ShadowfaxShippingLabelService
{
    private DelhiveryLabelPdfGenerator $pdf;

    public function __construct(?DelhiveryLabelPdfGenerator $pdf = null)
    {
        $this->pdf = $pdf ?: new DelhiveryLabelPdfGenerator();
    }

    public function generatePdf(Order $order): string
    {
        $order->loadMissing(['user', 'items.variant.product', 'shippingAddress', 'address', 'latestShipment']);

        return $this->pdf->generate($this->buildLabelData($order));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildLabelData(Order $order): array
    {
        $awb = (string) ($order->awb() ?? '');
        $raw = $order->latestShipment?->raw_response;
        $raw = is_array($raw) ? $raw : [];

        $addr = $order->shippingAddress ?: $order->address;
        $customerName = trim((string) ($order->customer_name ?: ($addr->name ?? $order->user->name ?? 'Customer')));
        $phone = preg_replace('/\D+/', '', (string) ($addr->phone ?? '')) ?? '';
        $pincode = preg_replace('/\D+/', '', (string) ($addr->pincode ?? '')) ?? '';

        $streetAddress = implode(', ', array_values(array_filter([
            trim((string) ($addr->line1 ?? '')),
            trim((string) ($addr->line2 ?? '')),
        ], fn ($v) => $v !== '')));

        $city = trim((string) ($addr->city ?? ''));
        $state = trim((string) ($addr->state ?? ''));
        $destinationLine = trim(implode(' ', array_filter([$city, $state !== '' ? '('.$state.')' : ''])));

        // Shadowfax may return a sort/hub code with the order; show it when present.
        $sortCode = '';
        foreach (['data.sort_code', 'data.destination_hub', 'data.dest_hub_code', 'data.hub_code', 'sort_code'] as $key) {
            $v = trim((string) data_get($raw, $key, ''));
            if ($v !== '') {
                $sortCode = $v;
                break;
            }
        }

        $isCod = strtolower((string) $order->payment_method) === 'cod';

        $brandName = trim((string) Setting::getValue('company_name', 'Devbhoomi Naturals')) ?: 'Devbhoomi Naturals';
        $sellerAddress = trim((string) Setting::getValue('company_address', ''));
        $pickupPin = preg_replace('/\D+/', '', (string) config('couriers.pickup.pincode', '')) ?? '';
        if ($sellerAddress !== '' && strlen($pickupPin) === 6 && ! preg_match('/\b\d{6}\b/', $sellerAddress)) {
            $sellerAddress .= ' '.$pickupPin;
        }
        $sellerGst = trim((string) Setting::getValue('company_gst', ''));

        $itemNames = [];
        $itemsTotal = 0.0;
        foreach ($order->items as $item) {
            $qty = max(1, (int) $item->qty);
            $lineTotal = (float) $item->line_total;
            if ($lineTotal <= 0) {
                $lineTotal = (float) $item->unit_price * $qty;
            }
            $itemsTotal += $lineTotal;

            $name = trim((string) $item->product_name);
            $variant = trim((string) ($item->variant_label ?: optional($item->variant)->size ?: ''));
            if ($name !== '' && $variant !== '' && stripos($name, $variant) === false) {
                $name .= ' '.$variant;
            }
            if ($name !== '') {
                $itemNames[] = $name.' x '.$qty;
            }
        }

        $grandTotal = (float) $order->total;
        $amount = number_format((int) round($grandTotal > 0 ? $grandTotal : $itemsTotal), 0, '.', '');
        // COD labels show what the courier must collect; prepaid labels show the order value.
        $collect = $isCod ? number_format((int) round((float) $order->payableAmount()), 0, '.', '') : $amount;

        $products = $itemNames !== [] ? implode(', ', $itemNames) : 'Order #'.$order->order_number;

        return [
            'courier' => 'shadowfax',
            'courier_name' => 'Shadowfax',
            'brand_name' => $brandName,
            'awb' => $awb,
            'pincode' => $pincode,
            'sort_code' => $sortCode,
            'ship_to_name' => $customerName,
            'ship_to_secondary' => $phone !== '' ? 'Ph: '.$phone : '',
            'ship_to_address' => $streetAddress,
            'ship_to_destination' => $destinationLine,
            'payment_mode' => $isCod ? 'COD' : 'Pre-paid',
            'shipping_mode' => 'Surface',
            'amount_display' => $collect,
            'seller_name' => $brandName,
            'seller_address' => $sellerAddress,
            'seller_gst' => $sellerGst,
            'order_date' => ($order->created_at ?? now())->tz('Asia/Kolkata')->format('Y-m-d H:i:s'),
            'items' => [[
                'name' => $products,
                'price' => $amount,
                'total' => $amount,
            ]],
            'total_price_display' => $amount,
            'total_grand_display' => $amount,
            'order_number' => (string) $order->order_number,
            'return_address' => $sellerAddress,
        ];
    }
}
