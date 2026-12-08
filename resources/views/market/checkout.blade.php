@extends('layouts.market')

@section('title', __('Checkout'))

@push('breadcrumb')
    @include('market.partials.breadcrumbs', [
        'title' => __('Checkout'),
        'items' => [
            ['label' => __('Cart'), 'url' => route('cart.index')],
            ['label' => __('Checkout')],
        ],
    ])
@endpush

@section('content')
<style>
.pro-custom-dropdown {
    position: relative;
    width: 100%;
}
.pro-custom-dropdown .pro-checkout-input {
    width: 80% !important;
    display: flex;
    align-items: center;
    justify-content: space-between;
    cursor: pointer;
    background-color: #ffffff;
    border: 1px solid var(--pro-checkout-border, #cbd5e1);
    border-radius: 8px;
    padding: 0.55rem 0.75rem;
    font-size: 0.875rem;
    color: #334155;
    transition: all 0.15s ease-in-out;
}
.pro-custom-dropdown .pro-checkout-input:hover {
    border-color: #94a3b8;
}
.pro-custom-dropdown .pro-checkout-input:focus,
.pro-custom-dropdown.is-open .pro-checkout-input {
    outline: none;
    border-color: var(--pro-checkout-accent, #ea580c);
    box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.15);
}
.pro-custom-dropdown .bi-chevron-down {
    transition: transform 0.2s ease;
}
.pro-custom-dropdown.is-open .bi-chevron-down {
    transform: rotate(180deg);
}
.pro-custom-dropdown__menu {
    position: absolute;
    top: 100%;
    left: 0;
    width: 80%;
    z-index: 1050;
    max-height: 220px;
    overflow-y: auto;
    background: #ffffff;
    border: 1px solid var(--pro-checkout-border, #cbd5e1);
    border-radius: 8px;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
    margin-top: 4px;
    padding: 4px 0;
}
.pro-custom-dropdown__menu::-webkit-scrollbar {
    width: 6px;
}
.pro-custom-dropdown__menu::-webkit-scrollbar-track {
    background: #f1f5f9;
}
.pro-custom-dropdown__menu::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 3px;
}
.pro-custom-dropdown__menu::-webkit-scrollbar-thumb:hover {
    background: #94a3b8;
}
.pro-custom-dropdown__menu button {
    display: block;
    width: 100%;
    padding: 0.55rem 1rem;
    font-size: 0.875rem;
    color: #475569;
    text-align: left;
    border: none;
    background: transparent;
    transition: all 0.15s ease;
    cursor: pointer;
}
.pro-custom-dropdown__menu button:hover {
    background-color: #f1f5f9 !important;
    color: var(--pro-checkout-accent, #ea580c) !important;
    padding-left: 1.25rem;
}
.pro-custom-dropdown__menu button.active {
    background-color: #f8fafc !important;
    font-weight: 600;
    color: var(--pro-checkout-accent, #ea580c) !important;
}
</style>
@php
    $taxDisplay = (float) ($taxAmount ?? 0);
    $couponDiscount = (float) ($couponDiscount ?? 0);
    $spendDiscount = (float) ($spendDiscount ?? 0);
    $offerDiscountTotal = (float) ($offerDiscountTotal ?? ($couponDiscount + $spendDiscount));
    $shippingDisplay = (float) ($shippingCharge ?? 0);
    $shippingOriginal = (float) ($shippingOriginal ?? $shippingDisplay);
    $shippingDiscountPercent = (float) ($shippingDiscountPercent ?? 0);
    $shippingDiscountAmount = (float) ($shippingDiscountAmount ?? 0);
    $estTotal = max(0, $subtotal + $shippingDisplay - $offerDiscountTotal);
    $hasAppliedCoupon = $couponDiscount > 0 && ! empty($appliedCouponCode);
    $showNewAddressForm = true;
@endphp
<div class="pro-checkout">

    <form method="post" action="{{ route('checkout.store') }}" class="pro-checkout__form" id="checkoutMainForm" data-pincode-ok="0" novalidate>
        @csrf
        <div class="row g-4 align-items-start">
            <div class="col-lg-7">
                {{-- Shipping Address --}}
                <div class="pro-checkout-card mb-4">
                    <div class="pro-checkout-card__head">
                        <h2 class="pro-checkout-card__title mb-0">{{ __('Shipping Address') }}</h2>
                        @if($addresses->isNotEmpty())
                            <button type="button" class="pro-checkout-link border-0 bg-transparent p-0" id="checkoutAddNewAddress">{{ __('+ Add New') }}</button>
                        @endif
                    </div>

                    @if($addresses->isNotEmpty())
                        @php
                            $selectedAddressId = old('address_id', null);
                            if ($selectedAddressId === null) {
                                $pick = $addresses->firstWhere('is_default') ?? $addresses->first();
                                $selectedAddressId = $pick ? (string) $pick->id : '';
                            } else {
                                $selectedAddressId = (string) $selectedAddressId;
                            }
                            $showNewAddressForm = $selectedAddressId === ''
                                || $errors->hasAny(['name', 'phone', 'line1', 'city', 'state', 'pincode']);
                        @endphp
                        <div class="row g-3 pro-checkout-address-grid">
                            @foreach($addresses as $a)
                                <div class="col-md-6">
                                    <label class="pro-checkout-address-tile">
                                        <input type="radio" name="address_id" value="{{ $a->id }}" class="pro-checkout-address-tile__input"
                                            data-pincode="{{ $a->pincode }}"
                                            @if($selectedAddressId === (string) $a->id) checked @endif>
                                        <span class="pro-checkout-address-tile__box">
                                            <span class="pro-checkout-radio" aria-hidden="true"></span>
                                            <span class="pro-checkout-address-tile__body">
                                                <span class="pro-checkout-address-tile__label">{{ $a->label ?: __('Saved address') }}</span>
                                                <span class="pro-checkout-address-tile__line"><span class="text-muted">{{ __('Address') }}</span> {{ $a->line1 }}{{ $a->line2 ? ', '.$a->line2 : '' }}</span>
                                                <span class="pro-checkout-address-tile__line"><span class="text-muted">{{ __('Pin Code') }}</span> {{ $a->pincode }}</span>
                                                <span class="pro-checkout-address-tile__line"><span class="text-muted">{{ __('Phone') }}</span> {{ $a->phone ?: '—' }}</span>
                                            </span>
                                        </span>
                                    </label>
                                </div>
                            @endforeach
                            <input type="radio" name="address_id" value="" class="pro-checkout-address-tile__input visually-hidden" id="checkoutAddressNew"
                                @if($selectedAddressId === '') checked @endif tabindex="-1" aria-hidden="true">
                        </div>
                        <p id="checkoutSavedDeliveryStatus" class="small mt-3 mb-0" aria-live="polite" hidden></p>
                    @endif

                    <div id="pro-checkout-new-address" class="pro-checkout-new-address @if($addresses->isNotEmpty()) mt-4 pt-4 border-top border-light-subtle @endif @if($addresses->isNotEmpty() && ! $showNewAddressForm) d-none @endif" @if($addresses->isNotEmpty() && ! $showNewAddressForm) hidden @endif>
                        @if($addresses->isNotEmpty())
                            <p class="small text-muted mb-3">{{ __('Fill below only if you are not using a saved address above.') }}</p>
                        @endif
                        <div class="row g-3">
                            @guest
                                <div class="col-12">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <label class="pro-checkout-field-label mb-0" for="checkoutEmailInput">{{ __('Email address') }} <span class="text-danger">*</span></label>
                                        <span class="pro-checkout-login-prompt">
                                            <span class="small text-muted">{{ __('Already have an account?') }}</span>
                                            <a href="{{ route('login') }}" class="pro-checkout-login-btn">
                                                <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>{{ __('Log in') }}
                                            </a>
                                        </span>
                                    </div>
                                    <input type="email" class="pro-checkout-input w-100 js-checkout-email-field" name="email" id="checkoutEmailInput" required placeholder="{{ __('Email address for order confirmation & tracking') }}" value="{{ old('email') }}">
                                    <div class="js-email-validation-error text-danger small mt-1" @if(!$errors->has('email')) style="display:none;" @endif>@error('email'){{ $message }}@enderror</div>
                                </div>
                            @else
                                <input type="hidden" name="email" id="checkoutEmailInput" value="{{ auth()->user()->email }}">
                            @endguest
                            <div class="col-md-6">
                                <label class="pro-checkout-field-label" for="checkoutNameInput">{{ __('Full name') }} <span class="text-danger">*</span></label>
                                <input class="pro-checkout-input js-checkout-name-field w-100" name="name" id="checkoutNameInput" placeholder="{{ __('Full name') }}" value="{{ old('name', auth()->user()?->name) }}">
                                <div class="js-name-validation-error text-danger small mt-1" style="display:none;"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="pro-checkout-field-label" for="checkoutPhoneInput">{{ __('Mobile number') }} <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-muted fw-semibold border-end-0" style="font-size: 14px;">+91</span>
                                    <input type="tel" inputmode="numeric" maxlength="10" class="pro-checkout-input form-control border-start-0 js-checkout-phone-field" name="phone" id="checkoutPhoneInput" required placeholder="{{ __('10-digit mobile number') }}" value="{{ old('phone', auth()->user()?->phone) }}">
                                </div>
                                <div class="js-phone-validation-error text-danger small mt-1" style="display:none;"></div>
                            </div>
                            <div class="col-12">
                                <label class="pro-checkout-field-label">{{ __('Address line 1') }} <span class="text-danger">*</span></label>
                                <input class="pro-checkout-input js-checkout-line1-field w-100" name="line1" placeholder="{{ __('Street, building, house/flat no.') }}" value="{{ old('line1') }}">
                                <div class="js-line1-validation-error text-danger small mt-1" style="display:none;"></div>
                            </div>
                            <div class="col-12">
                                <label class="pro-checkout-field-label">{{ __('Line 2') }} <span class="text-muted fw-normal">({{ __('optional') }})</span></label>
                                <input class="pro-checkout-input w-100" name="line2" placeholder="{{ __('Apartment, suite, landmark') }}" value="{{ old('line2') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="pro-checkout-field-label" for="checkoutPincodeInput">{{ __('Pincode') }} <span class="text-danger">*</span></label>
                                <div class="position-relative">
                                    <input class="pro-checkout-input js-checkout-pincode-field w-100" name="pincode" id="checkoutPincodeInput" placeholder="{{ __('6-digit Pincode') }}" value="{{ old('pincode') }}" inputmode="numeric" maxlength="6" required autocomplete="postal-code">
                                    <div class="spinner-border spinner-border-sm text-primary position-absolute end-0 top-50 translate-middle-y me-3 d-none js-pincode-spinner" role="status">
                                        <span class="visually-hidden">Loading...</span>
                                    </div>
                                </div>
                                <p id="checkoutPincodeStatus" class="small mt-1 mb-0 js-pincode-validation-msg" aria-live="polite" hidden></p>
                            </div>
                            <div class="col-md-4">
                                <label class="pro-checkout-field-label" for="checkoutCityInput">{{ __('City') }} <span class="text-danger">*</span></label>
                                <input class="pro-checkout-input js-checkout-city-field w-100" name="city" id="checkoutCityInput" placeholder="{{ __('City') }}" value="{{ old('city') }}" readonly style="background-color: #f8fafc; cursor: not-allowed;">
                            </div>
                            <div class="col-md-4">
                                <label class="pro-checkout-field-label" for="checkoutStateInput">{{ __('State') }} <span class="text-danger">*</span></label>
                                <input class="pro-checkout-input js-checkout-state-field w-100" name="state" id="checkoutStateInput" placeholder="{{ __('State') }}" value="{{ old('state') }}" readonly style="background-color: #f8fafc; cursor: not-allowed;">
                            </div>
                        </div>
                    </div>
                    @if($addresses->isNotEmpty())
                    <script>
                    (function () {
                        var addNewBtn = document.getElementById('checkoutAddNewAddress');
                        var newAddressForm = document.getElementById('pro-checkout-new-address');
                        var addressRadios = document.querySelectorAll('#checkoutMainForm input[name="address_id"]');
                        var syncing = false;

                        if (!addNewBtn || !newAddressForm || !addressRadios.length) {
                            return;
                        }

                        function showNewAddressForm() {
                            newAddressForm.classList.remove('d-none');
                            newAddressForm.removeAttribute('hidden');
                            newAddressForm.style.display = '';
                        }

                        function hideNewAddressForm() {
                            newAddressForm.classList.add('d-none');
                            newAddressForm.setAttribute('hidden', 'hidden');
                        }

                        function syncNewAddressForm() {
                            if (syncing) {
                                return;
                            }
                            var selected = document.querySelector('#checkoutMainForm input[name="address_id"]:checked');
                            if (selected && selected.value === '') {
                                showNewAddressForm();
                            } else {
                                hideNewAddressForm();
                            }
                        }

                        addNewBtn.addEventListener('click', function () {
                            syncing = true;
                            addressRadios.forEach(function (radio) {
                                radio.checked = radio.value === '';
                            });
                            syncing = false;
                            showNewAddressForm();
                            var newAddressRadio = document.getElementById('checkoutAddressNew');
                            if (newAddressRadio) {
                                newAddressRadio.dispatchEvent(new Event('change', { bubbles: true }));
                            }
                            newAddressForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
                            var firstField = newAddressForm.querySelector('input[name="name"], input[name="phone"], input[name="line1"]');
                            if (firstField) {
                                firstField.focus();
                            }
                        });

                        addressRadios.forEach(function (radio) {
                            radio.addEventListener('change', syncNewAddressForm);
                        });
                    })();
                    </script>
                    @endif

                </div>

                {{-- Payment: Razorpay only --}}
                <input type="hidden" name="payment_method" value="razorpay">
            </div>

            <div class="col-lg-5">
                <div class="pro-checkout-card pro-checkout-card--sticky mb-4">
                    <div id="checkoutSpendOfferWrap" class="js-spend-offer-wrap" @if(empty($spendOffer['enabled']) || empty($spendOffer['tiers'])) style="display:none;" @endif>
                        @include('market.partials.cart-spend-progress', ['spendOffer' => $spendOffer ?? []])
                    </div>
                    <h2 class="pro-checkout-card__title mb-1">{{ __('Summary order') }}</h2>
                    <p class="small text-muted mb-4">{{ __('Review items before placing your order.') }}</p>

                    <ul class="pro-checkout-lines list-unstyled mb-0" id="checkoutOrderLines">
                        @foreach($items as $item)
                            @php
                                $v = $item->variant;
                                $p = $v->product;
                                $unit = $v->effectivePrice();
                                $line = $unit * $item->qty;
                                $cartImg = $v->variantImageUrl() ?? \App\Models\Product::publicImageUrl($p->images->first()?->path) ?? $p->namedPlaceholderUrl();
                                $stock = max(0, (int) ($v->stock_qty ?? 10));
                                $maxAllowed = min(10, $stock);
                                $isMaxed = $item->qty >= $maxAllowed;
                                $compareUnit = ($p->flashSale && (float) $v->unitPrice() > $unit)
                                    ? (float) $v->unitPrice()
                                    : null;
                                $offerPct = (float) (($spendOffer['discount_percent'] ?? 0));
                                $unitDisp = (int) round($unit);
                                $offerUnit = $offerPct > 0 ? (int) round($unit * (1 - $offerPct / 100)) : $unitDisp;
                                $offerLine = $offerUnit * (int) $item->qty;
                                $lineDisp = $unitDisp * (int) $item->qty;
                                $offerSave = max(0, $lineDisp - $offerLine);
                            @endphp
                            <li class="pro-checkout-line js-checkout-item-line"
                                data-cart-id="{{ $item->id }}"
                                data-item-id="{{ $item->id }}"
                                data-variant-id="{{ $v->id }}"
                                data-unit-price="{{ $unit }}"
                                data-stock="{{ $stock }}"
                                data-max="{{ $maxAllowed }}">
                                <a href="{{ route('product.show', $p) }}" class="pro-cart-item-img-wrap flex-shrink-0">
                                    <img src="{{ $cartImg }}" alt="{{ $p->name }}" width="72" height="72" loading="lazy" decoding="async">
                                </a>
                                <div class="pro-checkout-line__mid">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <a href="{{ route('product.show', $p) }}" class="pro-checkout-line__name text-decoration-none">{{ $p->name }}</a>
                                        <button type="button" class="btn btn-link p-0 border-0 js-checkout-remove-btn" title="{{ __('Remove item') }}" aria-label="{{ __('Remove item') }}">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    </div>
                                    @if($v->label() !== 'Default')
                                        <div class="mt-1">
                                            <span class="pro-cart-item-variant">{{ $v->label() }}</span>
                                        </div>
                                    @endif
                                    <div class="pro-checkout-line__footer">
                                        <div class="pro-drawer-qty-container pro-checkout-qty-container">
                                            <button type="button" class="btn p-0 border-0 js-checkout-qty-minus" style="visibility: {{ $item->qty < 2 ? 'hidden' : 'visible' }};" title="{{ __('Decrease quantity') }}" aria-label="{{ __('Decrease quantity') }}">
                                                <i class="bi bi-dash"></i>
                                            </button>
                                            <span class="js-checkout-qty-val js-checkout-line-qty">{{ $item->qty }}</span>
                                            <button type="button" class="btn p-0 border-0 js-checkout-qty-plus"
                                                @if($isMaxed) aria-disabled="true" style="opacity: 0.35; cursor: not-allowed;" @endif
                                                title="{{ __('Increase quantity') }}" aria-label="{{ __('Increase quantity') }}">
                                                <i class="bi bi-plus"></i>
                                            </button>
                                        </div>
                                        <div class="pro-checkout-line__price-wrap">
                                            @if($compareUnit)
                                                <span class="text-muted text-decoration-line-through pro-checkout-line__compare js-checkout-line-compare" data-compare-unit="{{ $compareUnit }}">₹{{ number_format($compareUnit * $item->qty, 0) }}</span>
                                            @endif
                                            <span class="text-muted text-decoration-line-through small js-offer-line-compare" @if($offerPct <= 0) hidden @endif>₹{{ number_format($lineDisp, 0) }}</span>
                                            <span class="pro-checkout-line__price js-checkout-line-price zm-sale-price-badge">₹{{ number_format($offerLine, 0) }}</span>
                                            <div class="pro-offer-unit js-offer-unit-wrap">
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
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="pro-checkout-card">
                    <h3 class="pro-checkout-card__subtitle mb-3">{{ __('Billing summary') }}</h3>

                    <div class="pro-checkout-promo">
                        <div class="pro-checkout-promo__head">
                            <span>{{ __('Promo code') }}</span>
                            @if($promoCoupons->isNotEmpty())
                                <span class="pro-checkout-promo__hint">{{ __('Tap a code to apply') }}</span>
                            @endif
                        </div>
                        @if($promoCoupons->isNotEmpty())
                            <div class="pro-checkout-promo__chips">
                                @foreach($promoCoupons as $c)
                                    @php
                                        $chipMin = (float) ($c->min_cart ?? 0);
                                        $chipDeal = $c->type === 'percent'
                                            ? rtrim(rtrim(number_format((float) $c->value, 2), '0'), '.').'% '.__('off')
                                            : '₹'.number_format((float) $c->value, 0).' '.__('off');
                                    @endphp
                                    <button type="button" class="pro-checkout-promo-chip js-pick-coupon{{ strcasecmp((string) ($appliedCouponCode ?? ''), (string) $c->code) === 0 ? ' is-applied' : '' }}" data-code="{{ $c->code }}">
                                        <span class="pro-checkout-promo-chip__code">{{ $c->code }}</span>
                                        <span class="pro-checkout-promo-chip__deal">{{ $chipDeal }}</span>
                                        @if($chipMin > 0)
                                            <span class="pro-checkout-promo-chip__min">{{ __('Min ₹:amount', ['amount' => number_format($chipMin, 0)]) }}</span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        @endif
                        <div class="pro-checkout-coupon-row">
                            <input type="text" name="coupon_code" id="checkoutCouponInput" class="pro-checkout-input pro-checkout-coupon-row__input" placeholder="{{ __('Enter code') }}" value="{{ old('coupon_code', $appliedCouponCode ?? '') }}" autocomplete="off" spellcheck="false">
                            <button type="button" class="btn btn-outline-primary pro-checkout-coupon-row__btn js-checkout-apply-coupon{{ $hasAppliedCoupon ? ' d-none' : '' }}" id="checkoutApplyCoupon" @if($hasAppliedCoupon) hidden @endif>{{ __('Apply') }}</button>
                            <button type="button" class="btn btn-outline-danger pro-checkout-coupon-row__btn js-checkout-remove-coupon{{ $hasAppliedCoupon ? '' : ' d-none' }}" id="checkoutRemoveCoupon" @unless($hasAppliedCoupon) hidden @endunless>{{ __('Remove') }}</button>
                        </div>
                        <p id="checkoutCouponMsg" class="pro-checkout-promo__msg {{ $errors->has('coupon_code') ? 'text-danger' : ($appliedCouponCode ? 'text-success' : 'text-muted') }}" @if(! $errors->has('coupon_code') && ! $appliedCouponCode) hidden @endif>
                            @if($errors->has('coupon_code'))
                                {{ $errors->first('coupon_code') }}
                            @elseif($appliedCouponCode)
                                {{ __('Coupon :code applied.', ['code' => $appliedCouponCode]) }}
                            @endif
                        </p>
                    </div>

                    <div class="pro-checkout-totals" id="checkoutTotals"
                         data-subtotal="{{ $subtotal }}"
                         data-shipping="{{ $shippingDisplay }}"
                         data-tax="{{ $taxDisplay }}"
                         data-spend="{{ $spendDiscount }}"
                         data-validate-url="{{ $validateCouponPath ?? parse_url(url('/checkout/validate-coupon'), PHP_URL_PATH) }}"
                         data-remove-url="{{ $removeCouponPath ?? parse_url(url('/checkout/remove-coupon'), PHP_URL_PATH) }}"
                         data-quote-url="{{ $quoteShippingPath ?? parse_url(url('/checkout/quote-shipping'), PHP_URL_PATH) }}">
                        <div class="pro-checkout-totals__row">
                            <span>{{ __('Sub total') }}</span>
                            <span class="pro-checkout-accent-text" id="checkoutSubtotal">₹{{ number_format($subtotal, 0) }}</span>
                        </div>
                        <div class="pro-checkout-totals__row">
                            <span>{{ __('Shipping') }}</span>
                            <span class="pro-checkout-accent-text" id="checkoutShipping">
                                @if($isFreeShipping ?? $shippingDisplay <= 0)
                                    {{ __('FREE') }}
                                @else
                                    ₹{{ number_format($shippingDisplay, 0) }}
                                @endif
                            </span>
                        </div>
                        <!-- <div class="small text-muted mb-2" id="checkoutShippingHint" @if(($cartWeightGrams ?? 0) <= 0) hidden @endif>
                            {{ __('Cart weight :grams g · charged per 500 g slab for your pincode.', ['grams' => (int) round($cartWeightGrams ?? 0)]) }}
                        </div> -->
                        <div class="pro-checkout-totals__row @if($spendDiscount <= 0) d-none @endif" id="checkoutSpendRow" @if($spendDiscount <= 0) hidden @endif>
                            <span>{{ __('Cart offer') }}</span>
                            <span class="pro-checkout-accent-text text-success" id="checkoutSpendDiscount">-₹{{ number_format($spendDiscount, 0) }}</span>
                        </div>
                        <div class="pro-checkout-totals__row" id="checkoutDiscountRow" @if($couponDiscount <= 0) style="display:none;" @endif>
                            <span>{{ __('Coupon discount') }}</span>
                            <span class="pro-checkout-accent-text text-success" id="checkoutDiscount">-₹{{ number_format($couponDiscount, 0) }}</span>
                        </div>
                        <div class="pro-checkout-totals__row pro-checkout-totals__row--total">
                            <span>{{ __('Total') }}</span>
                            <span class="pro-checkout-accent-text pro-checkout-accent-text--lg" id="checkoutTotal">₹{{ number_format($estTotal, 0) }}</span>
                        </div>
                    </div>

                    <button type="submit" class="pro-checkout-place-btn mt-4" id="checkoutPlaceBtn" disabled>{{ __('Place order') }}</button>
                </div>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var MSG_EMPTY = @json(__('Please enter a coupon code.'));
    var MSG_INVALID = @json(__('Invalid coupon.'));
    var MSG_ERROR = @json(__('Could not validate coupon. Try again.'));
    var MSG_COPIED = @json(__('Copied!'));
    var MSG_FILLED = @json(__('Code filled'));
    var MSG_REMOVED = @json(__('Coupon removed.'));
    var MSG_HELP = @json(__('Click Apply to see your discount.'));
    var LABEL_FREE = @json(__('FREE'));

    function copyText(str) {
        if (!str) {
            return false;
        }
        var ta = document.createElement('textarea');
        ta.value = str;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.top = '0';
        ta.style.left = '0';
        ta.style.width = '2em';
        ta.style.height = '2em';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        var ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (e) {}
        document.body.removeChild(ta);
        if (!ok && window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(str).catch(function () {});
        }
        return ok;
    }

    var applyBtn = document.getElementById('checkoutApplyCoupon');
    var removeBtn = document.getElementById('checkoutRemoveCoupon');
    var couponInput = document.getElementById('checkoutCouponInput');
    var couponMsg = document.getElementById('checkoutCouponMsg');
    var totalsEl = document.getElementById('checkoutTotals');
    var discountRow = document.getElementById('checkoutDiscountRow');
    var discountEl = document.getElementById('checkoutDiscount');
    var totalEl = document.getElementById('checkoutTotal');
    var shippingEl = document.getElementById('checkoutShipping');
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var csrfInput = document.querySelector('#checkoutMainForm input[name="_token"]');
    var csrfToken = (csrfMeta && csrfMeta.getAttribute('content')) || (csrfInput && csrfInput.value) || '';
    var validateUrl = totalsEl ? totalsEl.getAttribute('data-validate-url') : '';
    var removeUrl = totalsEl ? totalsEl.getAttribute('data-remove-url') : '';
    var quoteUrl = totalsEl ? totalsEl.getAttribute('data-quote-url') : '';
    var couponApplied = @json($hasAppliedCoupon);
    var shippingQuoteRequest = 0;

    if (!applyBtn || !couponInput || !couponMsg || !totalsEl || !totalEl || !validateUrl || !csrfToken) {
        return;
    }

    function setCouponApplied(applied) {
        couponApplied = !!applied;
        if (couponApplied) {
            if (applyBtn) {
                applyBtn.hidden = true;
                applyBtn.classList.add('d-none');
            }
            if (removeBtn) {
                removeBtn.hidden = false;
                removeBtn.classList.remove('d-none');
            }
        } else {
            if (applyBtn) {
                applyBtn.hidden = false;
                applyBtn.classList.remove('d-none');
            }
            if (removeBtn) {
                removeBtn.hidden = true;
                removeBtn.classList.add('d-none');
            }
        }
    }

    setCouponApplied(couponApplied);

    function formatMoney(n) {
        return '₹' + Math.round(Number(n) || 0).toLocaleString('en-IN');
    }

    function setCouponMsg(text, kind) {
        if (!couponMsg) return;
        couponMsg.hidden = !text;
        couponMsg.textContent = text || '';
        couponMsg.className = 'pro-checkout-promo__msg' + (kind ? ' text-' + kind : '');
    }

    function updateShippingDisplay(charge, label) {
        if (!shippingEl) {
            return;
        }
        var ship = parseFloat(charge);
        if (!isNaN(ship)) {
            totalsEl.setAttribute('data-shipping', String(ship));
        }
        if (label) {
            shippingEl.textContent = label;
        } else if (!isNaN(ship)) {
            shippingEl.textContent = ship <= 0 ? LABEL_FREE : formatMoney(ship);
        }
    }

    function updateTotals(discount, taxOverride, shippingOverride, shippingLabel, spendDiscount, spendOffer) {
        var sub = parseFloat(totalsEl.getAttribute('data-subtotal')) || 0;
        if (shippingOverride !== undefined) {
            updateShippingDisplay(shippingOverride, shippingLabel);
        }
        var ship = parseFloat(totalsEl.getAttribute('data-shipping')) || 0;
        var tax = taxOverride !== undefined ? parseFloat(taxOverride) : (parseFloat(totalsEl.getAttribute('data-tax')) || 0);
        var disc = parseFloat(discount) || 0;
        var spend = spendDiscount !== undefined ? parseFloat(spendDiscount) : (parseFloat(totalsEl.getAttribute('data-spend')) || 0);
        if (!isNaN(spend)) {
            totalsEl.setAttribute('data-spend', String(spend));
        }
        var total = Math.max(0, sub + ship - disc - (parseFloat(totalsEl.getAttribute('data-spend')) || 0));
        var taxEl = document.getElementById('checkoutTax');
        if (taxEl) {
            taxEl.textContent = formatMoney(tax);
        }
        var spendRow = document.getElementById('checkoutSpendRow');
        var spendEl = document.getElementById('checkoutSpendDiscount');
        var spendAmt = parseFloat(totalsEl.getAttribute('data-spend')) || 0;
        if (spendRow && spendEl) {
            spendEl.textContent = '-' + formatMoney(spendAmt);
            if (spendOffer !== undefined) {
                var offerOn = !!(spendOffer && spendOffer.enabled === true && Array.isArray(spendOffer.tiers) && spendOffer.tiers.length > 0);
                spendRow.hidden = !offerOn;
                spendRow.classList.toggle('d-none', !offerOn);
                spendRow.style.display = offerOn ? '' : 'none';
            }
        }
        if (discountRow && discountEl) {
            if (disc > 0) {
                discountRow.style.display = '';
                discountEl.textContent = '-' + formatMoney(disc);
            } else {
                discountRow.style.display = 'none';
            }
        }
        totalEl.textContent = formatMoney(total);
        if (spendOffer !== undefined && typeof window.renderSpendOffer === 'function') {
            window.renderSpendOffer(spendOffer || null);
        }
    }

    function currentPincode() {
        var selected = document.querySelector('#checkoutMainForm input[name="address_id"]:checked');
        if (selected && selected.value) {
            var pin = selected.getAttribute('data-pincode') || '';
            if (pin) return pin;
        }
        var field = document.querySelector('.js-checkout-pincode-field');
        return field ? field.value : '';
    }

    function appendPincodeFields(body) {
        var pin = currentPincode();
        if (pin) body.append('pincode', pin);
        var selected = document.querySelector('#checkoutMainForm input[name="address_id"]:checked');
        if (selected && selected.value) body.append('address_id', selected.value);
    }

    function refreshShippingQuote() {
        if (!quoteUrl || !csrfToken) return;
        var quoteRequest = ++shippingQuoteRequest;
        var body = new FormData();
        body.append('_token', csrfToken);
        appendPincodeFields(body);
        if (couponApplied && couponInput && couponInput.value) {
            body.append('coupon_code', couponInput.value);
        }
        var em = document.getElementById('checkoutEmailInput');
        if (em && em.value) body.append('email', em.value.trim());
        var ph = document.getElementById('checkoutPhoneInput');
        if (ph && ph.value) body.append('phone', ph.value.trim());
        fetch(quoteUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body,
            credentials: 'same-origin'
        })
        .then(parseJsonResponse)
        .then(function (res) {
            if (quoteRequest !== shippingQuoteRequest) return;
            if (!res.ok || !res.data) return;
            updateTotals(res.data.discount, res.data.tax, res.data.shipping_charge, res.data.shipping_label, res.data.spend_discount, res.data.spend_offer);
            if (couponApplied && couponMsg) {
                if (res.data.coupon_error) {
                    setCouponMsg(res.data.coupon_error, 'danger');
                } else if (parseFloat(res.data.discount) > 0 && couponInput && couponInput.value.trim()) {
                    setCouponMsg('Coupon ' + couponInput.value.trim().toUpperCase() + ' applied.', 'success');
                }
            }
            var hint = document.getElementById('checkoutShippingHint');
            if (hint && res.data.weight_grams > 0) {
                hint.hidden = false;
                hint.textContent = 'Cart weight ' + Math.round(res.data.weight_grams) + ' g · charged per 500 g slab for your pincode.';
            }
        })
        .catch(function () {});
    }

    document.addEventListener('cart:updated', function (e) {
        var data = e.detail;
        if (!data || !data.items) return;

        if (data.items.length === 0) {
            window.location.href = "{{ route('cart.index') }}";
            return;
        }

        var lines = document.querySelectorAll('.js-checkout-item-line');
        var existingVariantMap = {};
        lines.forEach(function (line) {
            existingVariantMap[line.getAttribute('data-variant-id')] = line;
        });

        var hasNewItems = false;
        data.items.forEach(function (it) {
            var line = existingVariantMap[String(it.product_variant_id)];
            if (line) {
                var unit = parseFloat(line.getAttribute('data-unit-price')) || 0;
                var qty = parseInt(it.qty, 10) || 1;
                var stock = typeof it.stock !== 'undefined' ? parseInt(it.stock, 10) : (parseInt(line.getAttribute('data-stock'), 10) || 10);
                var maxQty = typeof it.max_qty !== 'undefined' ? parseInt(it.max_qty, 10) : Math.min(10, stock);
                line.setAttribute('data-stock', String(stock));
                line.setAttribute('data-max', String(maxQty));

                var qtyEl = line.querySelector('.js-checkout-qty-val') || line.querySelector('.js-checkout-line-qty');
                var priceEl = line.querySelector('.js-checkout-line-price');
                var compareEl = line.querySelector('.js-checkout-line-compare');
                var minusBtn = line.querySelector('.js-checkout-qty-minus');
                var plusBtn = line.querySelector('.js-checkout-qty-plus');

                if (qtyEl) qtyEl.textContent = qty;
                if (compareEl) {
                    var compareUnit = parseFloat(compareEl.getAttribute('data-compare-unit')) || 0;
                    compareEl.textContent = '₹' + Math.round(compareUnit * qty).toLocaleString('en-IN');
                }
                if (typeof window.paintOfferPrices === 'function') {
                    window.paintOfferPrices(window.lastSpendPercent || 0);
                }
                if (minusBtn) {
                    minusBtn.style.visibility = qty < 2 ? 'hidden' : 'visible';
                }
                if (plusBtn) {
                    if (qty >= maxQty) {
                        plusBtn.setAttribute('aria-disabled', 'true');
                        plusBtn.style.opacity = '0.35';
                        plusBtn.style.cursor = 'not-allowed';
                    } else {
                        plusBtn.removeAttribute('aria-disabled');
                        plusBtn.style.opacity = '';
                        plusBtn.style.cursor = '';
                    }
                }
            } else {
                hasNewItems = true;
            }
        });

        // Remove deleted lines from summary order
        var currentVariantIds = data.items.map(function (it) { return String(it.product_variant_id); });
        lines.forEach(function (line) {
            var vId = line.getAttribute('data-variant-id');
            if (currentVariantIds.indexOf(vId) === -1) {
                line.style.transition = 'all 0.25s ease';
                line.style.opacity = '0';
                line.style.transform = 'translateX(20px)';
                setTimeout(function () { line.remove(); }, 250);
            }
        });

        if (hasNewItems) {
            window.location.reload();
            return;
        }

        if (data.totals) {
            var subtotal = parseFloat(data.totals.subtotal) || 0;
            totalsEl.setAttribute('data-subtotal', String(subtotal));
            var subtotalEl = document.getElementById('checkoutSubtotal');
            if (subtotalEl) subtotalEl.textContent = formatMoney(subtotal);
        }

        refreshShippingQuote();
    });

    function parseJsonResponse(r) {
        return r.text().then(function (text) {
            var data = {};
            if (text) {
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    data = { message: r.status === 419 ? @json(__('Page expired. Please refresh and try again.')) : MSG_ERROR };
                }
            }
            return { ok: r.ok, status: r.status, data: data };
        });
    }

    function applyCouponCode() {
        var code = couponInput.value.trim();
        if (!code) {
            setCouponMsg(MSG_EMPTY, 'danger');
            updateTotals(0);
            setCouponApplied(false);
            return Promise.resolve(false);
        }

        applyBtn.disabled = true;
        var body = new FormData();
        body.append('coupon_code', code);
        body.append('_token', csrfToken);
        appendPincodeFields(body);
        var em = document.getElementById('checkoutEmailInput');
        if (em && em.value) body.append('email', em.value.trim());
        var ph = document.getElementById('checkoutPhoneInput');
        if (ph && ph.value) body.append('phone', ph.value.trim());

        return fetch(validateUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body,
            credentials: 'same-origin'
        })
        .then(parseJsonResponse)
        .then(function (res) {
            applyBtn.disabled = false;
            if (!res.ok) {
                setCouponMsg(res.data.message || MSG_INVALID, 'danger');
                updateTotals(0);
                setCouponApplied(false);
                markPickedCoupon('');
                return false;
            }
            couponInput.value = res.data.code || code;
            setCouponMsg(res.data.message || ('Coupon ' + (res.data.code || code) + ' applied.'), 'success');
            updateTotals(res.data.discount, res.data.tax, res.data.shipping_charge, res.data.shipping_label, res.data.spend_discount, res.data.spend_offer);
            setCouponApplied(true);
            markPickedCoupon(res.data.code || code);
            return true;
        })
        .catch(function () {
            applyBtn.disabled = false;
            setCouponMsg(MSG_ERROR, 'danger');
            return false;
        });
    }

    function removeCouponCode() {
        if (!removeUrl) {
            couponInput.value = '';
            setCouponMsg('', '');
            updateTotals(0);
            setCouponApplied(false);
            markPickedCoupon('');
            return Promise.resolve(true);
        }

        if (removeBtn) {
            removeBtn.disabled = true;
        }
        applyBtn.disabled = true;

        var body = new FormData();
        body.append('_token', csrfToken);
        appendPincodeFields(body);

        return fetch(removeUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body,
            credentials: 'same-origin'
        })
        .then(parseJsonResponse)
        .then(function (res) {
            if (removeBtn) {
                removeBtn.disabled = false;
            }
            applyBtn.disabled = false;
            if (!res.ok) {
                setCouponMsg(res.data.message || MSG_ERROR, 'danger');
                return false;
            }
            couponInput.value = '';
            setCouponMsg(res.data.message || MSG_REMOVED, 'muted');
            updateTotals(0, res.data.tax, res.data.shipping_charge, res.data.shipping_label, res.data.spend_discount, res.data.spend_offer);
            setCouponApplied(false);
            markPickedCoupon('');
            return true;
        })
        .catch(function () {
            if (removeBtn) {
                removeBtn.disabled = false;
            }
            applyBtn.disabled = false;
            setCouponMsg(MSG_ERROR, 'danger');
            return false;
        });
    }

    applyBtn.addEventListener('click', function (e) {
        e.preventDefault();
        applyCouponCode();
    });

    if (removeBtn) {
        removeBtn.addEventListener('click', function (e) {
            e.preventDefault();
            removeCouponCode();
        });
    }

    couponInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            applyCouponCode();
        }
    });

    function markPickedCoupon(code) {
        document.querySelectorAll('.js-pick-coupon').forEach(function (chip) {
            chip.classList.toggle('is-applied', (chip.getAttribute('data-code') || '').toUpperCase() === String(code || '').toUpperCase());
        });
    }

    document.querySelectorAll('.js-pick-coupon').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var code = btn.getAttribute('data-code') || '';
            if (!code || !couponInput) {
                return;
            }
            couponInput.value = code;
            markPickedCoupon(code);
            applyCouponCode();
        });
    });
    // Checkout Address, Pincode Autofill, Email & Phone Validation
    (function () {
        var form = document.getElementById('checkoutMainForm');
        var pinInput = document.getElementById('checkoutPincodeInput');
        var cityInput = document.getElementById('checkoutCityInput');
        var stateInput = document.getElementById('checkoutStateInput');
        var spinner = document.querySelector('.js-pincode-spinner');
        var pinMsg = document.querySelector('.js-pincode-validation-msg');
        var savedDeliveryMsg = document.getElementById('checkoutSavedDeliveryStatus');
        var emailInput = document.getElementById('checkoutEmailInput');
        var phoneInput = document.getElementById('checkoutPhoneInput');
        var nameInput = document.getElementById('checkoutNameInput');
        var line1Input = document.querySelector('.js-checkout-line1-field');

        var emailErr = document.querySelector('.js-email-validation-error');
        var phoneErr = document.querySelector('.js-phone-validation-error');
        var nameErr = document.querySelector('.js-name-validation-error');
        var line1Err = document.querySelector('.js-line1-validation-error');

        function setFieldMsg(el, msg, isError) {
            if (!el) return;
            el.hidden = !msg;
            if (msg) {
                el.style.display = 'block';
                el.textContent = msg;
                el.classList.remove('text-danger', 'text-success', 'text-muted');
                el.classList.add(isError ? 'text-danger' : 'text-success', 'small', 'mt-1');
            } else {
                el.style.display = 'none';
                el.textContent = '';
            }
        }

        var checkPincodeUrl = @json(route('pincode.check'));
        var checkRequest = 0;

        function getSelectedSavedAddress() {
            var selected = form ? form.querySelector('input[name="address_id"]:checked') : null;
            return selected && selected.value ? selected : null;
        }

        function currentDestination() {
            var savedAddress = getSelectedSavedAddress();
            return {
                pin: savedAddress ? savedAddress.getAttribute('data-pincode') : (pinInput ? pinInput.value : ''),
                key: savedAddress ? 'saved:' + savedAddress.value : 'new',
                isSaved: !!savedAddress
            };
        }

        function setCheckoutReady(serviceable) {
            var placeButton = document.getElementById('checkoutPlaceBtn');
            if (form) form.setAttribute('data-pincode-ok', serviceable ? '1' : '0');
            if (placeButton) {
                placeButton.disabled = !serviceable;
                placeButton.classList.toggle('is-disabled', !serviceable);
            }
        }

        function setDestinationStatus(message, state) {
            var isSaved = !!getSelectedSavedAddress();
            var targets = [
                { element: pinMsg, visible: !isSaved },
                { element: savedDeliveryMsg, visible: isSaved }
            ];
            targets.forEach(function (target) {
                if (!target.element) return;
                var text = target.visible ? message : '';
                target.element.textContent = text;
                target.element.hidden = !text;
                target.element.style.display = text ? 'block' : 'none';
                target.element.classList.remove('text-danger', 'text-success', 'text-muted');
                if (text) {
                    target.element.classList.add(state === 'error' ? 'text-danger' : (state === 'success' ? 'text-success' : 'text-muted'));
                }
            });
        }

        function clearCityState() {
            if (cityInput) cityInput.value = '';
            if (stateInput) stateInput.value = '';
        }

        function checkDestination() {
            var destination = currentDestination();
            var pin = String(destination.pin || '').replace(/\D/g, '').slice(0, 6);
            var requestId = ++checkRequest;
            setCheckoutReady(false);

            if (pin.length !== 6) {
                if (!destination.isSaved) clearCityState();
                if (spinner) spinner.classList.add('d-none');
                setDestinationStatus('', '');
                return;
            }

            if (spinner) {
                spinner.classList.toggle('d-none', destination.isSaved);
            }
            setDestinationStatus('Checking delivery...', 'pending');

            fetch(checkPincodeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ pincode: pin }),
                credentials: 'same-origin'
            })
            .then(function (r) {
                return r.json().then(function (d) { return { ok: r.ok, data: d }; });
            })
            .then(function (res) {
                if (requestId !== checkRequest) return;
                var current = currentDestination();
                if (current.key !== destination.key || String(current.pin || '').replace(/\D/g, '').slice(0, 6) !== pin) return;
                if (spinner) spinner.classList.add('d-none');
                var d = res.data || {};
                if (res.ok && d.serviceable) {
                    if (!destination.isSaved) {
                        if (cityInput && d.city) cityInput.value = d.city;
                        if (stateInput && d.state) stateInput.value = d.state;
                    }
                    var message = d.city && d.state
                        ? 'Delivery available to ' + d.city + ', ' + d.state
                        : 'Delivery available to this pincode';
                    setDestinationStatus(message, 'success');
                    setCheckoutReady(true);
                } else {
                    if (!destination.isSaved) clearCityState();
                    setDestinationStatus(res.ok ? 'Not deliverable to this pincode' : 'Could not check this pincode. Try again.', 'error');
                }
                refreshShippingQuote();
            })
            .catch(function () {
                if (requestId !== checkRequest) return;
                if (spinner) spinner.classList.add('d-none');
                setCheckoutReady(false);
                setDestinationStatus('Could not check this pincode. Try again.', 'error');
                refreshShippingQuote();
            });
        }

        if (pinInput) {
            pinInput.addEventListener('input', function () {
                var cleaned = this.value.replace(/\D/g, '').slice(0, 6);
                this.value = cleaned;
                checkDestination();
            });
            pinInput.addEventListener('blur', function () {
                var cleaned = this.value.replace(/\D/g, '').slice(0, 6);
                if (cleaned.length > 0 && cleaned.length < 6) {
                    setFieldMsg(pinMsg, 'Please enter a complete 6-digit pincode.', true);
                }
            });
        }
        document.querySelectorAll('#checkoutMainForm input[name="address_id"]').forEach(function (radio) {
            radio.addEventListener('change', checkDestination);
        });
        checkDestination();

        // --- Phone Validation Logic ---
        function validatePhone(showMsg) {
            if (!phoneInput) return true;
            var val = phoneInput.value.replace(/\D/g, '');
            if (val.length === 0) {
                if (showMsg) setFieldMsg(phoneErr, 'Please enter your mobile number.', true);
                return false;
            }
            if (val.length !== 10 || !/^[6-9]\d{9}$/.test(val)) {
                if (showMsg) setFieldMsg(phoneErr, 'Please enter a valid 10-digit mobile number starting with 6, 7, 8, or 9.', true);
                return false;
            }
            setFieldMsg(phoneErr, '', false);
            return true;
        }

        if (phoneInput) {
            phoneInput.addEventListener('input', function () {
                this.value = this.value.replace(/\D/g, '').slice(0, 10);
                if (this.value.length === 10) {
                    validatePhone(true);
                } else {
                    setFieldMsg(phoneErr, '', false);
                }
            });
            phoneInput.addEventListener('blur', function () {
                validatePhone(true);
            });
        }

        // --- Email Validation Logic ---
        function validateEmail(showMsg) {
            if (!emailInput || emailInput.type === 'hidden') return true;
            var val = emailInput.value.trim();
            if (val.length === 0) {
                if (showMsg) setFieldMsg(emailErr, @json(__('Please enter your email address. We will send your order confirmation and tracking details to this email.')), true);
                return false;
            }
            var emailRegex = /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/;
            if (!emailRegex.test(val)) {
                if (showMsg) setFieldMsg(emailErr, 'Please enter a valid email address (e.g. name@example.com).', true);
                return false;
            }
            setFieldMsg(emailErr, '', false);
            return true;
        }

        if (emailInput && emailInput.type !== 'hidden') {
            emailInput.addEventListener('blur', function () {
                validateEmail(true);
            });
            emailInput.addEventListener('input', function () {
                if (emailErr && emailErr.style.display !== 'none') {
                    validateEmail(false);
                }
            });
        }

        // --- Form Submission Validation ---
        if (form) {
            form.addEventListener('submit', function (e) {
                var selectedSavedRadio = form.querySelector('input[name="address_id"]:checked');
                var isUsingSaved = selectedSavedRadio && selectedSavedRadio.value !== '';

                var hasError = false;
                var firstInvalidEl = null;

                if (form.getAttribute('data-pincode-ok') !== '1') {
                    setDestinationStatus('Please check delivery for this pincode before placing the order.', 'error');
                    hasError = true;
                    firstInvalidEl = firstInvalidEl || getSelectedSavedAddress() || pinInput;
                }

                // Always validate email for guest
                if (emailInput && emailInput.type !== 'hidden') {
                    if (!validateEmail(true)) {
                        hasError = true;
                        firstInvalidEl = firstInvalidEl || emailInput;
                    }
                }

                if (!isUsingSaved) {
                    // Validate Name
                    if (nameInput && !nameInput.value.trim()) {
                        setFieldMsg(nameErr, 'Please enter your full name.', true);
                        hasError = true;
                        firstInvalidEl = firstInvalidEl || nameInput;
                    } else if (nameErr) {
                        setFieldMsg(nameErr, '', false);
                    }

                    // Validate Mobile
                    if (!validatePhone(true)) {
                        hasError = true;
                        firstInvalidEl = firstInvalidEl || phoneInput;
                    }

                    // Validate Line 1
                    if (line1Input && !line1Input.value.trim()) {
                        setFieldMsg(line1Err, 'Please enter your street address / house no.', true);
                        hasError = true;
                        firstInvalidEl = firstInvalidEl || line1Input;
                    } else if (line1Err) {
                        setFieldMsg(line1Err, '', false);
                    }

                    // Validate Pincode
                    var pVal = pinInput ? pinInput.value.replace(/\D/g, '') : '';
                    if (pVal.length !== 6) {
                        setFieldMsg(pinMsg, 'Please enter a valid 6-digit delivery pincode.', true);
                        hasError = true;
                        firstInvalidEl = firstInvalidEl || pinInput;
                    } else if (form.getAttribute('data-pincode-ok') === '1'
                        && (!cityInput || !cityInput.value.trim() || !stateInput || !stateInput.value.trim())) {
                        setFieldMsg(pinMsg, 'Valid city and state could not be loaded for this pincode.', true);
                        hasError = true;
                        firstInvalidEl = firstInvalidEl || pinInput;
                    }
                }

                if (hasError) {
                    e.preventDefault();
                    if (firstInvalidEl) {
                        firstInvalidEl.focus();
                        firstInvalidEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                }
            });
        }
    })();
});
</script>
@endpush
@push('scripts')
@php
    $gaId = config('services.google.analytics_id');
    $isLocal = app()->environment('local');
@endphp
@if(filled($gaId) && !$isLocal)
<script>
    gtag('event', 'begin_checkout', {
        currency: 'INR',
        value: {{ (float) $estTotal }},
        items: [
            @foreach($items as $item)
            {
                item_id: {!! json_encode($item->variant->sku ?: $item->variant->id, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!},
                item_name: {!! json_encode($item->variant->product->name, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!},
                price: {{ (float) $item->variant->effectivePrice() }},
                quantity: {{ (int) $item->qty }},
                item_variant: {!! json_encode($item->variant->label(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}
            },
            @endforeach
        ]
    });
</script>
@endif
@endpush
@endsection
