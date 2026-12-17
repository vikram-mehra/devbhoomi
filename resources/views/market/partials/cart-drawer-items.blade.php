@forelse($layoutCartItems ?? [] as $citem)
    @php
        $v = $citem->variant;
        $p = $v->product;
        $im = $p->images->first();
        $cartThumb = \App\Models\Product::publicImageUrl($im?->path) ?? $p->namedPlaceholderUrl();
        $unit = $citem->cartUnitPrice();
        $stock = max(0, (int) ($v->stock_qty ?? 10));
        $maxAllowed = min(10, $stock);
        $isMaxed = $citem->qty >= $maxAllowed;
        $offerPct = (float) (($layoutSpendOffer['discount_percent'] ?? 0));
        $unitDisp = (int) round($unit);
        $offerUnit = $offerPct > 0 ? (int) round($unit * (1 - $offerPct / 100)) : $unitDisp;
        $lineTotal = $unitDisp * (int) $citem->qty;
        $offerLine = $offerUnit * (int) $citem->qty;
        $offerSave = max(0, $lineTotal - $offerLine);
    @endphp
    <div class="pro-cart-item js-drawer-item-card" data-item-id="{{ $citem->id }}" data-unit-price="{{ $unit }}" data-stock="{{ $stock }}" data-max="{{ $maxAllowed }}">
        <div class="pro-cart-item-img-wrap flex-shrink-0">
            <img src="{{ $cartThumb }}" alt="{{ $p->name }}" width="72" height="72" loading="lazy" decoding="async">
        </div>
        <div class="flex-grow-1 min-w-0 d-flex flex-column justify-content-between">
            <div>
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <a href="{{ route('product.show', $p) }}" class="pro-cart-item-title text-truncate d-block">{{ $p->name }}</a>
                    <button aria-label="{{ __('Remove item') }}" class="btn btn-link p-0 border-0 js-drawer-remove-btn" type="button" title="{{ __('Remove item') }}">
                        <i class="bi bi-trash3"></i>
                    </button>
                </div>
                @if($v->label() !== 'Default')
                    <div class="mt-1">
                        <span class="pro-cart-item-variant">{{ $v->label() }}</span>
                    </div>
                @endif
            </div>
            <div class="d-flex align-items-end justify-content-between gap-2 mt-2">
                <div class="pro-drawer-qty-container">
                    <button aria-label="{{ __('Decrease quantity') }}" type="button" class="btn p-0 border-0 js-drawer-qty-minus" style="visibility: {{ $citem->qty < 2 ? 'hidden' : 'visible' }};"><i class="bi bi-dash"></i></button>
                    <span class="js-drawer-qty-val">{{ $citem->qty }}</span>
                    <button aria-label="{{ __('Increase quantity') }}" type="button" class="btn p-0 border-0 js-drawer-qty-plus" 
                        @if($isMaxed) aria-disabled="true" style="opacity: 0.35; cursor: not-allowed;" @endif
                        title="{{ __('Increase quantity') }}">
                        <i class="bi bi-plus"></i>
                    </button>
                </div>
                <div class="text-end">
                    @php
                        $drawerCompareUnit = ($citem->variant && (float) $citem->variant->unitPrice() > $unit)
                            ? (float) $citem->variant->unitPrice()
                            : null;
                    @endphp
                    <div>
                        @if($drawerCompareUnit)
                            <span class="text-muted text-decoration-line-through small me-1 js-drawer-item-compare" style="font-size: 0.8rem;" data-compare-unit="{{ $drawerCompareUnit }}">₹{{ number_format($drawerCompareUnit * $citem->qty, 0) }}</span>
                        @endif
                        <span class="text-muted text-decoration-line-through small me-1 js-offer-line-compare" @if($offerPct <= 0) hidden @endif>₹{{ number_format($lineTotal, 0) }}</span>
                        <span class="pro-cart-item-total js-drawer-item-total zm-sale-price-badge">₹{{ number_format($offerLine, 0) }}</span>
                    </div>
                    <div class="pro-cart-item-each pro-offer-unit js-offer-unit-wrap">
                        @if($offerPct > 0 && $offerUnit < $unitDisp)
                            <del>₹{{ number_format($unitDisp, 0) }}</del><span class="is-offer">₹{{ number_format($offerUnit, 0) }}</span>
                        @else
                            ₹{{ number_format($unitDisp, 0) }}
                        @endif
                    </div>
                    <div class="pro-spend-offer-badge js-offer-save-badge" @if($offerSave <= 0) hidden @endif><i class="bi bi-tag-fill"></i> ₹{{ $offerSave }} OFF</div>
                </div>
            </div>
        </div>
    </div>
@empty
    <div class="text-center py-5" id="drawerCartEmptyState">
        <i class="bi bi-bag-x text-muted mb-2" style="font-size: 3rem; opacity: 0.4; display: block;"></i>
        <p class="text-muted small mb-0">{{ __('Your cart is empty.') }}</p>
    </div>
@endforelse
