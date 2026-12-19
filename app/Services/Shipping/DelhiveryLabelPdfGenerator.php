<?php

namespace App\Services\Shipping;

use App\Support\Code128Barcode;

/**
 * Pure-PHP native 4x6 inch (288x432 pt) PDF generator for Delhivery (and, via the
 * "courier" option, Shadowfax) thermal shipping labels (compatible with H3C Lite and standard 4x6 thermal printers).
 *
 * Uses PDF 1.4 Base-14 Type1 fonts and vector Code 128 barcodes so labels
 * print crisply at 203/300 DPI with zero external PDF dependencies.
 */
class DelhiveryLabelPdfGenerator
{
    /** 4 inches in PDF points (72 pt/in). */
    public const PAGE_WIDTH = 288.0;

    /** 6 inches in PDF points (72 pt/in). */
    public const PAGE_HEIGHT = 432.0;

    /** Outer margin around label frame in points. */
    private const MARGIN = 6.0;

    /** @var list<string> */
    private array $ops = [];

    /**
     * Generate a 4x6 inch PDF binary string for a Delhivery shipping label.
     *
     * @param  array<string, mixed>  $data
     */
    public function generate(array $data): string
    {
        $this->ops = [];

        $left = self::MARGIN;
        $top = self::MARGIN;
        $width = self::PAGE_WIDTH - (self::MARGIN * 2); // 276pt
        $height = self::PAGE_HEIGHT - (self::MARGIN * 2); // 420pt
        $right = $left + $width;
        $bottom = $top + $height;

        $splitX = $left + round($width * 0.645, 2); // ~178pt left col, ~98pt right col
        $priceColW = round(($right - $splitX) / 2, 2); // ~49pt each for Price & Total
        $totalColX = $splitX + $priceColW;

        $brandName = $this->clean((string) ($data['brand_name'] ?? 'Devbhoomi Naturals'));
        $awb = $this->clean((string) ($data['awb'] ?? ''));
        $pincode = $this->clean((string) ($data['pincode'] ?? ''));
        $sortCode = $this->clean((string) ($data['sort_code'] ?? ''));

        $shipToName = $this->clean((string) ($data['ship_to_name'] ?? ''));
        $shipToSecondary = $this->clean((string) ($data['ship_to_secondary'] ?? ''));
        $shipToAddress = $this->clean((string) ($data['ship_to_address'] ?? ''));
        $shipToDestination = $this->clean((string) ($data['ship_to_destination'] ?? ''));

        $paymentMode = $this->clean((string) ($data['payment_mode'] ?? 'Pre-paid'));
        $shippingMode = $this->clean((string) ($data['shipping_mode'] ?? 'Surface'));
        $amountDisplay = $this->clean((string) ($data['amount_display'] ?? '0'));

        $sellerName = $this->clean((string) ($data['seller_name'] ?? $brandName));
        $sellerAddress = $this->clean((string) ($data['seller_address'] ?? ''));
        $sellerGst = $this->clean((string) ($data['seller_gst'] ?? ''));
        $orderDate = $this->clean((string) ($data['order_date'] ?? ''));

        /** @var list<array{name: string, price: string, total: string}> $items */
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        $totalPriceDisplay = $this->clean((string) ($data['total_price_display'] ?? $amountDisplay));
        $totalGrandDisplay = $this->clean((string) ($data['total_grand_display'] ?? $amountDisplay));

        $orderNumber = $this->clean((string) ($data['order_number'] ?? ''));
        $returnAddress = $this->clean((string) ($data['return_address'] ?? ''));

        // White page background
        $this->ops[] = '1 1 1 rg';
        $this->ops[] = sprintf('0 0 %.2f %.2f re f', self::PAGE_WIDTH, self::PAGE_HEIGHT);
        $this->ops[] = '0 0 0 rg';
        $this->ops[] = '0 0 0 RG';

        // ------------------------------------------------------------------
        // Pre-calculate vertical heights so everything fits inside 420pt
        // ------------------------------------------------------------------
        $padX = 6.0;
        $leftColInnerW = ($splitX - $left) - ($padX * 2);
        $rightColInnerW = ($right - $splitX) - ($padX * 2);

        $headerH = 52.0;
        $awbH = 64.0;

        // Ship To lines
        $shipFont = 8.6;
        $shipLineH = 10.5;
        $shipLines = [];
        $shipLines[] = ['font' => 'F1', 'size' => $shipFont, 'text' => 'Ship To:'];
        if ($shipToName !== '') {
            foreach ($this->wrapText(strtoupper($shipToName), 'F2', 9.6, $leftColInnerW) as $ln) {
                $shipLines[] = ['font' => 'F2', 'size' => 9.6, 'text' => $ln];
            }
        }
        if ($shipToSecondary !== '' && strcasecmp($shipToSecondary, $shipToName) !== 0) {
            foreach ($this->wrapText($shipToSecondary, 'F1', $shipFont, $leftColInnerW) as $ln) {
                $shipLines[] = ['font' => 'F1', 'size' => $shipFont, 'text' => $ln];
            }
        }
        if ($shipToAddress !== '') {
            foreach ($this->wrapText($shipToAddress, 'F1', $shipFont, $leftColInnerW) as $ln) {
                $shipLines[] = ['font' => 'F1', 'size' => $shipFont, 'text' => $ln];
            }
        }
        if ($shipToDestination !== '') {
            foreach ($this->wrapText($shipToDestination, 'F1', $shipFont, $leftColInnerW) as $ln) {
                $shipLines[] = ['font' => 'F1', 'size' => $shipFont, 'text' => $ln];
            }
        }
        if ($pincode !== '') {
            $shipLines[] = ['font' => 'F2', 'size' => 8.8, 'text' => 'PIN:'.$pincode];
        }
        $shipToH = max(70.0, 10.0 + (count($shipLines) * $shipLineH));

        // Seller lines
        $sellerFont = 8.4;
        $sellerLineH = 10.1;
        $sellerLines = [];
        foreach ($this->wrapMixed('Seller: ', $sellerName, $sellerFont, $leftColInnerW) as $seg) {
            $sellerLines[] = $seg;
        }
        if ($sellerAddress !== '') {
            foreach ($this->wrapMixed('Address: ', $sellerAddress, $sellerFont, $leftColInnerW) as $seg) {
                $sellerLines[] = $seg;
            }
        }
        if ($sellerGst !== '') {
            foreach ($this->wrapMixed('GST: ', $sellerGst, $sellerFont, $leftColInnerW) as $seg) {
                $sellerLines[] = $seg;
            }
        }
        $sellerH = max(46.0, 10.0 + (count($sellerLines) * $sellerLineH));

        // Return address lines (at bottom)
        $retFont = 8.4;
        $retLineH = 10.2;
        $retText = 'Return Address: '.($returnAddress !== '' ? $returnAddress : $sellerAddress);
        $retLines = $this->wrapText($retText, 'F1', $retFont, $width - ($padX * 2));
        $returnH = max(32.0, 10.0 + (count($retLines) * $retLineH));

        // Order barcode block height
        $orderBarH = 60.0;

        // Product table heights (single combined product row + compact Total row)
        $prodHeaderH = 17.0;
        $prodTotalH = 19.0;
        $fixedTotal = $headerH + $awbH + $shipToH + $sellerH + $prodHeaderH + $prodTotalH + $orderBarH + $returnH;
        $availableItemsH = max(38.0, $height - $fixedTotal);

        if ($availableItemsH < 42.0) {
            $deficit = 42.0 - $availableItemsH;
            $orderBarH = max(50.0, $orderBarH - min($deficit, 10.0));
            $fixedTotal = $headerH + $awbH + $shipToH + $sellerH + $prodHeaderH + $prodTotalH + $orderBarH + $returnH;
            $availableItemsH = max(38.0, $height - $fixedTotal);
        }

        // Combine all product names into a single comma-separated block matching Delhivery layout
        $combinedNames = [];
        foreach ($items as $it) {
            $nm = $this->clean((string) ($it['name'] ?? ''));
            if ($nm !== '') {
                $combinedNames[] = $nm;
            }
        }
        $productSummaryText = $combinedNames !== [] ? implode(', ', $combinedNames) : 'Order #'.$orderNumber;

        $prodFont = 8.6;
        $prodLineH = 10.6;
        $productLines = $this->wrapText($productSummaryText, 'F1', $prodFont, $leftColInnerW);
        $maxProdLines = max(1, (int) floor(($availableItemsH - 6.0) / $prodLineH));
        if (count($productLines) > $maxProdLines) {
            $prodFont = 7.6;
            $prodLineH = 9.2;
            $productLines = $this->wrapText($productSummaryText, 'F1', $prodFont, $leftColInnerW);
            $maxProdLines = max(1, (int) floor(($availableItemsH - 6.0) / $prodLineH));
            if (count($productLines) > $maxProdLines) {
                $productLines = array_slice($productLines, 0, $maxProdLines);
                $lastIdx = count($productLines) - 1;
                $productLines[$lastIdx] = rtrim(substr($productLines[$lastIdx], 0, max(1, strlen($productLines[$lastIdx]) - 3))).'...';
            }
        }

        $itemsH = $availableItemsH;

        // ------------------------------------------------------------------
        // Draw Sections Top-to-Bottom
        // ------------------------------------------------------------------
        $y = $top;

        // 1. HEADER ROW (Devbhoomi Naturals text | DELHIVERY vector wordmark)
        $midX = $left + ($width / 2);
        $this->drawLine($midX, $y, $midX, $y + $headerH, 1.0);
        $this->drawBrandHeader($left, $y, $width / 2, $headerH, $brandName);
        $courier = strtolower(trim((string) ($data['courier'] ?? 'delhivery')));
        if ($courier === 'delhivery') {
            $this->drawDelhiveryLogo($midX, $y, $width / 2, $headerH);
        } else {
            // Other couriers (e.g. Shadowfax) get their name as a bold text wordmark.
            $this->drawCourierWordmark($midX, $y, $width / 2, $headerH, (string) ($data['courier_name'] ?? $courier));
        }

        $y += $headerH;
        $this->drawLine($left, $y, $right, $y, 1.0);

        // 2. AWB BARCODE ROW
        if ($awb !== '') {
            $barW = $width * 0.78;
            $barX = $left + (($width - $barW) / 2);
            $awbBarRectH = max(24.0, $awbH - 33.0);
            $this->drawBarcode($awb, $barX, $y + 4.5, $barW, $awbBarRectH);
            $this->drawCenteredText($awb, 'F1', 9.2, $left, $width, $y + $awbBarRectH + 13.5);
        }
        if ($pincode !== '') {
            $this->drawText($pincode, 'F1', 10.0, $left + $padX, $y + $awbH - 4.5);
        }
        if ($sortCode !== '') {
            $this->drawRightText($sortCode, 'F2', 11.0, $right - $padX, $y + $awbH - 4.5);
        }

        $y += $awbH;
        $this->drawLine($left, $y, $right, $y, 1.0);

        // 3. SHIP TO + PAYMENT/AMOUNT ROW
        $this->drawLine($splitX, $y, $splitX, $y + $shipToH, 1.0);

        $curY = $y + 12.0;
        foreach ($shipLines as $line) {
            $this->drawText($line['text'], $line['font'], $line['size'], $left + $padX, $curY);
            $curY += $shipLineH;
        }

        // Right cell: Pre-paid / Surface / "INR 723" (centered vertically)
        $rightW = $right - $splitX;
        $payAmountText = 'INR '.$amountDisplay;
        $payAmountFont = $this->fitFontSize($payAmountText, 'F2', 10.2, $rightW - 8.0, 7.5);
        $payBlockH = 42.0;
        $payStartY = $y + (($shipToH - $payBlockH) / 2) + 9.0;
        $this->drawCenteredText($paymentMode, 'F2', 10.2, $splitX, $rightW, $payStartY);
        $this->drawCenteredText($shippingMode, 'F2', 10.2, $splitX, $rightW, $payStartY + 13.0);
        $this->drawCenteredText($payAmountText, 'F2', $payAmountFont, $splitX, $rightW, $payStartY + 34.0);

        $y += $shipToH;
        $this->drawLine($left, $y, $right, $y, 1.0);

        // 4. SELLER + DATE ROW
        $this->drawLine($splitX, $y, $splitX, $y + $sellerH, 1.0);

        $curY = $y + 12.0;
        foreach ($sellerLines as $seg) {
            $this->drawMixedLine($seg['bold'], $seg['regular'], $sellerFont, $left + $padX, $curY);
            $curY += $sellerLineH;
        }

        // Right cell: Date
        $dateParts = $this->wrapMixed('Date: ', $orderDate, 8.5, $rightColInnerW);
        $dateBlockH = count($dateParts) * 10.5;
        $dateY = $y + (($sellerH - $dateBlockH) / 2) + 8.0;
        foreach ($dateParts as $seg) {
            $this->drawMixedLine($seg['bold'], $seg['regular'], 8.5, $splitX + $padX, $dateY);
            $dateY += 10.5;
        }

        $y += $sellerH;
        $this->drawLine($left, $y, $right, $y, 1.0);

        // 5. PRODUCT TABLE (Header + Items + Total)
        $tableEndY = $y + $prodHeaderH + $itemsH + $prodTotalH;
        $this->drawLine($splitX, $y, $splitX, $tableEndY, 1.0);
        $this->drawLine($totalColX, $y, $totalColX, $tableEndY, 1.0);

        // Table Header
        $this->drawText('Product(Qty)', 'F1', 8.8, $left + $padX, $y + 12.0);
        $this->drawCenteredText('Price', 'F1', 8.8, $splitX, $priceColW, $y + 12.0);
        $this->drawCenteredText('Total', 'F1', 8.8, $totalColX, $right - $totalColX, $y + 12.0);

        $y += $prodHeaderH;
        $this->drawLine($left, $y, $right, $y, 1.0);

        // Table Items (single combined row matching Delhivery screenshot)
        $textH = count($productLines) * $prodLineH;
        $textY = $y + (($itemsH - $textH) / 2) + ($prodFont * 0.85);
        foreach ($productLines as $ln) {
            $this->drawText($ln, 'F1', $prodFont, $left + $padX, $textY);
            $textY += $prodLineH;
        }

        $priceText = 'INR '.$totalPriceDisplay;
        $grandText = 'INR '.$totalGrandDisplay;
        $totalColW = $right - $totalColX;
        $priceCellFont = $this->fitFontSize($priceText, 'F1', 8.6, $priceColW - 4.0, 6.8);
        $totalCellFont = $this->fitFontSize($grandText, 'F1', 8.6, $totalColW - 4.0, 6.8);

        $itemMidY = $y + ($itemsH / 2);
        $this->drawCenteredText($priceText, 'F1', $priceCellFont, $splitX, $priceColW, $itemMidY + ($priceCellFont * 0.35));
        $this->drawCenteredText($grandText, 'F1', $totalCellFont, $totalColX, $totalColW, $itemMidY + ($totalCellFont * 0.35));

        $y += $itemsH;
        $this->drawLine($left, $y, $right, $y, 1.0);

        // Table Total Row (single line: Total | INR 723 | INR 723)
        $totMidY = $y + ($prodTotalH / 2);
        $this->drawText('Total', 'F1', 8.8, $left + $padX, $totMidY + 3.0);
        $this->drawCenteredText($priceText, 'F1', $priceCellFont, $splitX, $priceColW, $totMidY + ($priceCellFont * 0.35));
        $this->drawCenteredText($grandText, 'F1', $totalCellFont, $totalColX, $totalColW, $totMidY + ($totalCellFont * 0.35));

        $y += $prodTotalH;
        $this->drawLine($left, $y, $right, $y, 1.0);

        // 6. ORDER NUMBER BARCODE ROW
        if ($orderNumber !== '') {
            $ordBarW = $width * 0.78;
            $ordBarX = $left + (($width - $ordBarW) / 2);
            $ordBarRectH = max(24.0, $orderBarH - 25.0);
            $this->drawBarcode($orderNumber, $ordBarX, $y + 5.0, $ordBarW, $ordBarRectH);
            $this->drawCenteredText($orderNumber, 'F3', 15.5, $left, $width, $y + $ordBarRectH + 19.0);
        }

        $y += $orderBarH;
        $this->drawLine($left, $y, $right, $y, 1.0);

        // 7. RETURN ADDRESS ROW (bottom)
        $retCurY = $y + 11.5;
        foreach ($retLines as $ln) {
            if ($retCurY > $bottom - 3.0) {
                break;
            }
            $this->drawText($ln, 'F1', $retFont, $left + $padX, $retCurY);
            $retCurY += $retLineH;
        }

        // Outer border rectangle drawn last so corners are crisp
        $this->ops[] = '0 0 0 RG 1.15 w';
        $this->ops[] = sprintf('%.2f %.2f %.2f %.2f re S', $left, $this->pdfY($bottom), $width, $height);

        return $this->compilePdf(implode("\n", $this->ops));
    }

    /**
     * Draw "Devbhoomi Naturals" brand text centered inside the top-left header box.
     */
    private function drawBrandHeader(float $x, float $y, float $w, float $h, string $brandName): void
    {
        $maxW = $w - 14.0;
        $fontSize = 15.5;
        $lines = $this->wrapText($brandName, 'F2', $fontSize, $maxW);
        if (count($lines) > 2) {
            $fontSize = 12.5;
            $lines = $this->wrapText($brandName, 'F2', $fontSize, $maxW);
        } elseif (count($lines) === 1 && str_contains($brandName, ' ')) {
            // Split "Devbhoomi Naturals" across 2 balanced bold lines for a crisp header emblem
            $parts = preg_split('/\s+/', $brandName, 2) ?: [$brandName];
            if (count($parts) === 2) {
                $lines = $parts;
            }
        }

        $lineH = $fontSize * 1.18;
        $blockH = count($lines) * $lineH;
        $curY = $y + (($h - $blockH) / 2) + ($fontSize * 0.85);

        $this->ops[] = '0.10 0.24 0.16 rg';
        foreach ($lines as $ln) {
            $this->drawCenteredText($ln, 'F2', $fontSize, $x, $w, $curY);
            $curY += $lineH;
        }
        $this->ops[] = '0 0 0 rg';
    }

    /**
     * Draw a courier name (e.g. "SHADOWFAX") as bold centered text in the top-right cell.
     */
    private function drawCourierWordmark(float $boxX, float $boxY, float $boxW, float $boxH, string $name): void
    {
        $text = strtoupper($this->clean($name));
        if ($text === '') {
            return;
        }
        $size = $this->fitFontSize($text, 'F2', 17.0, $boxW - 14.0, 9.0);
        $this->drawCenteredText($text, 'F2', $size, $boxX, $boxW, $boxY + ($boxH / 2) + ($size * 0.35));
    }

    /**
     * Draw a crisp vector DELHIVERY geometric wordmark in the top-right cell.
     */
    private function drawDelhiveryLogo(float $boxX, float $boxY, float $boxW, float $boxH): void
    {
        // Stylized 9-letter DELHIVERY wordmark on a 92x16 unit grid
        $targetW = $boxW - 14.0; // ~124pt
        $u = $targetW / 93.0;    // ~1.33pt per grid unit
        $logoH = 16.0 * $u;
        $ox = $boxX + (($boxW - $targetW) / 2);
        $oy = $boxY + (($boxH - $logoH) / 2);

        $navy = '0.18 0.20 0.28 rg';
        $red = '0.89 0.14 0.14 rg';

        $rect = function (float $gx, float $gy, float $gw, float $gh, string $color) use ($ox, $oy, $u): void {
            $rx = $ox + ($gx * $u);
            $ryTop = $oy + ($gy * $u);
            $rw = $gw * $u;
            $rh = $gh * $u;
            $this->ops[] = $color;
            $this->ops[] = sprintf('%.2f %.2f %.2f %.2f re f', $rx, $this->pdfY($ryTop + $rh), $rw, $rh);
        };

        $t = 2.7; // stroke thickness in grid units
        $h = 16.0;

        // D (x: 0..9.2) with iconic red bottom-left square
        $rect(0.0, 0.0, $t, 12.2, $navy);
        $rect(0.0, 12.7, $t, 3.3, $red);
        $rect(0.0, 0.0, 7.2, $t, $navy);
        $rect(3.3, $h - $t, 3.9, $t, $navy);
        $rect(6.5, 2.0, $t, $h - 4.0, $navy);

        // E (x: 11.2..19.4)
        $rect(11.2, 0.0, $t, $h, $navy);
        $rect(11.2, 0.0, 8.2, $t, $navy);
        $rect(11.2, 6.6, 7.0, $t, $navy);
        $rect(11.2, $h - $t, 8.2, $t, $navy);

        // L (x: 21.4..29.0)
        $rect(21.4, 0.0, $t, $h, $navy);
        $rect(21.4, $h - $t, 7.6, $t, $navy);

        // H (x: 31.0..40.2)
        $rect(31.0, 0.0, $t, $h, $navy);
        $rect(37.5, 0.0, $t, $h, $navy);
        $rect(31.0, 6.6, 9.2, $t, $navy);

        // I (x: 42.4..45.2)
        $rect(42.4, 0.0, $t, $h, $navy);

        // V (x: 47.4..57.4) drawn as crisp polygon
        $this->ops[] = $navy;
        $vPts = [
            [47.4, 0.0], [50.2, 0.0], [52.4, 11.6], [54.6, 0.0], [57.4, 0.0],
            [53.8, $h], [51.0, $h],
        ];
        $path = [];
        foreach ($vPts as $i => [$px, $py]) {
            $path[] = sprintf('%.2f %.2f %s', $ox + ($px * $u), $this->pdfY($oy + ($py * $u)), $i === 0 ? 'm' : 'l');
        }
        $this->ops[] = implode(' ', $path).' f';

        // E (x: 59.4..67.6)
        $rect(59.4, 0.0, $t, $h, $navy);
        $rect(59.4, 0.0, 8.2, $t, $navy);
        $rect(59.4, 6.6, 7.0, $t, $navy);
        $rect(59.4, $h - $t, 8.2, $t, $navy);

        // R (x: 69.6..78.6) stylized geometric R matching Delhivery
        $rect(69.6, 0.0, $t, $h, $navy);
        $rect(69.6, 0.0, 8.4, $t, $navy);
        $rect(75.3, 0.0, $t, 8.0, $navy);
        $rect(69.6, 6.4, 8.4, $t, $navy);
        $this->ops[] = $navy;
        $rLeg = [[73.4, 8.8], [76.2, 8.8], [78.8, $h], [75.9, $h]];
        $rPath = [];
        foreach ($rLeg as $i => [$px, $py]) {
            $rPath[] = sprintf('%.2f %.2f %s', $ox + ($px * $u), $this->pdfY($oy + ($py * $u)), $i === 0 ? 'm' : 'l');
        }
        $this->ops[] = implode(' ', $rPath).' f';

        // Y (x: 80.6..90.6) with Delhivery red accent on top-right notch
        $rect(80.6, 0.0, $t, 8.6, $navy);
        $rect(87.9, 0.0, $t, 8.6, $navy);
        $rect(80.6, 6.4, 10.0, $t, $navy);
        $rect(84.2, 6.4, $t, $h - 6.4, $navy);
        $rect(84.2, 0.0, 2.7, 2.7, $red);

        $this->ops[] = '0 0 0 rg';
    }

    /**
     * Draw a genuine scannable Code 128 barcode inside the given top-down box.
     */
    private function drawBarcode(string $value, float $x, float $yTop, float $maxWidth, float $barHeight): void
    {
        $encoded = Code128Barcode::encode($value);
        $totalModules = max(1, $encoded['total_modules']);
        $moduleW = $maxWidth / $totalModules;

        $this->ops[] = '0 0 0 rg';
        $yBottomPdf = $this->pdfY($yTop + $barHeight);
        foreach ($encoded['bars'] as $bar) {
            $bx = $x + ($bar['offset'] * $moduleW);
            $bw = $bar['width'] * $moduleW;
            $this->ops[] = sprintf('%.3f %.2f %.3f %.2f re f', $bx, $yBottomPdf, $bw, $barHeight);
        }
    }

    private function drawLine(float $x1, float $y1Top, float $x2, float $y2Top, float $lineWidth = 1.0): void
    {
        $this->ops[] = sprintf(
            '0 0 0 RG %.2f w %.2f %.2f m %.2f %.2f l S',
            $lineWidth,
            $x1,
            $this->pdfY($y1Top),
            $x2,
            $this->pdfY($y2Top)
        );
    }

    private function drawText(string $text, string $font, float $size, float $x, float $baselineTopY): void
    {
        if ($text === '') {
            return;
        }
        $this->ops[] = sprintf(
            'BT /%s %.2f Tf %.2f %.2f Td (%s) Tj ET',
            $font,
            $size,
            $x,
            $this->pdfY($baselineTopY),
            $this->escapePdfText($text)
        );
    }

    private function drawCenteredText(string $text, string $font, float $size, float $boxX, float $boxW, float $baselineTopY): void
    {
        if ($text === '') {
            return;
        }
        $tw = $this->measureText($text, $font, $size);
        $x = $boxX + max(2.0, ($boxW - $tw) / 2);
        $this->drawText($text, $font, $size, $x, $baselineTopY);
    }

    private function drawRightText(string $text, string $font, float $size, float $rightX, float $baselineTopY): void
    {
        if ($text === '') {
            return;
        }
        $tw = $this->measureText($text, $font, $size);
        $this->drawText($text, $font, $size, $rightX - $tw, $baselineTopY);
    }

    private function drawMixedLine(string $boldPrefix, string $regularText, float $size, float $x, float $baselineTopY): void
    {
        if ($boldPrefix !== '') {
            $this->drawText($boldPrefix, 'F2', $size, $x, $baselineTopY);
            $x += $this->measureText($boldPrefix, 'F2', $size);
        }
        if ($regularText !== '') {
            $this->drawText($regularText, 'F1', $size, $x, $baselineTopY);
        }
    }

    /**
     * Wrap a "BoldLabel: value" string cleanly across lines.
     *
     * @return list<array{bold: string, regular: string}>
     */
    private function wrapMixed(string $boldPrefix, string $value, float $size, float $maxWidth): array
    {
        $prefixW = $this->measureText($boldPrefix, 'F2', $size);
        $words = preg_split('/\s+/', trim($value)) ?: [];
        if ($words === [''] || $words === []) {
            return [['bold' => trim($boldPrefix), 'regular' => '']];
        }

        $out = [];
        $current = '';
        $firstLine = true;

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            $limit = $firstLine ? max(20.0, $maxWidth - $prefixW) : $maxWidth;

            if ($this->measureText($candidate, 'F1', $size) <= $limit) {
                $current = $candidate;
            } else {
                if ($current !== '') {
                    $out[] = ['bold' => $firstLine ? $boldPrefix : '', 'regular' => $current];
                    $firstLine = false;
                    $current = $word;
                } else {
                    // Single long token exceeds remaining width on first line
                    if ($firstLine) {
                        $out[] = ['bold' => $boldPrefix, 'regular' => ''];
                        $firstLine = false;
                    }
                    foreach ($this->breakLongWord($word, 'F1', $size, $maxWidth) as $chunk) {
                        $out[] = ['bold' => '', 'regular' => $chunk];
                    }
                    $current = '';
                }
            }
        }

        if ($current !== '' || $firstLine) {
            $out[] = ['bold' => $firstLine ? $boldPrefix : '', 'regular' => $current];
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function wrapText(string $text, string $font, float $size, float $maxWidth): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        $words = preg_split('/\s+/', $text) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            if ($this->measureText($candidate, $font, $size) <= $maxWidth) {
                $current = $candidate;
            } else {
                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }
                if ($this->measureText($word, $font, $size) <= $maxWidth) {
                    $current = $word;
                } else {
                    $chunks = $this->breakLongWord($word, $font, $size, $maxWidth);
                    $last = array_pop($chunks);
                    foreach ($chunks as $chunk) {
                        $lines[] = $chunk;
                    }
                    $current = (string) $last;
                }
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function breakLongWord(string $word, string $font, float $size, float $maxWidth): array
    {
        $chunks = [];
        $cur = '';
        $len = strlen($word);
        for ($i = 0; $i < $len; $i++) {
            $ch = $word[$i];
            if ($cur !== '' && $this->measureText($cur.$ch, $font, $size) > $maxWidth) {
                $chunks[] = $cur;
                $cur = $ch;
            } else {
                $cur .= $ch;
            }
        }
        if ($cur !== '') {
            $chunks[] = $cur;
        }

        return $chunks;
    }

    private function fitFontSize(string $text, string $font, float $preferredSize, float $maxWidth, float $minSize = 6.5): float
    {
        $size = $preferredSize;
        while ($size > $minSize && $this->measureText($text, $font, $size) > $maxWidth) {
            $size -= 0.4;
        }

        return max($minSize, $size);
    }

    /**
     * Approximate glyph width in PDF points for Base-14 Type1 fonts.
     */
    private function measureText(string $text, string $font, float $size): float
    {
        $isBold = in_array($font, ['F2', 'F3'], true);
        $isSans = in_array($font, ['F3', 'F4'], true);
        $scale = $size / 1000.0;
        $total = 0.0;
        $len = strlen($text);

        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            if ($ch === ' ') {
                $w = $isSans ? 278 : 250;
            } elseif (strpos('ilI.,;:\'!|', $ch) !== false) {
                $w = $isSans ? 278 : 278;
            } elseif (strpos('fjrt()-[]/\\', $ch) !== false) {
                $w = $isSans ? 333 : 333;
            } elseif (strpos('mwMW@', $ch) !== false) {
                $w = $isSans ? 833 : 820;
            } elseif ($ch >= 'A' && $ch <= 'Z') {
                $w = $isSans ? 690 : ($isBold ? 710 : 667);
            } elseif ($ch >= '0' && $ch <= '9') {
                $w = $isSans ? 556 : 500;
            } else {
                $w = $isSans ? 530 : ($isBold ? 500 : 465);
            }
            $total += $w;
        }

        return $total * $scale;
    }

    private function pdfY(float $topY): float
    {
        return self::PAGE_HEIGHT - $topY;
    }

    private function clean(string $text): string
    {
        $text = str_replace(['₹', '–', '—', '’', '‘', '“', '”', "\r", "\n", "\t"], ['INR ', '-', '-', "'", "'", '"', '"', ' ', ' ', ' '], $text);
        $text = preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
        $text = preg_replace('/\s+/', ' ', $text) ?? '';

        return trim($text);
    }

    private function escapePdfText(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    /**
     * Assemble a valid PDF 1.4 binary document with exact 4x6 MediaBox.
     */
    private function compilePdf(string $stream): string
    {
        $objects = [];

        // 1: Catalog
        // Ask the print dialog to print at actual size (no "fit to page" shrinking)
        // and to pick paper matching the 4x6 page, so it lands on a 4x6 label.
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R /ViewerPreferences << /PrintScaling /None /PickTrayByPDFSize true /Duplex /Simplex >> >>';
        // 2: Pages
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        // 3: Page (4x6 inch = 288x432 pt)
        $objects[3] = sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /CropBox [0 0 %.2f %.2f] /Resources << /Font << /F1 4 0 R /F2 5 0 R /F3 6 0 R /F4 7 0 R >> >> /Contents 8 0 R >>',
            self::PAGE_WIDTH,
            self::PAGE_HEIGHT,
            self::PAGE_WIDTH,
            self::PAGE_HEIGHT
        );
        // 4..7: Base-14 Fonts
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Bold /Encoding /WinAnsiEncoding >>';
        $objects[6] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[7] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        // 8: Content stream
        $objects[8] = "<< /Length ".strlen($stream)." >>\nstream\n".$stream."\nendstream";

        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];

        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num." 0 obj\n".$body."\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
