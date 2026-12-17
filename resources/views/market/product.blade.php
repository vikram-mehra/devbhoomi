@extends('layouts.market')

@section('title', $product->meta_title ?: $product->name.' | Buy Online')
@section('meta_description', Str::limit($product->meta_description ?? strip_tags($product->short_description ?? $product->description), 160))
@section('canonical', $product->canonical_url ?: url()->current())
@if(filled($product->og_image))
@section('og_image', $product->og_image)
@elseif($product->images->isNotEmpty())
@section('og_image', \App\Models\Product::publicImageUrl($product->images->first()->path))
@endif
@section('og_type', 'product')

@if(filled($product->meta_keywords))
@push('head')
<meta name="keywords" content="{{ $product->meta_keywords }}">
<meta property="product:price:amount" content="{{ number_format($product->effectivePrice(), 2, '.', '') }}">
<meta property="product:price:currency" content="INR">
<meta property="product:availability" content="{{ $product->variants->contains(fn ($v) => $v->isBuyable()) ? 'in stock' : 'out of stock' }}">
@endpush
@else
@push('head')
<meta property="product:price:amount" content="{{ number_format($product->effectivePrice(), 2, '.', '') }}">
<meta property="product:price:currency" content="INR">
<meta property="product:availability" content="{{ $product->variants->contains(fn ($v) => $v->isBuyable()) ? 'in stock' : 'out of stock' }}">
@endpush
@endif

@push('head')
<style>
    .pdp-review-star {
        font-size: 1.65rem;
        cursor: pointer;
        color: #cbd5e1;
        transition: transform 0.15s ease-in-out, color 0.15s ease-in-out;
        padding: 0 3px;
        display: inline-block;
    }
    .pdp-review-star:hover {
        transform: scale(1.25);
    }
    .pdp-write-review-card {
        border-color: #e2e8f0;
        background: #ffffff;
    }
    .pdp-write-review-card .form-control:focus {
        border-color: #2d5a3d;
        box-shadow: 0 0 0 0.2rem rgba(45, 90, 61, 0.15);
    }
</style>
@endpush

@push('schema')
@php
    $schemaImages = $product->images->map(fn ($im) => \App\Models\Product::publicImageUrl($im->path))->filter()->values()->all();
    if (count($schemaImages) === 0) {
        $schemaImages = [$product->namedPlaceholderUrl(false)];
    }
    $hasStock = $product->variants->contains(fn ($v) => $v->isBuyable());
    $brandName = filled($product->brand) ? $product->brand : ($product->vendor->shop_name ?? config('seo.organization.name'));
    $barcodeDigits = preg_replace('/\D/', '', (string) ($product->barcode ?? ''));
    $gtin = (strlen($barcodeDigits) >= 8 && strlen($barcodeDigits) <= 14) ? $barcodeDigits : null;
    $reviewSchema = $product->reviews
        ->filter(fn ($r) => (int) $r->rating > 0 && ($r->is_approved ?? true))
        ->take(5)
        ->map(fn ($r) => array_filter([
            '@type' => 'Review',
            'author' => ['@type' => 'Person', 'name' => $r->user->name ?? __('Customer')],
            'reviewRating' => [
                '@type' => 'Rating',
                'ratingValue' => (int) $r->rating,
                'bestRating' => 5,
            ],
            'name' => filled($r->title) ? $r->title : null,
            'reviewBody' => filled($r->body) ? \Illuminate\Support\Str::limit(strip_tags($r->body), 240) : null,
        ]))
        ->values()
        ->all();
@endphp
<script type="application/ld+json">
{!! json_encode(array_filter([
    '@context' => 'https://schema.org',
    '@type' => 'Product',
    'name' => $product->name,
    'image' => $schemaImages,
    'description' => Str::limit(strip_tags(trim(($product->short_description ?? '').' '.($product->description ?? ''))), 300),
    'sku' => $product->sku,
    'mpn' => $product->sku,
    'gtin' => $gtin,
    'brand' => ['@type' => 'Brand', 'name' => $brandName],
    'category' => $product->menuItem?->title,
    'weight' => $product->weight_kg ? [
        '@type' => 'QuantitativeValue',
        'value' => (float) $product->weight_kg,
        'unitCode' => 'KGM',
    ] : null,
    'offers' => [
        '@type' => 'Offer',
        'priceCurrency' => 'INR',
        'price' => $product->effectivePrice(),
        'priceValidUntil' => now()->addYear()->toDateString(),
        'itemCondition' => 'https://schema.org/NewCondition',
        'availability' => $hasStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'url' => $product->canonical_url ?: url()->current(),
        'seller' => [
            '@type' => 'Organization',
            'name' => $product->vendor->shop_name ?? config('seo.organization.name'),
        ],
        'hasMerchantReturnPolicy' => [
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => 'IN',
            'url' => route('legal.refund'),
        ],
    ],
    'aggregateRating' => $product->rating_count ? [
        '@type' => 'AggregateRating',
        'ratingValue' => (float) $product->rating_avg,
        'reviewCount' => (int) $product->rating_count,
    ] : null,
    'review' => $reviewSchema ?: null,
]), JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}
</script>
@endpush

@push('breadcrumb')
    @php
        $crumbs = [];
        if ($product->menuItem) {
            $crumbs[] = ['label' => $product->menuItem->displayName(), 'url' => $product->menuItem->resolvedUrl()];
        }
        $crumbs[] = ['label' => $product->name];
    @endphp
    @include('market.partials.breadcrumbs', [
        'title' => $product->name,
        'items' => $crumbs,
        'heroClass' => 'pro-page-hero--pdp',
    ])
@endpush

@section('content')
    @php
        $galleryUrls = collect();
        foreach ($product->images as $im) {
            $u = \App\Models\Product::publicImageUrl($im->path);
            if ($u) {
                $galleryUrls->push($u);
            }
        }
        if ($galleryUrls->isEmpty()) {
            $galleryUrls->push($product->namedPlaceholderUrl(false));
        }
        $pdpMain = $galleryUrls->first();
        $sizeRank = ['XXS' => 0, 'XS' => 1, 'S' => 2, 'M' => 3, 'L' => 4, 'XL' => 5, 'XXL' => 6, '3XL' => 7, '4XL' => 8];
        $activeVariants = $product->variants->sortBy('id')->values();
        $colorValues = $activeVariants->pluck('color')->filter(fn ($c) => filled($c))->unique()->values();
        $pdpColorFirst = $colorValues->isNotEmpty();
        $sizedVariants = $activeVariants
            ->filter(fn ($v) => filled($v->size))
            ->unique('size')
            ->values();
        $allClothingSizes = $sizedVariants->isNotEmpty()
            && $sizedVariants->every(function ($v) use ($sizeRank) {
                return isset($sizeRank[strtoupper(trim((string) $v->size))]);
            });
        if ($allClothingSizes) {
            $sizedVariants = $sizedVariants->sortBy(function ($v) use ($sizeRank) {
                return $sizeRank[strtoupper(trim((string) $v->size))] ?? 100;
            })->values();
        }
        $useSizePills = $activeVariants->isNotEmpty()
            && $activeVariants->every(fn ($v) => filled($v->size));
        $isSareeCategory = $product->menuItem?->isColorOnlyMenu() ?? false;
        /** Saree: never show size row on PDP (even if legacy variants still have size values). */
        $showSizeOnPdp = $useSizePills && ! $isSareeCategory;
        $defaultVariant = $product->defaultVariant($activeVariants);
        $hasFlash = (bool) $product->flashSale;
        $flash = $product->flashSale;
        $flashPct = $hasFlash && $flash->discount_percent > 0 ? (int) $flash->discount_percent : null;

        $variantPayload = $activeVariants->map(function ($v) use ($hasFlash) {
            $eff = $hasFlash ? $v->effectivePrice() : (float) $v->unitPrice();
            $unit = (float) $v->unitPrice();
            $comp = ($hasFlash && $unit > $eff) ? $unit : null;
            return [
                'id' => $v->id,
                'color' => (string) ($v->color ?? ''),
                'size' => (string) ($v->size ?? ''),
                'stock' => (int) $v->stock_qty,
                'effectivePrice' => $eff,
                'unitPrice' => $unit,
                'comparePrice' => $comp,
                'image' => $v->variantImageUrl(),
                'buyable' => $v->isBuyable(),
            ];
        })->values()->all();

        if ($hasFlash) {
            $fp = $defaultVariant ? $defaultVariant->effectivePrice() : $product->effectivePrice();
            $baseUnit = $defaultVariant ? (float) $defaultVariant->unitPrice() : (float) ($product->base_price ?? 0);
            $initialCompare = ($baseUnit > $fp) ? $baseUnit : null;
            $totalDiscountPct = $initialCompare ? ($flashPct ?: (int) round(100 - ($fp / $initialCompare) * 100)) : null;
        } else {
            $fp = $defaultVariant ? (float) $defaultVariant->unitPrice() : (float) ($product->base_price ?? 0);
            $initialCompare = null;
            $totalDiscountPct = null;
        }
    @endphp
    <div class="row g-4 pro-pdp-page">
        <div class="col-md-5">
            <div class="zm-card p-2 p-md-3">
                <div class="pro-pdp-gallery pro-pdp-gallery--hero">
                    <div class="pro-pdp-gallery__zoom-wrap position-relative">
                        <img id="mainImg" src="{{ $pdpMain }}" class="pro-pdp-gallery__main w-100" alt="{{ $product->name }}" title="{{ $product->name }}" loading="eager" fetchpriority="high" width="800" height="1000" decoding="async">
                    </div>
                    @if($galleryUrls->count() > 1)
                        <div class="pro-pdp-gallery__grid pro-pdp-gallery__grid--below-hero" role="list">
                            @foreach($galleryUrls as $url)
                                <button type="button"
                                    class="pro-pdp-gallery__cell {{ $loop->first ? 'is-active' : '' }}"
                                    data-img="{{ $url }}"
                                    aria-label="{{ __('View image :num', ['num' => $loop->iteration]) }}"
                                    title="{{ $product->name }} — {{ __('Image :num', ['num' => $loop->iteration]) }}"
                                    role="listitem">
                                    <img src="{{ $url }}" alt="{{ $product->name }} — {{ __('Image :num', ['num' => $loop->iteration]) }}" title="{{ $product->name }}" loading="lazy" width="120" height="150" decoding="async">
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-md-7">
            <div class="small text-muted">
                @if($product->menuItem)
                    <a href="{{ $product->menuItem->resolvedUrl() }}">{{ $product->menuItem->displayName() }}</a>
                    <span class="mx-1">·</span>
                @endif
                <span>{{ $product->vendor->shop_name }}</span>
            </div>
            @php
                $wishlistIds = array_map('intval', (array) ($layoutWishlistProductIds ?? []));
                $isWishlisted = auth()->check() && in_array((int) $product->id, $wishlistIds, true);
                $wishIcon = $isWishlisted ? 'bi-heart-fill' : 'bi-heart';
                $wishTitle = $isWishlisted ? __('Remove from wishlist') : __('Wishlist');
                $shareUrl = route('product.show', $product);
                $shareTitle = $product->name;
                $shareText = __('Check out :name on :site', ['name' => $product->name, 'site' => config('app.name')]);
                $waShareUrl = 'https://api.whatsapp.com/send?text='.rawurlencode($shareText.' '.$shareUrl);
                $fbShareUrl = 'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($shareUrl);
                $xShareUrl = 'https://twitter.com/intent/tweet?url='.rawurlencode($shareUrl).'&text='.rawurlencode($shareText);
                $tgShareUrl = 'https://t.me/share/url?url='.rawurlencode($shareUrl).'&text='.rawurlencode($shareText);
                $mailShareUrl = 'mailto:?subject='.rawurlencode($shareTitle).'&body='.rawurlencode($shareText."\n\n".$shareUrl);
            @endphp
            <div class="pro-pdp-title-row">
                <p class="h3 fw-bold mb-0 pro-pdp-title">{{ $product->name }}</p>
                <div class="pro-pdp-title-actions">
                    <div class="dropdown pro-pdp-share-wrap">
                        <button class="pro-pdp-wish-btn pro-pdp-share-btn" type="button" id="pdpShareBtn"
                            data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false"
                            title="{{ __('Share product') }}" aria-label="{{ __('Share product') }}"
                            data-share-url="{{ $shareUrl }}"
                            data-share-title="{{ $shareTitle }}"
                            data-share-text="{{ $shareText }}">
                            <i class="bi bi-share" aria-hidden="true"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 pro-pdp-share-menu" aria-labelledby="pdpShareBtn">
                            <li>
                                <a class="dropdown-item pro-pdp-share-menu__item" href="{{ $waShareUrl }}" target="_blank" rel="noopener noreferrer">
                                    <i class="bi bi-whatsapp text-success" aria-hidden="true"></i>{{ __('WhatsApp') }}
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item pro-pdp-share-menu__item" href="{{ $fbShareUrl }}" target="_blank" rel="noopener noreferrer">
                                    <i class="bi bi-facebook text-primary" aria-hidden="true"></i>{{ __('Facebook') }}
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item pro-pdp-share-menu__item" href="{{ $xShareUrl }}" target="_blank" rel="noopener noreferrer">
                                    <i class="bi bi-twitter-x text-dark" aria-hidden="true"></i>{{ __('X (Twitter)') }}
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item pro-pdp-share-menu__item" href="{{ $tgShareUrl }}" target="_blank" rel="noopener noreferrer">
                                    <i class="bi bi-telegram text-info" aria-hidden="true"></i>{{ __('Telegram') }}
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item pro-pdp-share-menu__item" href="{{ $mailShareUrl }}">
                                    <i class="bi bi-envelope text-secondary" aria-hidden="true"></i>{{ __('Email') }}
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <button type="button" class="dropdown-item pro-pdp-share-menu__item js-pdp-copy-link">
                                    <i class="bi bi-link-45deg text-dark" aria-hidden="true"></i><span class="js-pdp-copy-label">{{ __('Copy link') }}</span>
                                </button>
                            </li>
                            <li class="d-none js-pdp-native-share-row">
                                <button type="button" class="dropdown-item pro-pdp-share-menu__item js-pdp-native-share">
                                    <i class="bi bi-box-arrow-up text-primary" aria-hidden="true"></i>{{ __('More apps...') }}
                                </button>
                            </li>
                        </ul>
                    </div>
                    @auth
                        <form action="{{ route('wishlist.store') }}" method="post" class="js-ajax-wishlist pro-pdp-wish-form">@csrf
                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                            <button class="pro-pdp-wish-btn {{ $isWishlisted ? 'is-wishlisted' : '' }}" type="submit" title="{{ $wishTitle }}" aria-label="{{ $wishTitle }}" aria-pressed="{{ $isWishlisted ? 'true' : 'false' }}">
                                <i class="bi {{ $wishIcon }}" aria-hidden="true"></i>
                            </button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="pro-pdp-wish-btn" title="{{ __('Wishlist') }}" aria-label="{{ __('Wishlist') }}">
                            <i class="bi bi-heart" aria-hidden="true"></i>
                        </a>
                    @endauth
                </div>
            </div>
            <div class="pro-pdp-rating-line">
                <i class="bi bi-star-fill text-warning" aria-hidden="true"></i>
                {{ number_format($product->rating_avg, 1) }}
                <a href="#pdp-tab-rev" class="pro-pdp-reviews-link js-pdp-reviews-link">
                    ({{ $product->rating_count }} {{ __('reviews') }})
                </a>
            </div>
            @php
                $fp = $defaultVariant ? $defaultVariant->effectivePrice() : $product->effectivePrice();
                $initialWeight = null;
                if ($defaultVariant && filled($defaultVariant->size)) {
                    $s = trim($defaultVariant->size);
                    if (preg_match('/^(\d+(?:\.\d+)?)\s*(kg|gm|g|ml|l|ltr)$/i', $s, $m)) {
                        $initialWeight = $m[1].' '.strtolower($m[2]);
                    } else {
                        $initialWeight = $s;
                    }
                }
                if (! $initialWeight) {
                    $initialWeight = $product->formattedWeightKg();
                }

                $defStock = $defaultVariant ? (int) $defaultVariant->stock_qty : (int) $product->stock_qty;
                $defBuyable = $defaultVariant ? $defaultVariant->isBuyable() : true;
                $isLowStock = $defBuyable && $defStock > 0 && $defStock <= 5;
                $isOut = ! $defBuyable;
            @endphp
            @php
                $pdpIsSale = (bool) ($initialCompare && $initialCompare > $fp);
            @endphp
            <div class="mb-3 d-flex flex-wrap align-items-baseline gap-2 pro-pdp-price-wrap">
                <span class="zm-price fs-4 zm-sale-price-badge" id="pdpPriceNow">{!! '&#8377;' !!}{{ number_format($fp, 0) }}</span>
                <del class="zm-price-was fs-6 @if(!$pdpIsSale) d-none @endif" id="pdpPriceWas">@if($pdpIsSale){!! '&#8377;' !!}{{ number_format($initialCompare, 0) }}@endif</del>
                <span class="zm-pro-card__off fs-6 fw-bold text-success @if(!$totalDiscountPct) d-none @endif" id="pdpPriceOff">@if($totalDiscountPct){{ $totalDiscountPct }}% {{ __('Off') }}@endif</span>
            </div>

            @if($product->flashSale)
                <div class="pro-pdp-flash-banner p-2.5 px-3 rounded-3 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background: #fef2f2; border: 1px solid #fecaca;">
                    <div class="d-flex align-items-center gap-2">
                        <span class="pro-pdp-flash-banner__icon rounded-circle d-flex align-items-center justify-content-center text-white flex-shrink-0" style="width: 32px; height: 32px; background: #dc2626; font-size: 0.9rem;">
                            <i class="bi bi-lightning-fill"></i>
                        </span>
                        <div>
                            <div class="fw-bold text-danger pro-pdp-flash-banner__title" style="font-size: 0.95rem;">
                                @php
                                    $fsPct = (float) ($product->flashSale->discount_percent ?? 0);
                                @endphp
                                @if($fsPct > 0)
                                    {{ __('Special Flash Sale: Extra :pct% OFF', ['pct' => (int) $fsPct]) }}
                                @elseif($product->flashSale->sale_price)
                                    {{ __('Special Flash Sale: ₹:price', ['price' => number_format((float) $product->flashSale->sale_price, 0)]) }}
                                @else
                                    {{ __('Special Flash Sale') }}
                                @endif
                            </div>
                            <div class="text-muted small pro-pdp-flash-banner__sub">
                                {{ __('Limited time offer. Discount applied on all variants.') }}
                            </div>
                        </div>
                    </div>
                    @if($product->flashSale->ends_at)
                        <div class="text-danger small fw-semibold d-inline-flex align-items-center gap-1 pro-pdp-flash-banner__timer">
                            <i class="bi bi-clock-history"></i>
                            <span>{{ __('Ends in :time', ['time' => $product->flashSale->ends_at->diffForHumans(null, true)]) }}</span>
                        </div>
                    @endif
                </div>
            @endif
            <p class="small mb-2 pro-pdp-weight @if(!$initialWeight) d-none @endif" id="pdpWeightRow">
                <span class="text-muted">{{ __('Weight') }}:</span>
                <span class="fw-semibold text-dark" id="pdpWeightVal">{{ $initialWeight }}</span>
            </p>
            <p class="small mb-2 pro-pdp-stock-alert @if($isLowStock) is-low-stock text-danger fw-bold @elseif($isOut) is-out-of-stock text-danger fw-bold @else d-none @endif" id="pdpStockMsg" role="status">
                @if($isLowStock)
                    <i class="bi bi-clock-history me-1" aria-hidden="true"></i>{{ __('Only :n left in stock', ['n' => $defStock]) }}
                @elseif($isOut)
                    <i class="bi bi-x-circle-fill me-1" aria-hidden="true"></i>{{ __('Out of stock') }}
                @endif
            </p>
            @if(filled($product->short_description))
                <div class="pro-pdp-short-block mb-3">
                    <h2 class="pro-pdp-short-block__title h6 fw-bold text-dark mb-2">{{ __('Product description') }}</h2>
                    <div class="pro-pdp-short-block__text text-muted small lh-lg">
                        {!! nl2br(e($product->short_description)) !!}
                    </div>
                </div>
            @endif


            <form action="{{ route('cart.add') }}" method="post" class="row g-2 align-items-end mb-3 js-ajax-add-to-cart" id="productAddForm">
                @csrf
                @if($defaultVariant)
                    <input type="hidden" name="product_variant_id" id="mainVariantId" value="{{ $defaultVariant->id }}">
                @endif
                @if($pdpColorFirst)
                    <div class="col-12 mb-2">
                        <div class="pro-pdp-size-head">
                            <span class="pro-pdp-size-head__title">Select {{ $product->variant_label ?: __('color') }}</span>
                        </div>
                        <div class="pro-pdp-sizes pro-pdp-sizes--colors" role="group" aria-label="{{ __('Color') }}" id="pdpColorGroup">
                            @foreach($colorValues as $c)
                                @php
                                    $repVar = $activeVariants->first(fn ($v) => $v->color === $c);
                                    $swatch = $repVar?->variantImageUrl() ?? $pdpMain;
                                @endphp
                                <button type="button"
                                    class="pro-pdp-color-pill {{ $loop->first ? 'is-active' : '' }}"
                                    data-color="{{ $c }}"
                                    aria-pressed="{{ $loop->first ? 'true' : 'false' }}"
                                    title="{{ $c }}">
                                    <span class="pro-pdp-color-pill__swatch" style="background-image:url('{{ $swatch }}');"></span>
                                    <span class="pro-pdp-color-pill__label">{{ $c }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if($showSizeOnPdp)
                    <div class="col-12 mb-1">
                        <div class="pro-pdp-size-head">
                            <span class="pro-pdp-size-head__title">Select {{ $product->variant_label ?: __('size') }}</span>
                            <!-- <a href="#" class="pro-pdp-size-chart" onclick="return false;">{{ __('Size chart') }} &gt;</a> -->
                        </div>
                        <div class="pro-pdp-sizes" role="group" aria-label="{{ __('Size') }}" id="pdpSizeGroup">
                            @foreach($sizedVariants as $v)
                                @php
                                    $showPill = ! $pdpColorFirst || ! filled($v->color) || ($defaultVariant && $v->color === $defaultVariant->color);
                                    $pillBuyable = $v->isBuyable();
                                @endphp
                                <button type="button"
                                    class="pro-pdp-size-pill {{ $defaultVariant && $v->id === $defaultVariant->id ? 'is-active' : '' }} {{ ! $pillBuyable ? 'is-disabled' : '' }} @if($pdpColorFirst && ! $showPill) d-none @endif"
                                    data-variant-id="{{ $v->id }}"
                                    data-color="{{ $v->color ?? '' }}"
                                    data-size="{{ $v->size ?? '' }}"
                                    @if(! $pillBuyable) aria-disabled="true" title="{{ __('Out of stock') }}" @endif>{{ $v->size }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif
                @php
                    $cartItem = $defaultVariant ? ($layoutCartItems ?? collect())->firstWhere('product_variant_id', $defaultVariant->id) : null;
                @endphp
                <div class="col-12">
                <div class="pro-pdp-purchase-row">
                <div class="pro-pdp-purchase-row__qty @if($cartItem || !$defaultVariant || !$defaultVariant->isBuyable()) d-none @endif" id="pdpQtyCol">
                    <label class="form-label mb-1">Qty</label>
                    <input type="number" name="qty" id="pdpQtyInput" value="1" min="1" max="10" class="form-control" aria-label="{{ __('Qty') }}">
                </div>
                <div class="js-cart-add-container pro-pdp-purchase-row__actions" id="pdpActionButtonsWrapper" data-variant-id="{{ $defaultVariant?->id }}" data-pdp="1" data-buyable="{{ ($defaultVariant && $defaultVariant->isBuyable()) ? '1' : '0' }}">
                    <div class="js-default-pdp-ctas d-flex gap-2 @if($cartItem || !$defaultVariant || !$defaultVariant->isBuyable()) d-none @endif" id="pdpNormalCtas">
                        <button class="zm-btn zm-btn-primary pro-pdp-add-cart" type="submit" id="pdpAddCartBtn">{{ __('Add to cart') }}</button>
                        <button class="zm-btn zm-btn-ghost pro-pdp-buy-now" type="submit" name="buy_now" value="1" id="pdpBuyNowBtn">{{ __('Buy now') }}</button>
                    </div>
                    @if($cartItem)
                        @php
                            $pdpStock = max(0, (int) ($defaultVariant?->stock_qty ?? 10));
                            $pdpMax = min(10, $pdpStock);
                            $pdpMaxed = $cartItem->qty >= $pdpMax;
                        @endphp
                        <div class="js-qty-pill-selector d-flex gap-2" data-variant-id="{{ $defaultVariant->id }}" data-item-id="{{ $cartItem->id }}" data-stock="{{ $pdpStock }}" data-max="{{ $pdpMax }}">
                            <div class="d-inline-flex align-items-center bg-light border rounded-pill px-2" style="height: 48px; min-width: 130px;">
                                <button aria-label="{{ __('Decrease quantity') }}" type="button" class="btn btn-lg p-0 border-0 text-primary js-selector-qty-minus" style="font-size: 1.3rem; width: 35px; height: 100%; display: flex; align-items: center; justify-content: center;"><i class="bi bi-dash"></i></button>
                                <span class="fw-bold px-2 js-selector-qty-val" style="font-size: 1.1rem; min-width: 30px; text-align: center;">{{ $cartItem->qty }}</span>
                                <button aria-label="{{ __('Increase quantity') }}" type="button" class="btn btn-lg p-0 border-0 text-primary js-selector-qty-plus" 
                                    @if($pdpMaxed) disabled style="opacity: 0.35; cursor: not-allowed;" @endif
                                    title="{{ __('Increase quantity') }}"
                                    style="font-size: 1.3rem; width: 35px; height: 100%; display: flex; align-items: center; justify-content: center;"><i class="bi bi-plus"></i></button>
                            </div>
                        </div>
                    @endif
                </div>
                </div>
                </div>
            </form>

            @include('market.partials.pincode-check', ['pinId' => 'pdpPincodeCheck'])

        </div>
    </div>

    <section class="pro-pdp-details mt-3{{ $related->isEmpty() ? ' pro-page-pad-mobile' : '' }}">
        <div class="pro-pdp-details-card">
            <ul class="nav pro-pdp-tabs" id="pdpDetailTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active pro-pdp-tabs__btn" id="pdp-tab-desc-btn" data-bs-toggle="tab" data-bs-target="#pdp-tab-desc" type="button" role="tab" aria-controls="pdp-tab-desc" aria-selected="true">{{ __('Description') }}</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link pro-pdp-tabs__btn" id="pdp-tab-rev-btn" data-bs-toggle="tab" data-bs-target="#pdp-tab-rev" type="button" role="tab" aria-controls="pdp-tab-rev" aria-selected="false">{{ __('Review') }}</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link pro-pdp-tabs__btn" id="pdp-tab-qa-btn" data-bs-toggle="tab" data-bs-target="#pdp-tab-qa" type="button" role="tab" aria-controls="pdp-tab-qa" aria-selected="false">{{ __('Q & A') }}</button>
                </li>
            </ul>
            <div class="tab-content pro-pdp-tab-content" id="pdpDetailTabsContent">
            <div class="tab-pane fade show active" id="pdp-tab-desc" role="tabpanel" aria-labelledby="pdp-tab-desc-btn" tabindex="0">
                @if(filled($product->description))
                    @php
                        $descHtml = trim((string) $product->description);
                        $descIsRich = $descHtml !== '' && $descHtml !== strip_tags($descHtml);
                    @endphp
                    <div class="pro-pdp-long-desc text-body lh-lg @if($descIsRich) pro-pdp-long-desc--rich @endif">
                        @if($descIsRich)
                            {!! $descHtml !!}
                        @else
                            {!! nl2br(e($descHtml)) !!}
                        @endif
                    </div>
                @else
                    <p class="text-muted mb-0">{{ __('More details will be added soon.') }}</p>
                @endif
            </div>
            <div class="tab-pane fade" id="pdp-tab-rev" role="tabpanel" aria-labelledby="pdp-tab-rev-btn" tabindex="0">
                <div class="pdp-reviews-wrapper">
                    <!-- Overall Rating Overview Card (Amazon & Flipkart Style) -->
                    <div class="pdp-rev-summary-card mb-4 p-3 p-md-4 rounded-3 border bg-light d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="pdp-rev-badge-big d-flex align-items-center justify-content-center fw-bold text-white rounded-3 px-3 py-2 shadow-sm" style="background: #2e7d32; font-size: 1.5rem; min-width: 80px;">
                                {{ number_format($product->rating_avg, 1) }} <i class="bi bi-star-fill fs-6 ms-1"></i>
                            </div>
                            <div>
                                <h5 class="fw-bold mb-1 text-dark">{{ __('Ratings & Customer Reviews') }}</h5>
                                <div class="text-muted small">
                                    <span>{{ $product->rating_count }} {{ __('verified ratings & reviews across India') }}</span>
                                </div>
                            </div>
                        </div>
                        @guest
                            <a href="{{ route('login') }}" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold">
                                <i class="bi bi-pencil-square me-1"></i> {{ __('Rate & Review Product') }}
                            </a>
                        @endguest
                    </div>

                    @auth
                        @if(!empty($userPendingReview))
                            <div class="alert alert-info border-0 shadow-sm d-flex align-items-start gap-2 mb-4" role="status">
                                <i class="bi bi-hourglass-split fs-5 text-info flex-shrink-0 mt-1"></i>
                                <div>
                                    <div class="fw-bold">{{ __('Your review is awaiting admin approval') }}</div>
                                    <div class="small text-muted">
                                        {{ __('Thank you for sharing your feedback! Your review will be visible in the Customer Reviews section once approved by our team.') }}
                                    </div>
                                </div>
                            </div>
                        @else
                        <!-- Amazon / Flipkart Style Review Form Card -->
                        <div class="pdp-write-review-card border rounded-3 p-3 p-md-4 mb-4 shadow-sm bg-white">
                            <div class="d-flex align-items-center justify-content-between border-bottom pb-3 mb-3">
                                <div>
                                    <h5 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                                        <i class="bi bi-pencil-square text-success"></i>
                                        {{ __('Write a Review') }}
                                    </h5>
                                    <p class="text-muted small mb-0">{{ __('Share your honest thoughts to help other customers.') }}</p>
                                </div>
                            </div>

                            <form action="{{ route('reviews.store', $product) }}" method="post" id="pdpReviewForm">
                                @csrf
                                <!-- Step 1: Overall rating -->
                                <div class="mb-3">
                                    <label class="form-label fw-bold text-dark small mb-1">{{ __('Overall rating') }} <span class="text-danger">*</span></label>
                                    <div class="d-flex align-items-center gap-3 flex-wrap">
                                        <div class="pdp-review-stars-wrap d-inline-flex align-items-center gap-1 p-2 rounded-2 border bg-light" id="pdpReviewStars" style="cursor: pointer;">
                                            <input type="hidden" name="rating" id="pdpReviewRatingInput" value="5" required>
                                            <i class="bi bi-star-fill pdp-review-star is-active" data-value="1" title="1 Star - Poor"></i>
                                            <i class="bi bi-star-fill pdp-review-star is-active" data-value="2" title="2 Stars - Fair"></i>
                                            <i class="bi bi-star-fill pdp-review-star is-active" data-value="3" title="3 Stars - Good"></i>
                                            <i class="bi bi-star-fill pdp-review-star is-active" data-value="4" title="4 Stars - Very Good"></i>
                                            <i class="bi bi-star-fill pdp-review-star is-active" data-value="5" title="5 Stars - Excellent"></i>
                                        </div>
                                        <span class="badge px-3 py-2 fw-semibold" id="pdpRatingLabel" style="background: #e8f5e9; color: #2e7d32; font-size: 0.85rem;">
                                            ★★★★★ Excellent
                                        </span>
                                    </div>
                                </div>

                                <!-- Step 2: Headline / Title -->
                                <div class="mb-3">
                                    <label for="reviewTitleInput" class="form-label fw-bold text-dark small mb-1">{{ __('Add a headline') }}</label>
                                    <input type="text" name="title" id="reviewTitleInput" class="form-control" maxlength="120" placeholder="{{ __('What was most special? e.g. Authentic hill aroma & delicious taste!') }}">
                                </div>

                                <!-- Step 3: Detailed Review Body -->
                                <div class="mb-3">
                                    <label for="reviewBodyInput" class="form-label fw-bold text-dark small mb-1">{{ __('Write your review') }}</label>
                                    <textarea name="body" id="reviewBodyInput" rows="3" class="form-control" maxlength="2000" placeholder="{{ __('What did you like or dislike? How was the taste, packaging, cooking time, and quality?') }}"></textarea>
                                </div>

                                <!-- Submit Row -->
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 pt-2 border-top">
                                    <div class="text-muted small d-inline-flex align-items-center gap-1">
                                        <i class="bi bi-shield-check text-success"></i>
                                        <span>{{ __('Reviews are published after admin approval') }}</span>
                                    </div>
                                    <button class="btn btn-primary rounded-pill px-4 py-2 fw-bold shadow-sm d-inline-flex align-items-center gap-2" type="submit" style="background: #2d5a3d; border-color: #2d5a3d;">
                                        <i class="bi bi-send-fill"></i> {{ __('Submit Review') }}
                                    </button>
                                </div>
                            </form>
                        </div>
                        @endif
                    @endauth

                    @guest
                        <div class="pdp-guest-review-cta border rounded-3 p-3 p-md-4 mb-4 text-center bg-white shadow-sm">
                            <div class="mb-2 text-warning fs-4">
                                <i class="bi bi-star-fill"></i>
                                <i class="bi bi-star-fill"></i>
                                <i class="bi bi-star-fill"></i>
                                <i class="bi bi-star-fill"></i>
                                <i class="bi bi-star-fill"></i>
                            </div>
                            <h6 class="fw-bold text-dark mb-1">{{ __('Have you used or tasted this product?') }}</h6>
                            <p class="text-muted small mb-3">{{ __('Share your honest review with genuine buyers across India.') }}</p>
                            <a href="{{ route('login') }}" class="btn btn-outline-success rounded-pill px-4 fw-semibold">
                                <i class="bi bi-box-arrow-in-right me-1"></i> {{ __('Sign In to Rate & Review') }}
                            </a>
                        </div>
                    @endguest

                    @if($product->reviews->isNotEmpty())
                        <div class="pro-pdp-reviews">
                            <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                                <h6 class="fw-bold mb-0 text-dark">
                                    {{ __('Customer Reviews') }} ({{ $product->reviews->count() }})
                                </h6>
                            </div>
                            <div class="pro-pdp-reviews__grid d-flex flex-column gap-3">
                                @foreach($product->reviews as $r)
                                    <article class="pro-pdp-review-card border rounded-3 p-3 bg-white shadow-sm">
                                        <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="badge text-white fw-bold d-inline-flex align-items-center gap-1" style="background: {{ $r->rating >= 4 ? '#2e7d32' : ($r->rating == 3 ? '#ca8a04' : '#dc2626') }}; font-size: 0.8rem; padding: 0.25rem 0.55rem; border-radius: 4px;">
                                                    {{ $r->rating }} <i class="bi bi-star-fill" style="font-size: 0.7rem;"></i>
                                                </span>
                                                @if(filled($r->title))
                                                    <span class="fw-bold text-dark" style="font-size: 0.95rem;">{{ $r->title }}</span>
                                                @endif
                                            </div>
                                            @if($r->createdOnLabel())
                                                <time class="text-muted small" datetime="{{ $r->created_at->toDateString() }}">{{ $r->createdOnLabel() }}</time>
                                            @endif
                                        </div>
                                        @if(filled($r->body))
                                            <p class="text-secondary mb-2" style="font-size: 0.92rem; line-height: 1.55;">{{ $r->body }}</p>
                                        @endif
                                        <div class="d-flex align-items-center gap-2 pt-2 border-top text-muted small" style="font-size: 0.8rem;">
                                            <div class="d-flex align-items-center gap-1">
                                                <span class="rounded-circle bg-light border d-inline-flex align-items-center justify-content-center text-dark fw-bold" style="width: 22px; height: 22px; font-size: 0.75rem;">
                                                    {{ mb_substr(trim((string) ($r->user->name ?? __('C'))), 0, 1) }}
                                                </span>
                                                <span class="fw-semibold text-dark">{{ $r->user->name ?? __('Customer') }}</span>
                                            </div>
                                            <span class="mx-1">·</span>
                                            <span class="text-success fw-medium d-inline-flex align-items-center gap-1">
                                                <i class="bi bi-patch-check-fill"></i> {{ __('Verified Buyer') }}
                                            </span>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <div class="text-center py-4 text-muted">
                            <i class="bi bi-chat-square-text fs-2 d-block mb-2 text-muted"></i>
                            <p class="mb-0">{{ __('No reviews yet. Be the first to review this product!') }}</p>
                        </div>
                    @endif
                </div>
            </div>
            <div class="tab-pane fade" id="pdp-tab-qa" role="tabpanel" aria-labelledby="pdp-tab-qa-btn" tabindex="0">
                <p class="text-muted mb-0">{{ __('Questions and answers will appear here. Chat with the seller for more help.') }}</p>
            </div>
            </div>
        </div>
    </section>

    @if($related->isNotEmpty())
        @push('head')
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css">
        @endpush
        <section class="zm-section-title mt-4 mt-lg-5"><h2>{{ __('Related products') }}</h2></section>
        <div class="pro-pdp-related-swiper position-relative pro-page-pad-mobile">
            <div class="swiper pro-product-swiper" id="proPdpRelatedSwiper">
                <div class="swiper-wrapper">
                    @foreach($related as $rp)
                        <div class="swiper-slide">
                            <div class="swiper-slide__inner h-100">@include('market.partials.product-card', ['product' => $rp])</div>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="swiper-button-prev pro-product-swiper__nav" aria-label="{{ __('Previous products') }}"></button>
                <button type="button" class="swiper-button-next pro-product-swiper__nav" aria-label="{{ __('Next products') }}"></button>
            </div>
        </div>
    @endif

    <div class="pro-sticky-buy d-lg-none" id="proStickyBuyBar" aria-hidden="true">
        <div class="js-cart-add-container d-flex align-items-center w-100" data-variant-id="{{ $defaultVariant?->id }}" data-sticky="1" id="stickyAddFormContainer" data-buyable="{{ ($defaultVariant && $defaultVariant->isBuyable()) ? '1' : '0' }}">
            @php
                $stickyCartItem = $defaultVariant ? ($layoutCartItems ?? collect())->firstWhere('product_variant_id', $defaultVariant->id) : null;
            @endphp
            <form action="{{ route('cart.add') }}" method="post" class="pro-sticky-buy__form js-ajax-add-to-cart @if($stickyCartItem || !$defaultVariant || !$defaultVariant->isBuyable()) d-none @endif" id="stickyAddForm">
                @csrf
                <input type="hidden" name="product_variant_id" value="{{ $defaultVariant?->id }}" id="stickyVariantId">
                <div class="pro-sticky-qty" aria-label="{{ __('Quantity') }}">
                    <button type="button" class="pro-sticky-qty__btn js-sticky-qty-dec" aria-label="{{ __('Decrease quantity') }}"><i class="bi bi-dash"></i></button>
                    <input type="number" name="qty" id="stickyQtyInput" value="1" min="1" max="{{ ($defaultVariant && $defaultVariant->isBuyable()) ? min(10, max(1, (int) $defaultVariant->stock_qty)) : 1 }}" class="pro-sticky-qty__input" aria-label="{{ __('Qty') }}" readonly>
                    <button type="button" class="pro-sticky-qty__btn js-sticky-qty-inc" aria-label="{{ __('Increase quantity') }}"><i class="bi bi-plus"></i></button>
                </div>
                <button type="submit" class="btn btn-primary rounded-pill pro-pdp-sticky-add" id="stickyAddBtn">{{ __('Add to cart') }}</button>
                <button type="submit" name="buy_now" value="1" class="btn btn-outline-primary rounded-pill pro-pdp-sticky-buy" id="stickyBuyBtn">{{ __('Buy now') }}</button>
            </form>
            @if($stickyCartItem)
                @php
                    $pdpStock = max(0, (int) ($defaultVariant?->stock_qty ?? 10));
                    $pdpMax = min(10, $pdpStock);
                    $pdpStickyMaxed = $stickyCartItem->qty >= $pdpMax;
                @endphp
                <div class="js-qty-pill-selector d-flex gap-2 align-items-center w-100" data-variant-id="{{ $defaultVariant->id }}" data-item-id="{{ $stickyCartItem->id }}" data-stock="{{ $pdpStock }}" data-max="{{ $pdpMax }}">
                    <div class="d-inline-flex align-items-center bg-light border rounded-pill px-2" style="height: 38px; min-width: 100px;">
                        <button aria-label="{{ __('Decrease quantity') }}" type="button" class="btn btn-sm p-0 border-0 text-primary js-selector-qty-minus" style="font-size: 1.1rem; width: 28px; height: 100%; display: flex; align-items: center; justify-content: center;"><i class="bi bi-dash"></i></button>
                        <span class="fw-bold px-2 js-selector-qty-val" style="font-size: 0.95rem; min-width: 20px; text-align: center;">{{ $stickyCartItem->qty }}</span>
                        <button aria-label="{{ __('Increase quantity') }}" type="button" class="btn btn-sm p-0 border-0 text-primary js-selector-qty-plus" 
                            @if($pdpStickyMaxed) disabled style="opacity: 0.35; cursor: not-allowed;" @endif
                            title="{{ __('Increase quantity') }}"
                            style="font-size: 1.1rem; width: 28px; height: 100%; display: flex; align-items: center; justify-content: center;"><i class="bi bi-plus"></i></button>
                    </div>
                    <button type="button" class="btn btn-outline-primary rounded-pill pro-pdp-sticky-buy js-pdp-direct-buynow flex-grow-1">{{ __('Buy now') }}</button>
                </div>
            @endif
        </div>
    </div>
    @push('scripts')
    <script>
    (function () {
        var mainImg = document.getElementById('mainImg');
        var VARIANTS = @json($variantPayload);
        var galleryDefault = @json($pdpMain);
        var comparePrice = null;
        var msgOut = @json(__('Out of stock'));
        var msgLeft = @json(__('Only :n left in stock'));

        document.querySelectorAll('.pro-pdp-gallery__cell').forEach(function (cell) {
            cell.addEventListener('click', function () {
                var u = cell.getAttribute('data-img');
                if (u && mainImg) mainImg.src = u;
                document.querySelectorAll('.pro-pdp-gallery__cell').forEach(function (c) {
                    c.classList.toggle('is-active', c.getAttribute('data-img') === u);
                });
            });
        });

        var variantInput = document.getElementById('mainVariantId');
        var stickyVid = document.getElementById('stickyVariantId');
        var stickyPrice = document.getElementById('stickyPriceLabel');
        var pdpPriceNow = document.getElementById('pdpPriceNow');
        var pdpPriceWas = document.getElementById('pdpPriceWas');
        var pdpPriceOff = document.getElementById('pdpPriceOff');
        var flashDiscountPercent = @json($flashPct);
        var pdpWeightRow = document.getElementById('pdpWeightRow');
        var pdpWeightVal = document.getElementById('pdpWeightVal');
        var defaultWeight = @json($product->formattedWeightKg());
        var pdpStockMsg = document.getElementById('pdpStockMsg');
        var pdpQty = document.getElementById('pdpQtyInput');
        var stickyQtyInput = document.getElementById('stickyQtyInput');
        var colorGroup = document.getElementById('pdpColorGroup');
        var sizeGroup = document.getElementById('pdpSizeGroup');

        function findVariant(id) {
            return VARIANTS.find(function (v) { return String(v.id) === String(id); });
        }

        function normalizeColor(c) {
            return String(c || '').trim().toLowerCase();
        }

        function findVariantByColorSize(color, size) {
            var nc = normalizeColor(color);
            var ns = String(size || '').trim();
            return VARIANTS.find(function (v) {
                return normalizeColor(v.color) === nc && String(v.size || '').trim() === ns;
            });
        }

        function findVariantByColor(color) {
            var nc = normalizeColor(color);
            return VARIANTS.find(function (v) { return normalizeColor(v.color) === nc; });
        }

        function swatchImageUrl(pill) {
            var sw = pill && pill.querySelector('.pro-pdp-color-pill__swatch');
            if (!sw) return '';
            var bg = sw.style.backgroundImage || window.getComputedStyle(sw).backgroundImage || '';
            var m = bg.match(/url\(["']?([^"')]+)["']?\)/);
            return m ? m[1] : '';
        }

        function setMainImageFromVariant(v) {
            if (!mainImg) return;
            if (v && v.image) {
                mainImg.src = v.image;
            } else {
                mainImg.src = galleryDefault;
            }
        }

        function updateStockUi(v) {
            if (!pdpStockMsg) return;
            if (!v) {
                pdpStockMsg.className = 'small mb-2 pro-pdp-stock-alert d-none';
                pdpStockMsg.innerHTML = '';
                return;
            }
            if (!v.buyable) {
                pdpStockMsg.className = 'small mb-2 pro-pdp-stock-alert is-out-of-stock text-danger fw-bold';
                pdpStockMsg.innerHTML = '<i class="bi bi-x-circle-fill me-1" aria-hidden="true"></i>' + msgOut;
                return;
            }
            if (v.stock <= 5 && v.stock > 0) {
                pdpStockMsg.className = 'small mb-2 pro-pdp-stock-alert is-low-stock text-danger fw-bold';
                var text = msgLeft.replace(':n', String(v.stock));
                pdpStockMsg.innerHTML = '<i class="bi bi-clock-history me-1" aria-hidden="true"></i>' + text;
                return;
            }
            pdpStockMsg.className = 'small mb-2 pro-pdp-stock-alert d-none';
            pdpStockMsg.innerHTML = '';
        }

        function updateWeightUi(v) {
            if (!pdpWeightVal) return;
            var w = '';
            if (v && v.size && v.size.trim()) {
                var s = v.size.trim();
                var m = s.match(/^(\d+(?:\.\d+)?)\s*(kg|gm|g|ml|l|ltr)$/i);
                w = m ? (m[1] + ' ' + m[2].toLowerCase()) : s;
            } else if (defaultWeight) {
                w = defaultWeight;
            }
            if (w) {
                pdpWeightVal.textContent = w;
                if (pdpWeightRow) pdpWeightRow.classList.remove('d-none');
            } else if (pdpWeightRow) {
                pdpWeightRow.classList.add('d-none');
            }
        }

        function updatePriceUi(v) {
            if (!v) return;
            var eff = Number(v.effectivePrice);
            var comp = v.comparePrice != null ? Number(v.comparePrice) : null;
            var isSale = !!(comp != null && comp > eff);
            if (pdpPriceNow) {
                pdpPriceNow.textContent = '\u20B9' + Math.round(eff).toLocaleString('en-IN');
                pdpPriceNow.classList.add('zm-sale-price-badge');
            }
            if (stickyPrice) {
                stickyPrice.textContent = '\u20B9' + Math.round(eff).toLocaleString('en-IN');
                stickyPrice.classList.add('zm-sale-price-badge');
            }
            if (pdpPriceWas && comp != null && comp > eff) {
                pdpPriceWas.textContent = '\u20B9' + Math.round(comp).toLocaleString('en-IN');
                pdpPriceWas.classList.remove('d-none');
            } else if (pdpPriceWas) {
                pdpPriceWas.classList.add('d-none');
            }
            if (pdpPriceOff) {
                if (comp != null && comp > eff) {
                    var pct = (flashDiscountPercent && Number(flashDiscountPercent) > 0)
                        ? Number(flashDiscountPercent)
                        : Math.round(100 - (eff / comp) * 100);
                    pdpPriceOff.textContent = pct + '% Off';
                    pdpPriceOff.classList.remove('d-none');
                } else {
                    pdpPriceOff.classList.add('d-none');
                }
            }
        }

        function syncQtyCap(v) {
            if (!pdpQty || !v) return;
            var max = v.buyable ? Math.min(10, Math.max(1, parseInt(v.stock, 10) || 0)) : 1;
            pdpQty.max = String(max);
            if (stickyQtyInput) stickyQtyInput.max = String(max);
            var q = parseInt(pdpQty.value, 10) || 1;
            if (q > max) {
                pdpQty.value = String(max);
                if (typeof window.zmShowFlashToast === 'function') {
                    window.zmShowFlashToast('Maximum ' + max + ' units allowed for this product.', 'danger');
                }
            }
            if (stickyQtyInput) stickyQtyInput.value = pdpQty.value;
        }

        function setSelectedVariant(id) {
            if (!variantInput) return;
            variantInput.value = id;
            if (stickyVid) stickyVid.value = id;
            var v = findVariant(id);
            updatePriceUi(v);
            updateWeightUi(v);
            setMainImageFromVariant(v);
            updateStockUi(v);
            syncQtyCap(v);
            document.querySelectorAll('.pro-pdp-size-pill').forEach(function (b) {
                b.classList.toggle('is-active', b.getAttribute('data-variant-id') === String(id));
            });
            var addOk = v && v.buyable;
            ['stickyAddBtn', 'stickyBuyBtn', 'pdpAddCartBtn', 'pdpBuyNowBtn'].forEach(function (id) {
                var el = document.getElementById(id);
                if (el) el.disabled = !addOk;
            });

            // Update wrapper attributes to match selected variant and stock state
            var mainWrapper = document.getElementById('pdpActionButtonsWrapper');
            if (mainWrapper) {
                mainWrapper.setAttribute('data-variant-id', String(id));
                mainWrapper.setAttribute('data-buyable', addOk ? '1' : '0');
            }
            var stickyWrapper = document.getElementById('stickyAddFormContainer');
            if (stickyWrapper) {
                stickyWrapper.setAttribute('data-variant-id', String(id));
                stickyWrapper.setAttribute('data-buyable', addOk ? '1' : '0');
            }

            // Sync selectors state
            if (typeof window.syncCartCTAContainers === 'function' && typeof window.globalCartMap !== 'undefined') {
                window.syncCartCTAContainers(window.globalCartMap);
            }
        }

        function selectedColor() {
            var active = colorGroup && colorGroup.querySelector('.pro-pdp-color-pill.is-active');
            return active ? active.getAttribute('data-color') : '';
        }

        /** Color-only products (e.g. Saree): no size row &mdash; pick variant by selected color. */
        function applyColorOnlySelection() {
            if (!colorGroup || sizeGroup) return;
            var c = selectedColor();
            if (!c) return;
            var match = findVariantByColor(c);
            if (match) setSelectedVariant(match.id);
        }

        function applyColorFilter() {
            if (!sizeGroup || !colorGroup) return;
            var c = selectedColor();

            function parseSizeWeight(sizeStr) {
                if (!sizeStr) return 0;
                var s = String(sizeStr).trim().toLowerCase();
                var m = s.match(/^([\d.]+)\s*(kg|kgs|k\.g\.)\b/);
                if (m) return parseFloat(m[1]) * 1000;
                m = s.match(/^([\d.]+)\s*(g|gm|gms|gram|grams)\b/);
                if (m) return parseFloat(m[1]);
                m = s.match(/^([\d.]+)\s*(l|ltr|litre|liter|litres|liters)\b/);
                if (m) return parseFloat(m[1]) * 1000;
                m = s.match(/^([\d.]+)\s*(ml|millilitre|milliliter)\b/);
                if (m) return parseFloat(m[1]);
                var clothingRanks = {
                    'xs': 10, 's': 20, 'm': 30, 'l': 40, 'xl': 50,
                    '2xl': 60, 'xxl': 60, '3xl': 70, 'xxxl': 70, '4xl': 80, '5xl': 90
                };
                if (clothingRanks[s]) return clothingRanks[s];
                m = s.match(/^([\d.]+)/);
                if (m) return parseFloat(m[1]);
                return 0;
            }

            var visibleMatches = [];
            sizeGroup.querySelectorAll('.pro-pdp-size-pill').forEach(function (btn) {
                var size = btn.getAttribute('data-size') || '';
                var match = findVariantByColorSize(c, size);
                if (match) {
                    btn.classList.remove('d-none');
                    btn.setAttribute('data-variant-id', String(match.id));
                    btn.setAttribute('data-color', match.color || '');
                    var buy = match.buyable;
                    btn.disabled = false;
                    btn.classList.toggle('is-disabled', !buy);
                    if (buy) {
                        btn.removeAttribute('aria-disabled');
                        btn.removeAttribute('title');
                    } else {
                        btn.setAttribute('aria-disabled', 'true');
                        btn.setAttribute('title', msgOut);
                    }
                    visibleMatches.push({
                        id: String(match.id),
                        weight: parseSizeWeight(match.size),
                        buyable: buy,
                        price: parseFloat(match.effectivePrice) || 0
                    });
                } else {
                    btn.classList.add('d-none');
                    btn.disabled = false;
                    btn.classList.add('is-disabled');
                    btn.setAttribute('aria-disabled', 'true');
                    btn.setAttribute('title', msgOut);
                }
            });

            // Sort by weight ascending (unknown size last), then price ascending.
            // Same rule as Product::defaultVariant(): smallest in-stock pack is the default.
            visibleMatches.sort(function (a, b) {
                if (a.weight !== b.weight) {
                    if (a.weight <= 0) return 1;
                    if (b.weight <= 0) return -1;
                    return a.weight - b.weight;
                }
                if (a.price !== b.price) return a.price - b.price;
                return parseInt(a.id, 10) - parseInt(b.id, 10);
            });

            var smallestBuyable = visibleMatches.find(function (m) { return m.buyable; });
            var targetId = smallestBuyable ? smallestBuyable.id : (visibleMatches[0] ? visibleMatches[0].id : null);
            if (targetId) {
                setSelectedVariant(targetId);
            } else {
                var fallback = findVariantByColor(c);
                if (fallback) setSelectedVariant(fallback.id);
            }
        }

        if (colorGroup) {
            colorGroup.querySelectorAll('.pro-pdp-color-pill').forEach(function (pill) {
                pill.addEventListener('click', function () {
                    colorGroup.querySelectorAll('.pro-pdp-color-pill').forEach(function (p) {
                        p.classList.remove('is-active');
                        p.setAttribute('aria-pressed', 'false');
                    });
                    pill.classList.add('is-active');
                    pill.setAttribute('aria-pressed', 'true');
                    var quickImg = swatchImageUrl(pill);
                    if (quickImg && mainImg) mainImg.src = quickImg;
                    if (sizeGroup) applyColorFilter();
                    else applyColorOnlySelection();
                });
            });
        }

        if (variantInput && stickyVid) {
            document.querySelectorAll('.pro-pdp-size-pill').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (btn.disabled || btn.classList.contains('is-disabled') || btn.getAttribute('aria-disabled') === 'true') return;
                    var vid = btn.getAttribute('data-variant-id');
                    if (!vid) return;
                    setSelectedVariant(vid);
                });
            });

            if (colorGroup) {
                if (sizeGroup) applyColorFilter();
                else applyColorOnlySelection();
            } else {
                var id0 = variantInput.value;
                setSelectedVariant(id0);
            }
        }

        if (pdpQty && stickyQtyInput) {
            var handlePdpQtyCheck = function () {
                var val = parseInt(pdpQty.value, 10) || 1;
                var max = parseInt(pdpQty.max, 10) || 10;
                if (val < 1) val = 1;
                if (val >= max) {
                    if (val > max) {
                        val = max;
                        pdpQty.value = String(max);
                    }
                    if (typeof window.zmShowFlashToast === 'function') {
                        window.zmShowFlashToast('Maximum ' + max + ' units allowed for this product.', 'danger');
                    }
                }
                stickyQtyInput.value = String(val);
            };
            pdpQty.addEventListener('input', handlePdpQtyCheck);
            pdpQty.addEventListener('change', handlePdpQtyCheck);

            document.addEventListener('click', function (e) {
                var decBtn = e.target.closest('.js-sticky-qty-dec');
                var incBtn = e.target.closest('.js-sticky-qty-inc');
                if (!decBtn && !incBtn) return;
                var cur = parseInt(stickyQtyInput.value, 10) || 1;
                var max = parseInt(pdpQty.max || stickyQtyInput.max, 10) || 10;
                if (decBtn && cur > 1) {
                    cur -= 1;
                    stickyQtyInput.value = String(cur);
                    pdpQty.value = String(cur);
                } else if (incBtn) {
                    if (cur >= max) {
                        if (typeof window.zmShowFlashToast === 'function') {
                            window.zmShowFlashToast('Maximum ' + max + ' units allowed for this product.', 'danger');
                        }
                        return;
                    }
                    cur += 1;
                    stickyQtyInput.value = String(cur);
                    pdpQty.value = String(cur);
                    if (cur >= max && typeof window.zmShowFlashToast === 'function') {
                        window.zmShowFlashToast('Maximum ' + max + ' units allowed for this product.', 'danger');
                    }
                }
            });
        }

        // Fixed mobile Qty + Add to Cart + Buy Now bar until page scrolls down to #productAddForm's purchase row
        (function initMobileStickyBuy() {
            var stickyBar = document.getElementById('proStickyBuyBar');
            var purchaseRow = document.querySelector('#productAddForm .pro-pdp-purchase-row') || document.getElementById('productAddForm');
            if (!stickyBar || !purchaseRow) return;

            var mqMobile = window.matchMedia('(max-width: 991.98px)');
            var mobileNav = document.getElementById('proMobileNav');
            var rafPending = false;

            function hasBlockingOverlay() {
                return document.body.classList.contains('modal-open')
                    || !!document.querySelector('.offcanvas.show, .offcanvas.showing, .mk-search-screen:not([hidden])');
            }

            function syncStickyVisibility() {
                rafPending = false;
                if (!mqMobile.matches || hasBlockingOverlay()) {
                    stickyBar.classList.remove('is-visible');
                    stickyBar.setAttribute('aria-hidden', 'true');
                    document.body.classList.remove('has-sticky-buy');
                    return;
                }
                var navH = mobileNav ? mobileNav.offsetHeight : 58;
                var triggerBottom = window.innerHeight - navH - 8;
                var rect = purchaseRow.getBoundingClientRect();
                var show = rect.bottom > triggerBottom;
                stickyBar.classList.toggle('is-visible', show);
                stickyBar.setAttribute('aria-hidden', show ? 'false' : 'true');
                document.body.classList.toggle('has-sticky-buy', show);
            }

            function scheduleSync() {
                if (rafPending) return;
                rafPending = true;
                requestAnimationFrame(syncStickyVisibility);
            }

            window.addEventListener('scroll', scheduleSync, { passive: true });
            window.addEventListener('resize', scheduleSync, { passive: true });
            document.addEventListener('shown.bs.offcanvas', scheduleSync);
            document.addEventListener('hidden.bs.offcanvas', scheduleSync);
            document.addEventListener('shown.bs.modal', scheduleSync);
            document.addEventListener('hidden.bs.modal', scheduleSync);
            document.addEventListener('cart:updated', scheduleSync);
            if (typeof mqMobile.addEventListener === 'function') {
                mqMobile.addEventListener('change', scheduleSync);
            }
            syncStickyVisibility();
        })();

        // PDP Product Share Menu (WhatsApp, Facebook, X, Telegram, Email, Copy link, Native Share)
        (function initPdpShare() {
            var shareBtn = document.getElementById('pdpShareBtn');
            var wrap = shareBtn && shareBtn.closest('.pro-pdp-share-wrap');
            if (!shareBtn || !wrap) return;

            var url = shareBtn.getAttribute('data-share-url') || window.location.href;
            var title = shareBtn.getAttribute('data-share-title') || document.title;
            var text = shareBtn.getAttribute('data-share-text') || title;
            var copyBtn = wrap.querySelector('.js-pdp-copy-link');
            var copyLabel = wrap.querySelector('.js-pdp-copy-label');
            var nativeRow = wrap.querySelector('.js-pdp-native-share-row');
            var nativeBtn = wrap.querySelector('.js-pdp-native-share');

            if (nativeRow && nativeBtn && typeof navigator.share === 'function') {
                nativeRow.classList.remove('d-none');
                nativeBtn.addEventListener('click', function () {
                    navigator.share({ title: title, text: text, url: url }).catch(function () {});
                });
            }

            if (copyBtn) {
                copyBtn.addEventListener('click', function () {
                    var copied = false;
                    if (window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(url).catch(function () {});
                        copied = true;
                    }
                    if (!copied) {
                        var ta = document.createElement('textarea');
                        ta.value = url;
                        ta.setAttribute('readonly', '');
                        ta.style.position = 'fixed';
                        ta.style.opacity = '0';
                        document.body.appendChild(ta);
                        ta.select();
                        try { copied = document.execCommand('copy'); } catch (e) {}
                        document.body.removeChild(ta);
                    }
                    if (copyLabel) {
                        var orig = copyLabel.textContent;
                        copyLabel.textContent = @json(__('Link copied!'));
                        setTimeout(function () { copyLabel.textContent = orig; }, 1800);
                    }
                    if (typeof window.zmShowFlashToast === 'function') {
                        window.zmShowFlashToast(@json(__('Product link copied!')), 'success');
                    }
                });
            }
        })();
    })();
    </script>
    <script>
    (function () {
        var ratingInput = document.getElementById('pdpReviewRatingInput');
        var stars = document.querySelectorAll('.pdp-review-star');
        var container = document.getElementById('pdpReviewStars');
        var ratingLabel = document.getElementById('pdpRatingLabel');
        if (!ratingInput || !stars.length) return;

        var selectedRating = parseInt(ratingInput.value) || 5;

        var ratingLabels = {
            1: { text: '★☆☆☆☆ Poor', bg: '#fee2e2', color: '#b91c1c' },
            2: { text: '★★☆☆☆ Fair', bg: '#ffedd5', color: '#c2410c' },
            3: { text: '★★★☆☆ Good', bg: '#fef9c3', color: '#a16207' },
            4: { text: '★★★★☆ Very Good', bg: '#e8f5e9', color: '#2e7d32' },
            5: { text: '★★★★★ Excellent', bg: '#e8f5e9', color: '#2e7d32' }
        };

        function updateStars(rating) {
            stars.forEach(function (star) {
                var val = parseInt(star.getAttribute('data-value'));
                if (val <= rating) {
                    star.classList.remove('bi-star');
                    star.classList.add('bi-star-fill');
                    star.style.color = '#f59e0b';
                } else {
                    star.classList.remove('bi-star-fill');
                    star.classList.add('bi-star');
                    star.style.color = '#cbd5e1';
                }
            });
            if (ratingLabel && ratingLabels[rating]) {
                ratingLabel.textContent = ratingLabels[rating].text;
                ratingLabel.style.backgroundColor = ratingLabels[rating].bg;
                ratingLabel.style.color = ratingLabels[rating].color;
            }
        }

        stars.forEach(function (star) {
            star.addEventListener('click', function () {
                var val = parseInt(star.getAttribute('data-value'));
                selectedRating = val;
                ratingInput.value = val;
                updateStars(val);
            });

            star.addEventListener('mouseenter', function () {
                var val = parseInt(star.getAttribute('data-value'));
                updateStars(val);
            });
        });

        if (container) {
            container.addEventListener('mouseleave', function () {
                updateStars(selectedRating);
            });
        }

        // Initial setup
        updateStars(selectedRating);
    })();
    </script>
    <script>
    (function () {
        var links = document.querySelectorAll('.js-pdp-reviews-link');
        var tabBtn = document.getElementById('pdp-tab-rev-btn');
        var tabs = document.getElementById('pdpDetailTabs');
        if (!links.length || !tabBtn || !tabs) return;

        function headerOffset() {
            var header = document.querySelector('.cb-header--myntra');
            return (header && window.matchMedia('(min-width: 992px)').matches) ? header.offsetHeight + 12 : 16;
        }

        function openReviews() {
            if (window.bootstrap && bootstrap.Tab) {
                bootstrap.Tab.getOrCreateInstance(tabBtn).show();
            } else {
                tabBtn.click();
            }
            window.setTimeout(function () {
                var top = tabs.getBoundingClientRect().top + window.pageYOffset - headerOffset();
                window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
            }, 60);
        }

        links.forEach(function (link) {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                openReviews();
            });
        });
    })();
    </script>
    @if(!empty($recentPurchaseFeed))
    <script>
    (function () {
        var feed = @json($recentPurchaseFeed);
        var toast = document.getElementById('proRecentPurchaseToast');
        if (!toast || !feed || !feed.length) return;

        var storageKey = 'pro_recent_purchase_toast_dismiss_v3';
        if (sessionStorage.getItem(storageKey) === '1') return;

        var link = toast.querySelector('.pro-recent-toast__link');
        var img = toast.querySelector('.pro-recent-toast__img');
        var nameEl = toast.querySelector('.pro-recent-toast__name');
        var agoEl = toast.querySelector('.pro-recent-toast__ago');
        var closeBtn = toast.querySelector('.pro-recent-toast__close');
        var idx = 0;
        var closeAfterTimer;
        var nextTickTimer;
        var hideTimer;
        var VISIBLE_MS = 5000;
        var INTERVAL_MS = 60000;

        function showEntry(i) {
            var e = feed[i];
            if (!e) return;
            link.href = e.url || '#';
            img.src = e.image || '';
            img.alt = e.name || '';
            nameEl.textContent = e.name || '';
            agoEl.textContent = e.ago || '';
        }

        function openToast() {
            toast.style.display = 'block';
            toast.setAttribute('aria-hidden', 'false');
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    toast.classList.add('is-visible');
                });
            });
        }

        function closeToast() {
            toast.classList.remove('is-visible');
            clearTimeout(hideTimer);
            hideTimer = setTimeout(function () {
                toast.style.display = 'none';
                toast.setAttribute('aria-hidden', 'true');
            }, 340);
        }

        function tick() {
            showEntry(idx % feed.length);
            idx += 1;
            openToast();
            clearTimeout(closeAfterTimer);
            closeAfterTimer = setTimeout(function () {
                closeToast();
                clearTimeout(nextTickTimer);
                nextTickTimer = setTimeout(tick, INTERVAL_MS);
            }, VISIBLE_MS);
        }

        closeBtn.addEventListener('click', function () {
            clearTimeout(closeAfterTimer);
            clearTimeout(nextTickTimer);
            clearTimeout(hideTimer);
            sessionStorage.setItem(storageKey, '1');
            toast.classList.remove('is-visible');
            toast.style.display = 'none';
            toast.setAttribute('aria-hidden', 'true');
        });

        setTimeout(tick, 2000);
    })();
    </script>
    @endif
    @if($related->isNotEmpty())
    <script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
    <script>
    (function () {
        if (typeof Swiper === 'undefined') return;
        function swiperOptions(el) {
            return {
                slidesPerView: 'auto',
                spaceBetween: 12,
                watchOverflow: true,
                observer: true,
                observeParents: true,
                observeSlideChildren: true,
                watchSlidesProgress: true,
                resizeObserver: true,
                centeredSlides: false,
                roundLengths: false,
                navigation: {
                    nextEl: el.querySelector('.swiper-button-next'),
                    prevEl: el.querySelector('.swiper-button-prev'),
                },
                breakpoints: {
                    620: { slidesPerView: 'auto', spaceBetween: 16 },
                    768: { slidesPerView: 'auto', spaceBetween: 16 },
                    992: { slidesPerView: 'auto', spaceBetween: 16 },
                },
            };
        }
        function mountPdpRelated() {
            var el = document.getElementById('proPdpRelatedSwiper');
            if (!el || el.querySelectorAll('.swiper-slide').length === 0) return;
            if (el.dataset.swiperReady === '1') {
                if (el.swiper) {
                    requestAnimationFrame(function () {
                        el.swiper.update();
                        if (el.swiper.navigation && el.swiper.navigation.update) el.swiper.navigation.update();
                    });
                }
                return;
            }
            el.dataset.swiperReady = '1';
            new Swiper(el, swiperOptions(el));
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', mountPdpRelated);
        } else {
            mountPdpRelated();
        }
    })();
    </script>
    @endif
    @endpush
@endsection

@if(!empty($recentPurchaseFeed))
@push('body_end')
<div id="proRecentPurchaseToast" class="pro-recent-toast" role="status" aria-live="polite" aria-atomic="true" aria-hidden="true" data-pro-recent-toast>
    <button type="button" class="pro-recent-toast__close" aria-label="{{ __('Close') }}">&times;</button>
    <a href="#" class="pro-recent-toast__link text-decoration-none text-reset">
        <span class="pro-recent-toast__img-wrap flex-shrink-0">
            <img src="" alt="" class="pro-recent-toast__img" width="56" height="56" loading="lazy">
        </span>
        <span class="pro-recent-toast__body">
            <span class="pro-recent-toast__head d-block">{{ __('Someone recently purchased') }}</span>
            <span class="pro-recent-toast__name"></span>
            <span class="pro-recent-toast__ago d-block"></span>
        </span>
    </a>
</div>
@endpush
@endif
