<?php

namespace App\Services\Courier\DTOs;

class ShipmentRequest
{
    public int $orderId;
    public string $orderNumber;
    public string $paymentMode;
    public float $orderValue;
    public float $codAmount;
    public string $reference;
    public AddressData $consignee;
    public AddressData $shipper;
    public PackageData $package;
    public string $productDescription;
    public ?string $orderDate;
    public ?string $sellerGst;
    public ?string $hsnCode;
    public ?string $invoiceNumber;

    /**
     * Order lines for couriers that want per-SKU details (e.g. Shadowfax).
     *
     * @var list<array{name: string, sku: string, qty: int, unit_price: float, line_total: float, hsn: string}>
     */
    public array $items;

    public function __construct(
        int $orderId,
        string $orderNumber,
        string $paymentMode,
        float $orderValue,
        float $codAmount,
        string $reference,
        AddressData $consignee,
        AddressData $shipper,
        PackageData $package,
        string $productDescription,
        ?string $orderDate = null,
        ?string $sellerGst = null,
        ?string $hsnCode = null,
        ?string $invoiceNumber = null,
        array $items = []
    ) {
        $this->orderId = $orderId;
        $this->orderNumber = $orderNumber;
        $this->paymentMode = $paymentMode;
        $this->orderValue = $orderValue;
        $this->codAmount = $codAmount;
        $this->reference = $reference;
        $this->consignee = $consignee;
        $this->shipper = $shipper;
        $this->package = $package;
        $this->productDescription = $productDescription;
        $this->orderDate = $orderDate;
        $this->sellerGst = $sellerGst;
        $this->hsnCode = $hsnCode;
        $this->invoiceNumber = $invoiceNumber;
        $this->items = $items;
    }

    public function isCod(): bool
    {
        return $this->paymentMode === 'COD';
    }
}
