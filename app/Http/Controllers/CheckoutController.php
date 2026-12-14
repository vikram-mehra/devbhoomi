<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\PincodeServiceability;
use App\Models\OrderItem;
use App\Models\ShippingAddress;
use App\Models\Setting;
use App\Models\User;
use App\Models\State;
use App\Services\CartService;
use App\Services\CheckoutPricingService;
use App\Services\CouponService;
use App\Services\PincodeServiceabilityService;
use App\Services\ShippingService;
use App\Services\StockLedgerService;
use App\Services\GoogleAnalyticsService;
use App\Services\OrderConfirmationMailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function index(CartService $cart, ShippingService $shipping)
    {
        if (\App\Services\HolidayModeService::isEnabled()) {
            return redirect()->route('cart.index')->with('error', \App\Services\HolidayModeService::message());
        }

        $items = $cart->query()->get();
        if ($items->isEmpty()) {
            return redirect()->route('cart.index')->with('error', __('Your cart is empty.'));
        }

        $user = auth()->user();
        $items->loadMissing('variant.product');
        $pricing = app(CheckoutPricingService::class);
        $subtotalExclusive = $pricing->subtotal($items);
        $taxAmount = $pricing->taxAmount($items);
        $subtotal = $pricing->inclusiveSubtotal($items);
        $addresses = $user ? $user->addresses()->orderByDesc('is_default')->get() : collect();
        $checkoutPincode = optional($addresses->firstWhere('is_default') ?? $addresses->first())->pincode;
        $deliveryBreakdown = $shipping->deliveryCalculationForCart($items, $subtotal, $checkoutPincode);
        $shippingCharge = $deliveryBreakdown['final_shipping'];
        $isFreeShipping = $deliveryBreakdown['is_free_shipping'];
        $cartWeightGrams = $deliveryBreakdown['weight_grams'];
        $cartWeightKg = $deliveryBreakdown['weight_kg'];
        $shippingOriginal = $deliveryBreakdown['original_shipping'];
        $shippingDiscountPercent = $deliveryBreakdown['discount_percent'];
        $shippingDiscountAmount = $deliveryBreakdown['discount_amount'];
        $states = State::enabled()->orderBy('name')->get();

        $promoCoupons = Coupon::query()
            ->public()
            ->activeValid()
            ->orderByRaw('CASE WHEN min_cart IS NULL OR min_cart <= 0 THEN 1 ELSE 0 END')
            ->orderBy('min_cart')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $razorpayConfigured = (bool) (config('services.razorpay.key') && config('services.razorpay.secret'));

        $couponDiscount = 0.0;
        $appliedCouponCode = null;
        $appliedCoupon = null;
        $spendOfferService = app(\App\Services\CartSpendOfferService::class);
        $couponInput = old('coupon_code', session('checkout_coupon_code'));
        if ($couponInput) {
            try {
                $resolved = app(CouponService::class)->resolveForCart($couponInput, $subtotal, [
                    'user' => $user,
                    'items' => $items,
                    'guest_key' => app(CouponService::class)->guestKey($user),
                ]);
                $couponDiscount = $resolved['discount'];
                $appliedCoupon = $resolved['coupon'];
                $appliedCouponCode = $appliedCoupon->code;
            } catch (ValidationException $e) {
                session()->forget('checkout_coupon_code');
            }
        }

        $combinedOffer = $spendOfferService->combineWithCoupon($subtotal, $couponDiscount, $appliedCoupon);
        $spendOffer = $combinedOffer['progress'];
        $spendDiscount = $combinedOffer['spend'];
        $couponDiscount = $combinedOffer['coupon'];
        $offerDiscountTotal = $combinedOffer['total'];

        $validateCouponPath = parse_url(url('/checkout/validate-coupon'), PHP_URL_PATH) ?: '/checkout/validate-coupon';
        $removeCouponPath = parse_url(url('/checkout/remove-coupon'), PHP_URL_PATH) ?: '/checkout/remove-coupon';
        $quoteShippingPath = parse_url(url('/checkout/quote-shipping'), PHP_URL_PATH) ?: '/checkout/quote-shipping';

        return view('market.checkout', compact(
            'items', 'subtotal', 'shippingCharge', 'isFreeShipping', 'taxAmount', 'addresses', 'promoCoupons', 'razorpayConfigured',
            'couponDiscount', 'appliedCouponCode', 'validateCouponPath', 'removeCouponPath', 'quoteShippingPath', 'states',
            'cartWeightGrams', 'cartWeightKg', 'checkoutPincode', 'shippingOriginal', 'shippingDiscountPercent', 'shippingDiscountAmount',
            'spendOffer', 'spendDiscount', 'offerDiscountTotal'
        ));
    }

    public function validateCoupon(Request $request, CartService $cart, CouponService $coupons, ShippingService $shipping)
    {
        $request->validate(['coupon_code' => 'required|string|max:64']);

        $items = $cart->query()->get();
        if ($items->isEmpty()) {
            return response()->json(['message' => __('Your cart is empty.')], 422);
        }

        $items->loadMissing('variant.product');
        $pricing = app(CheckoutPricingService::class);
        $subtotalExclusive = $pricing->subtotal($items);
        $taxAmount = $pricing->taxAmount($items);
        $subtotal = $pricing->inclusiveSubtotal($items);
        $deliveryBreakdown = $shipping->deliveryCalculationForCart($items, $subtotal, $this->requestPincode($request));
        $shippingCharge = $deliveryBreakdown['final_shipping'];

        $user = $request->user();
        try {
            $resolved = $coupons->resolveForCart($request->input('coupon_code'), $subtotal, [
                'user' => $user,
                'items' => $items,
                'guest_key' => $coupons->guestKey($user, $request->input('email'), $request->input('phone')),
            ]);
        } catch (ValidationException $e) {
            session()->forget('checkout_coupon_code');

            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?? __('Invalid coupon.'),
            ], 422);
        }

        $coupon = $resolved['coupon'];
        $combined = app(\App\Services\CartSpendOfferService::class)->combineWithCoupon($subtotal, $resolved['discount'], $coupon);
        $discount = $combined['total'];
        $total = $pricing->grandTotal($subtotalExclusive, $shippingCharge, $taxAmount, $discount);

        session(['checkout_coupon_code' => $coupon->code]);

        return response()->json([
            'code' => $coupon->code,
            'discount' => $combined['coupon'],
            'discount_formatted' => '₹'.number_format($combined['coupon'], 2),
            'spend_discount' => $combined['spend'],
            'spend_offer' => $combined['progress'],
            'subtotal' => $subtotal,
            'shipping_charge' => $shippingCharge,
            'shipping_original' => $deliveryBreakdown['original_shipping'],
            'shipping_discount_percent' => $deliveryBreakdown['discount_percent'],
            'shipping_discount_amount' => $deliveryBreakdown['discount_amount'],
            'weight_grams' => $deliveryBreakdown['weight_grams'],
            'weight_kg' => $deliveryBreakdown['weight_kg'],
            'tax' => $taxAmount,
            'tax_formatted' => '₹'.number_format($taxAmount, 2),
            'total' => $total,
            'total_formatted' => '₹'.number_format($total, 2),
            'is_free_shipping' => $deliveryBreakdown['is_free_shipping'],
            'shipping_label' => $deliveryBreakdown['shipping_label'],
            'message' => $coupon->type === 'percent'
                ? __(':code applied — :value% off', ['code' => $coupon->code, 'value' => rtrim(rtrim(number_format((float) $coupon->value, 2), '0'), '.')])
                : __(':code applied — ₹:value off', ['code' => $coupon->code, 'value' => number_format((float) $coupon->value, 2)]),
        ]);
    }

    public function removeCoupon(Request $request, CartService $cart, ShippingService $shipping)
    {
        session()->forget('checkout_coupon_code');

        $items = $cart->query()->get();
        if ($items->isEmpty()) {
            return response()->json(['message' => __('Your cart is empty.')], 422);
        }

        $items->loadMissing('variant.product');
        $pricing = app(CheckoutPricingService::class);
        $subtotalExclusive = $pricing->subtotal($items);
        $taxAmount = $pricing->taxAmount($items);
        $subtotal = $pricing->inclusiveSubtotal($items);
        $deliveryBreakdown = $shipping->deliveryCalculationForCart($items, $subtotal, $this->requestPincode($request));
        $shippingCharge = $deliveryBreakdown['final_shipping'];
        $combined = app(\App\Services\CartSpendOfferService::class)->combineWithCoupon($subtotal, 0);
        $total = $pricing->grandTotal($subtotalExclusive, $shippingCharge, $taxAmount, $combined['total']);

        return response()->json([
            'message' => __('Coupon removed.'),
            'discount' => 0,
            'spend_discount' => $combined['spend'],
            'spend_offer' => $combined['progress'],
            'subtotal' => $subtotal,
            'shipping_charge' => $shippingCharge,
            'shipping_original' => $deliveryBreakdown['original_shipping'],
            'shipping_discount_percent' => $deliveryBreakdown['discount_percent'],
            'shipping_discount_amount' => $deliveryBreakdown['discount_amount'],
            'weight_grams' => $deliveryBreakdown['weight_grams'],
            'weight_kg' => $deliveryBreakdown['weight_kg'],
            'tax' => $taxAmount,
            'tax_formatted' => '₹'.number_format($taxAmount, 2),
            'total' => $total,
            'total_formatted' => '₹'.number_format($total, 2),
            'is_free_shipping' => $deliveryBreakdown['is_free_shipping'],
            'shipping_label' => $deliveryBreakdown['shipping_label'],
        ]);
    }

    public function store(Request $request, CartService $cart, CouponService $coupons, ShippingService $shipping)
    {
        if (\App\Services\HolidayModeService::isEnabled()) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'error' => 'holiday_mode',
                    'message' => \App\Services\HolidayModeService::message(),
                ], 403);
            }

            return redirect()->route('cart.index')->with('error', \App\Services\HolidayModeService::message());
        }

        $user = $request->user();

        if ($request->input('address_id') === '' || $request->input('address_id') === null) {
            $request->merge(['address_id' => null]);
        }

        // Clean phone number (strip spaces/dashes, leading +91 or 0)
        if ($request->filled('phone')) {
            $cleanedPhone = preg_replace('/\D+/', '', (string) $request->input('phone'));
            if (strlen($cleanedPhone) === 12 && str_starts_with($cleanedPhone, '91')) {
                $cleanedPhone = substr($cleanedPhone, 2);
            } elseif (strlen($cleanedPhone) === 11 && str_starts_with($cleanedPhone, '0')) {
                $cleanedPhone = substr($cleanedPhone, 1);
            }
            $request->merge(['phone' => $cleanedPhone]);
        }

        // Clean pincode
        if ($request->filled('pincode')) {
            $request->merge(['pincode' => substr(preg_replace('/\D+/', '', (string) $request->input('pincode')), 0, 6)]);
        }

        $rules = [
            'payment_method' => 'required|in:razorpay',
            'coupon_code' => 'nullable|string|max:64',
        ];

        if ($user) {
            $rules['address_id'] = [
                'nullable',
                Rule::exists('addresses', 'id')->where(fn ($q) => $q->where('user_id', $user->id)),
            ];
            $rules['name'] = ['nullable', 'string', 'max:255', Rule::requiredIf(fn () => ! $request->filled('address_id'))];
            $rules['email'] = ['nullable', 'email:filter', 'max:255'];
            $rules['phone'] = ['nullable', 'string', 'regex:/^[6-9]\d{9}$/', Rule::requiredIf(fn () => ! $request->filled('address_id'))];
            $rules['line1'] = ['nullable', 'string', 'max:255', Rule::requiredIf(fn () => ! $request->filled('address_id'))];
            $rules['line2'] = ['nullable', 'string', 'max:255'];
            $rules['city'] = ['nullable', 'string', 'max:120', Rule::requiredIf(fn () => ! $request->filled('address_id'))];
            $rules['state'] = ['nullable', 'string', 'max:120', Rule::requiredIf(fn () => ! $request->filled('address_id'))];
            $rules['pincode'] = ['nullable', 'digits:6', Rule::requiredIf(fn () => ! $request->filled('address_id'))];
        } else {
            $request->merge(['address_id' => null]);
            $rules['name'] = ['required', 'string', 'max:255'];
            $rules['email'] = ['required', 'email:filter', 'max:255'];
            $rules['phone'] = ['required', 'string', 'regex:/^[6-9]\d{9}$/'];
            $rules['line1'] = ['required', 'string', 'max:255'];
            $rules['line2'] = ['nullable', 'string', 'max:255'];
            $rules['city'] = ['required', 'string', 'max:120'];
            $rules['state'] = ['required', 'string', 'max:120'];
            $rules['pincode'] = ['required', 'digits:6'];
        }

        $messages = [
            'email.required' => __('Please enter your email address for order confirmation.'),
            'email.email' => __('Please enter a valid email address (e.g. name@example.com).'),
            'phone.required' => __('Please enter your 10-digit mobile number.'),
            'phone.regex' => __('Please enter a valid 10-digit Indian mobile number starting with 6, 7, 8, or 9.'),
            'pincode.required' => __('Please enter your 6-digit delivery pincode.'),
            'pincode.digits' => __('Pincode must be exactly 6 digits.'),
            'city.required' => __('City is required (enter a valid 6-digit pincode to autofill).'),
            'state.required' => __('State is required (enter a valid 6-digit pincode to autofill).'),
        ];

        $request->validate($rules, $messages);

        $items = $cart->query()->get();
        if ($items->isEmpty()) {
            return redirect()->route('cart.index')->with('error', __('Your cart is empty.'));
        }

        $items->loadMissing('variant.product');
        foreach ($items as $line) {
            $variant = $line->variant;
            if (! $variant->isActiveStatus()) {
                return back()->with('error', __('An item in your cart is no longer available: :product.', ['product' => $variant->product->name]));
            }
            if ($variant->stock_qty < $line->qty) {
                return back()->with('error', __('Insufficient stock for :product.', ['product' => $variant->product->name]));
            }
            if ($line->qty > 10) {
                return back()->with('error', __('Maximum 10 units allowed for :product.', ['product' => $variant->product->name]));
            }
        }

        $customerEmail = strtolower(trim($request->input('email', $user?->email ?? '')));
        $customerName = trim($request->input('name', $user?->name ?? ''));
        $rawPhone = trim($request->input('phone', $user?->phone ?? ''));
        $customerPhone = preg_replace('/\D+/', '', $rawPhone) ?? '';

        if (! $user) {
            // 1. Look for existing user by email
            $accountUser = $customerEmail !== ''
                ? User::where('email', $customerEmail)->first()
                : null;

            // 2. If not found by email, look by phone
            if (! $accountUser && $customerPhone !== '') {
                $accountUser = User::where('phone', $customerPhone)->first();
            }

            // 3. If no existing user, automatically create a shadow user account
            if (! $accountUser) {
                $safePhone = $customerPhone !== '' ? $customerPhone : null;
                if ($safePhone && User::where('phone', $safePhone)->exists()) {
                    $safePhone = null;
                }

                $accountUser = User::create([
                    'name' => $customerName !== '' ? $customerName : 'Guest Customer',
                    'email' => $customerEmail,
                    'phone' => $safePhone,
                    'password' => bcrypt(Str::random(32)),
                    'role' => User::ROLE_USER,
                    'account_status' => User::ACCOUNT_ACTIVE,
                    'email_verified_at' => now(),
                ]);
            } else {
                // If existing customer found, populate missing details if available
                $updates = [];
                if (empty($accountUser->name) && $customerName !== '') {
                    $updates['name'] = $customerName;
                }
                if (empty($accountUser->phone) && $customerPhone !== '' && ! User::where('phone', $customerPhone)->where('id', '!=', $accountUser->id)->exists()) {
                    $updates['phone'] = $customerPhone;
                }
                if ($updates !== []) {
                    $accountUser->update($updates);
                }
            }

            // 4. Authenticate the customer seamlessly (skip if staff/admin role for security)
            if ($accountUser->role === User::ROLE_USER) {
                auth()->login($accountUser, true);
            }
            $user = $accountUser;
            $orderUserId = $accountUser->id;
        } else {
            $orderUserId = $user->id;
        }

        $items->loadMissing('variant.product');
        $pricing = app(CheckoutPricingService::class);
        $subtotalExclusive = $pricing->subtotal($items);
        $taxAmount = $pricing->taxAmount($items);
        $subtotal = $pricing->inclusiveSubtotal($items);
        $addressId = $request->address_id;
        if (! $addressId) {
            $pincodeToCheck = $request->pincode;
        } else {
            abort_unless($user && $user->addresses()->where('id', $addressId)->exists(), 403);
            $pincodeToCheck = optional($user->addresses()->find($addressId))->pincode;
        }

        $pinCheck = app(PincodeServiceabilityService::class)->check($pincodeToCheck);
        if (! $pinCheck['serviceable']) {
            return back()->withInput()->with('error', $pinCheck['message']);
        }

        $deliveryBreakdown = $shipping->deliveryCalculationForCart($items, $subtotal, $pincodeToCheck);
        $shippingFinal = $deliveryBreakdown['final_shipping'];
        $discount = 0.0;
        $couponCode = null;
        $resolvedCoupon = null;
        $couponContext = [
            'user' => $user,
            'items' => $items,
            'guest_key' => $coupons->guestKey($user, $customerEmail, $customerPhone),
            'cart_subtotal' => $subtotal,
        ];

        if ($coupons->normalizeCode($request->input('coupon_code')) !== '') {
            try {
                $resolved = $coupons->resolveForCart($request->input('coupon_code'), $subtotal, $couponContext);
                $discount = $resolved['discount'];
                $couponCode = $resolved['coupon']->code;
                $resolvedCoupon = $resolved['coupon'];
            } catch (ValidationException $e) {
                return back()->withInput()->withErrors($e->errors());
            }
        }

        $combined = app(\App\Services\CartSpendOfferService::class)->combineWithCoupon($subtotal, $discount, $resolvedCoupon);
        $discount = \App\Support\Rupee::round($combined['total']);
        $subtotalExclusive = \App\Support\Rupee::round($subtotalExclusive);
        $taxAmount = \App\Support\Rupee::round($taxAmount);
        $shippingFinal = \App\Support\Rupee::round($shippingFinal);

        $grand = $pricing->grandTotal($subtotalExclusive, $shippingFinal, $taxAmount, $discount);
        $walletUse = 0.0;
        $payable = \App\Support\Rupee::round($grand - $walletUse);

        if (! $addressId) {
            $addr = Address::create([
                'user_id' => $user->id,
                'label' => 'Shipping',
                'name' => $customerName,
                'phone' => $customerPhone,
                'line1' => $request->line1,
                'line2' => $request->line2,
                'city' => $request->city,
                'state' => $request->state,
                'pincode' => $request->pincode,
                'is_default' => $user->addresses()->count() === 0,
            ]);
            $addressId = $addr->id;
        }

        $defaultCommission = (float) Setting::getValue('default_commission_percent', '12');

        $order = null;
        $ledger = app(StockLedgerService::class);

        DB::transaction(function () use (
            $items, $user, $orderUserId, $addressId, $request, $subtotalExclusive, $shippingFinal, $deliveryBreakdown, $shipping, $taxAmount, $discount, $grand,
            $walletUse, $payable, $couponCode, $defaultCommission, &$order, $ledger, $coupons, $resolvedCoupon, $couponContext,
            $customerName, $customerEmail, $customerPhone
        ) {
            $adminCommission = 0.0;

            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'user_id' => $orderUserId,
                'address_id' => $addressId,
                'status' => $payable <= 0 ? 'confirmed' : 'pending',
                'payment_method' => $request->payment_method,
                'payment_status' => $payable <= 0 ? 'paid' : 'unpaid',
                'subtotal' => \App\Support\Rupee::round($subtotalExclusive),
                'shipping' => \App\Support\Rupee::round($shippingFinal),
                'shipping_original' => \App\Support\Rupee::round($deliveryBreakdown['original_shipping']),
                'shipping_discount_percent' => \App\Support\Rupee::round($deliveryBreakdown['discount_percent']),
                'shipping_discount_amount' => \App\Support\Rupee::round($deliveryBreakdown['discount_amount']),
                'discount' => \App\Support\Rupee::round($discount),
                'tax_amount' => \App\Support\Rupee::round($taxAmount),
                'total' => \App\Support\Rupee::round($grand),
                'admin_commission' => 0,
                'wallet_used' => \App\Support\Rupee::round($walletUse),
                'coupon_code' => $couponCode,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'customer_email' => $customerEmail,
            ]);

            $selectedAddress = $user ? $user->addresses()->find($addressId) : Address::find($addressId);
            $shippingAddress = ShippingAddress::create([
                'order_id' => $order->id,
                'name' => $customerName,
                'email' => $customerEmail,
                'phone' => $customerPhone,
                'line1' => $request->line1 ?: optional($selectedAddress)->line1 ?: '',
                'line2' => $request->line2 ?: optional($selectedAddress)->line2,
                'city' => $request->city ?: optional($selectedAddress)->city ?: '',
                'state' => $request->state ?: optional($selectedAddress)->state ?: '',
                'pincode' => $request->pincode ?: optional($selectedAddress)->pincode ?: '',
            ]);
            $order->shipping_address_id = $shippingAddress->id;
            $order->save();

            foreach ($items as $line) {
                $variant = $line->variant;
                $variant->loadMissing('product.vendor');
                $product = $variant->product;
                $vendor = $product->vendor;
                $unit = \App\Support\Rupee::round($line->cartUnitPrice());
                $lineTotal = \App\Support\Rupee::round($unit * $line->qty);
                $pct = $vendor->commission_percent ?? $defaultCommission;
                $comm = \App\Support\Rupee::round($lineTotal * ($pct / 100));
                $adminCommission += $comm;

                $itemWeightKg = $shipping->itemWeightKg($line);

                OrderItem::create([
                    'order_id' => $order->id,
                    'vendor_id' => $vendor->id,
                    'product_variant_id' => $variant->id,
                    'product_name' => $product->name,
                    'variant_label' => $variant->label(),
                    'sku' => $variant->sku,
                    'weight_kg' => $itemWeightKg ?: $product->weight_kg,
                    'product_image' => $variant->variantImageUrl(),
                    'unit_price' => $unit,
                    'qty' => $line->qty,
                    'line_total' => $lineTotal,
                    'commission_amount' => $comm,
                ]);

                $ledger->deductForOrderLine($variant, (int) $line->qty, $order);
                $product->increment('sales_count', $line->qty);
            }

            $order->update(['admin_commission' => \App\Support\Rupee::round($adminCommission)]);
            CartItem::whereIn('id', $items->pluck('id'))->delete();

            if ($resolvedCoupon && $couponCode) {
                $coupons->reserveForOrder($resolvedCoupon, $order, $discount, $couponContext);
                if ($payable <= 0) {
                    $coupons->redeemForOrder($order);
                }
            }
        });

        session()->put('guest_order_id', $order->id);
        $guestIds = session('guest_order_ids', []);
        $guestIds[] = $order->id;
        session()->put('guest_order_ids', array_values(array_unique($guestIds)));

        GoogleAnalyticsService::flashPlaceOrder($order);

        if ($payable <= 0) {
            GoogleAnalyticsService::flashPurchase($order);
            app(OrderConfirmationMailService::class)->dispatchForOrder($order->fresh());

            return redirect()->route('orders.show', $order)->with('status', __('Order placed successfully.'));
        }

        return redirect()->route('pay.razorpay', $order);
    }

    public function quoteShipping(Request $request, CartService $cart, ShippingService $shipping)
    {
        $items = $cart->query()->get();
        if ($items->isEmpty()) {
            return response()->json(['message' => __('Your cart is empty.')], 422);
        }

        $items->loadMissing('variant.product');
        $pricing = app(CheckoutPricingService::class);
        $subtotalExclusive = $pricing->subtotal($items);
        $taxAmount = $pricing->taxAmount($items);
        $subtotal = $pricing->inclusiveSubtotal($items);
        $pincode = $this->requestPincode($request);
        $deliveryBreakdown = $shipping->deliveryCalculationForCart($items, $subtotal, $pincode);
        $shippingCharge = $deliveryBreakdown['final_shipping'];
        $discount = 0.0;
        $couponError = null;

        $couponInput = $request->input('coupon_code', session('checkout_coupon_code'));
        $quoteCoupon = null;
        if ($couponInput) {
            try {
                $user = $request->user();
                $resolved = app(CouponService::class)->resolveForCart($couponInput, $subtotal, [
                    'user' => $user,
                    'items' => $items,
                    'guest_key' => app(CouponService::class)->guestKey($user, $request->input('email'), $request->input('phone')),
                ]);
                $discount = $resolved['discount'];
                $quoteCoupon = $resolved['coupon'];
            } catch (ValidationException $e) {
                $discount = 0.0;
                $couponError = collect($e->errors())->flatten()->first() ?: $e->getMessage();
            }
        }

        $combined = app(\App\Services\CartSpendOfferService::class)->combineWithCoupon($subtotal, $discount, $quoteCoupon);
        $total = $pricing->grandTotal($subtotalExclusive, $shippingCharge, $taxAmount, $combined['total']);

        return response()->json([
            'pincode' => PincodeServiceability::normalizePincode($pincode),
            'subtotal' => $subtotal,
            'shipping_charge' => $shippingCharge,
            'shipping_original' => $deliveryBreakdown['original_shipping'],
            'shipping_discount_percent' => $deliveryBreakdown['discount_percent'],
            'shipping_discount_amount' => $deliveryBreakdown['discount_amount'],
            'tax' => $taxAmount,
            'tax_formatted' => '₹'.number_format($taxAmount, 2),
            'discount' => $combined['coupon'],
            'spend_discount' => $combined['spend'],
            'spend_offer' => $combined['progress'],
            'coupon_error' => $couponError,
            'total' => $total,
            'total_formatted' => '₹'.number_format($total, 2),
            'is_free_shipping' => $deliveryBreakdown['is_free_shipping'],
            'shipping_label' => $deliveryBreakdown['shipping_label'],
            'weight_grams' => $deliveryBreakdown['weight_grams'],
            'weight_kg' => $deliveryBreakdown['weight_kg'],
        ]);
    }

    protected function requestPincode(Request $request): ?string
    {
        $user = $request->user();
        if ($request->filled('address_id') && $user) {
            $pin = optional($user->addresses()->find($request->input('address_id')))->pincode;
            if ($pin) {
                return $pin;
            }
        }

        if ($request->filled('pincode')) {
            return (string) $request->input('pincode');
        }

        if ($user) {
            return optional($user->addresses()->orderByDesc('is_default')->first())->pincode;
        }

        return null;
    }
}
