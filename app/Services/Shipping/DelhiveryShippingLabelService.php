<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Models\Setting;
use App\Models\Shipment;
use App\Services\Courier\Clients\DelhiveryClient;

class DelhiveryShippingLabelService
{
    private DelhiveryLabelPdfGenerator $pdf;

    public function __construct(?DelhiveryLabelPdfGenerator $pdf = null)
    {
        $this->pdf = $pdf ?: new DelhiveryLabelPdfGenerator();
    }

    /**
     * Build the 4x6 inch Delhivery shipping label PDF binary for an order.
     */
    public function generatePdf(Order $order): string
    {
        $order->loadMissing(['user', 'items.variant.product', 'shippingAddress', 'address', 'latestShipment']);

        return $this->pdf->generate($this->buildLabelData($order));
    }

    /**
     * Assemble all fields for the Delhivery 4x6 shipping label.
     *
     * @return array<string, mixed>
     */
    public function buildLabelData(Order $order): array
    {
        $awb = (string) ($order->awb() ?? '');
        $shipment = $order->latestShipment;
        $slip = $this->resolvePackingSlipMetadata($shipment, $awb);

        $addr = $order->shippingAddress ?: $order->address;
        $customerName = trim((string) ($order->customer_name ?: ($addr->name ?? $order->user->name ?? 'Customer')));
        $pincode = preg_replace('/\D+/', '', (string) ($addr->pincode ?? data_get($slip, 'pin', ''))) ?? '';

        $addressLines = array_values(array_filter([
            trim((string) ($addr->line1 ?? '')),
            trim((string) ($addr->line2 ?? '')),
        ], fn ($v) => $v !== ''));
        $streetAddress = trim((string) data_get($slip, 'address', '')) ?: implode(', ', $addressLines);

        $city = trim((string) ($addr->city ?? ''));
        $state = trim((string) ($addr->state ?? ''));
        $delhiveryDest = trim((string) (data_get($slip, 'destination') ?: $order->delhivery_destination ?: ''));
        if ($delhiveryDest !== '') {
            $destinationLine = $state !== '' && stripos($delhiveryDest, $state) === false
                ? $delhiveryDest.' ('.$state.')'
                : $delhiveryDest;
        } else {
            $destinationLine = trim(implode(' ', array_filter([
                $city,
                $state !== '' ? '('.$state.')' : '',
            ])));
        }

        $sortCode = trim((string) (
            data_get($slip, 'sort_code')
            ?: data_get($shipment?->raw_response, 'packages.0.sort_code')
            ?: data_get($shipment?->raw_response, 'Packages.0.sort_code')
            ?: ''
        ));

        $isCod = strtolower((string) $order->payment_method) === 'cod';
        $paymentMode = $this->normalizePaymentMode((string) data_get($slip, 'pt', ''), $isCod);
        $shippingMode = $this->normalizeShippingMode((string) data_get($slip, 'mot', ''));

        $brandName = trim((string) Setting::getValue('company_name', 'Devbhoomi Naturals')) ?: 'Devbhoomi Naturals';
        $sellerName = $brandName ?: trim((string) data_get($slip, 'snm', ''));
        $sellerAddress = trim((string) Setting::getValue('company_address', ''))
            ?: trim((string) data_get($slip, 'sadd', ''));
        $pickupPin = preg_replace('/\D+/', '', (string) config('couriers.pickup.pincode', '')) ?? '';
        if ($sellerAddress !== '' && strlen($pickupPin) === 6 && ! preg_match('/\b\d{6}\b/', $sellerAddress)) {
            $sellerAddress .= ' '.$pickupPin;
        }
        $sellerGst = $this->resolveSellerGst($slip);

        $returnAddress = $sellerAddress;

        $orderDate = ($order->created_at ?? now())->tz('Asia/Kolkata')->format('Y-m-d H:i:s');

        $itemNames = [];
        $itemsTotalSum = 0.0;
        foreach ($order->items as $item) {
            $qty = max(1, (int) $item->qty);
            $lineTotal = (float) $item->line_total;
            if ($lineTotal <= 0) {
                $lineTotal = (float) $item->unit_price * $qty;
            }
            $itemsTotalSum += $lineTotal;

            // Product, pack size and quantity, e.g. "Pahadi Gahat Dal 1kg x 3"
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
        $amountDisplay = $this->formatAmount($grandTotal > 0 ? $grandTotal : $itemsTotalSum);

        $combinedProductName = $itemNames !== []
            ? implode(', ', $itemNames)
            : 'Order #'.$order->order_number;

        $items = [
            [
                'name' => $combinedProductName,
                'price' => $amountDisplay,
                'total' => $amountDisplay,
            ],
        ];

        return [
            'brand_name' => $brandName,
            'awb' => $awb,
            'pincode' => $pincode,
            'sort_code' => $sortCode,
            'ship_to_name' => $customerName,
            'ship_to_secondary' => $customerName,
            'ship_to_address' => $streetAddress,
            'ship_to_destination' => $destinationLine,
            'payment_mode' => $paymentMode,
            'shipping_mode' => $shippingMode,
            'amount_display' => $amountDisplay,
            'seller_name' => $sellerName,
            'seller_address' => $sellerAddress,
            'seller_gst' => $sellerGst,
            'order_date' => $orderDate,
            'items' => $items,
            'total_price_display' => $amountDisplay,
            'total_grand_display' => $amountDisplay,
            'order_number' => (string) $order->order_number,
            'return_address' => $returnAddress,
        ];
    }

    /**
     * Read cached Delhivery packing slip metadata from shipment raw_response, or
     * fetch once from Delhivery's packing_slip API if configured.
     *
     * @return array<string, mixed>
     */
    private function resolvePackingSlipMetadata(?Shipment $shipment, string $awb): array
    {
        $cached = data_get($shipment?->raw_response, 'packing_slip');
        if (is_array($cached) && ! empty($cached)) {
            return $cached;
        }

        if ($awb === '') {
            return [];
        }

        $config = config('couriers.partners.delhivery', []);
        if (empty($config['api_token']) || empty($config['api_url'])) {
            return [];
        }

        try {
            $client = new DelhiveryClient($config);
            $response = $client->packingSlipData($awb);
            $pkg = data_get($response, 'packages.0');
            if (is_array($pkg) && ! empty($pkg)) {
                // Trim bulky base64 barcode images before caching into shipment JSON
                $lean = array_diff_key($pkg, array_flip(['barcode', 'oid_barcode', 'cl_logo', 'delhivery_logo']));
                if ($shipment && $shipment->exists) {
                    $raw = is_array($shipment->raw_response) ? $shipment->raw_response : [];
                    $raw['packing_slip'] = $lean;
                    $shipment->update(['raw_response' => $raw]);
                }

                return $lean;
            }
        } catch (\Throwable $e) {
            // Non-fatal: fall back cleanly to local order & company data
        }

        return [];
    }

    private function normalizeShippingMode(string $raw): string
    {
        $key = strtoupper(trim($raw));

        return match ($key) {
            'S', 'SURFACE' => 'Surface',
            'E', 'EXPRESS' => 'Express',
            'A', 'AIR' => 'Air',
            default => strlen($key) > 1 ? ucfirst(strtolower($key)) : 'Surface',
        };
    }

    private function normalizePaymentMode(string $raw, bool $isCod): string
    {
        $key = strtolower(trim($raw));
        if ($key === 'cod' || str_contains($key, 'cash')) {
            return 'COD';
        }
        if ($key === 'pre-paid' || $key === 'prepaid') {
            return 'Pre-paid';
        }

        return $isCod ? 'COD' : 'Pre-paid';
    }

    /**
     * Resolve seller GSTIN cleanly (never reading Delhivery's `st` consignee state field).
     *
     * @param  array<string, mixed>  $slip
     */
    private function resolveSellerGst(array $slip): string
    {
        $configured = trim((string) Setting::getValue('company_gst', ''));
        if ($configured !== '') {
            return $configured;
        }

        $gstRegex = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

        foreach (['seller_gst_tin', 'gstin', 'gst'] as $field) {
            $candidate = strtoupper(preg_replace('/\s+/', '', (string) data_get($slip, $field, '')) ?? '');
            if ($candidate !== '' && preg_match($gstRegex, $candidate)) {
                return $candidate;
            }
        }

        return '';
    }

    private function formatAmount(float $amount): string
    {
        return number_format((int) round($amount), 0, '.', '');
    }
}
