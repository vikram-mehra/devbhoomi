<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Order extends Model
{
    protected $fillable = [
        'order_number', 'user_id', 'address_id', 'status', 'payment_method', 'payment_status',
        'payment_ref', 'subtotal', 'shipping', 'shipping_original', 'shipping_discount_percent', 'shipping_discount_amount',
        'discount', 'total', 'admin_commission',
        'wallet_used', 'coupon_code', 'notes', 'customer_name', 'customer_phone', 'customer_email',
        'shipping_address_id', 'tax_amount', 'transaction_id', 'razorpay_payment_id',
        'courier_name', 'tracking_id', 'delivery_date', 'confirmed_at', 'shipped_at', 'dispatched_mail_sent_at', 'delivered_at',
        'customer_confirmation_sent_at', 'admin_notification_sent_at',
        'delhivery_status', 'delhivery_status_type', 'delhivery_location', 'delhivery_origin',
        'delhivery_destination', 'delhivery_expected_delivery', 'delhivery_last_synced_at',
        'delhivery_last_attempt_at',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'shipping' => 'decimal:2',
        'shipping_original' => 'decimal:2',
        'shipping_discount_percent' => 'decimal:2',
        'shipping_discount_amount' => 'decimal:2',
        'discount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'admin_commission' => 'decimal:2',
        'wallet_used' => 'decimal:2',
        'delivery_date' => 'date',
        'confirmed_at' => 'datetime',
        'shipped_at' => 'datetime',
        'dispatched_mail_sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'customer_confirmation_sent_at' => 'datetime',
        'admin_notification_sent_at' => 'datetime',
        'delhivery_expected_delivery' => 'datetime',
        'delhivery_last_synced_at' => 'datetime',
        'delhivery_last_attempt_at' => 'datetime',
        'user_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::created(function ($order) {
            try {
                DB::table('order_activity_logs')->insert([
                    'order_id' => $order->id,
                    'user_id' => auth()->id(),
                    'activity' => 'Order placed',
                    'description' => "Order was created with status: " . ucfirst($order->status) . 
                                     ", payment method: " . strtoupper($order->payment_method) . 
                                     ", total: ₹" . number_format((float) $order->total, 2) . ".",
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        static::updating(function ($order) {
            try {
                $dirty = $order->getDirty();
                $original = $order->getOriginal();
                $userId = auth()->id();

                if (isset($dirty['status'])) {
                    DB::table('order_activity_logs')->insert([
                        'order_id' => $order->id,
                        'user_id' => $userId,
                        'activity' => 'Order status updated',
                        'description' => "Status changed from " . ucfirst($original['status'] ?? 'N/A') . " to " . ucfirst($dirty['status']) . ".",
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                if (isset($dirty['payment_status'])) {
                    DB::table('order_activity_logs')->insert([
                        'order_id' => $order->id,
                        'user_id' => $userId,
                        'activity' => 'Payment status updated',
                        'description' => "Payment status changed from " . ucfirst($original['payment_status'] ?? 'N/A') . " to " . ucfirst($dirty['payment_status']) . ".",
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                if (isset($dirty['courier_name']) || isset($dirty['tracking_id'])) {
                    $newCourier = isset($dirty['courier_name']) ? $dirty['courier_name'] : ($original['courier_name'] ?? null);
                    $newTracking = isset($dirty['tracking_id']) ? $dirty['tracking_id'] : ($original['tracking_id'] ?? null);
                    $oldCourier = $original['courier_name'] ?? 'N/A';
                    $oldTracking = $original['tracking_id'] ?? 'N/A';

                    if (($newCourier !== ($original['courier_name'] ?? null)) || ($newTracking !== ($original['tracking_id'] ?? null))) {
                        DB::table('order_activity_logs')->insert([
                            'order_id' => $order->id,
                            'user_id' => $userId,
                            'activity' => 'Shipping details updated',
                            'description' => "Courier: " . ($newCourier ?: 'N/A') . ", Tracking ID: " . ($newTracking ?: 'N/A') . " (previously: Courier: {$oldCourier}, Tracking ID: {$oldTracking}).",
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(OrderActivityLog::class)->latest();
    }

    public function trackingEvents(): HasMany
    {
        return $this->hasMany(OrderTrackingEvent::class)->orderBy('scanned_at')->orderBy('id');
    }

    /** Existing `tracking_id` column is the Delhivery AWB / waybill. */
    public function awb(): ?string
    {
        $awb = trim((string) $this->tracking_id);
        if ($awb !== '') {
            return $awb;
        }

        $shipmentAwb = $this->relationLoaded('latestShipment')
            ? $this->latestShipment?->trackingNumber()
            : $this->latestShipment()->first()?->trackingNumber();

        return $shipmentAwb ?: null;
    }

    /**
     * Courier name to show for this order. Same rule as awb(): the order's own
     * saved value wins (set by manual edits and by courier booking); the latest
     * shipment is only a fallback, and only if that shipment actually has an AWB.
     * Used by the order list, the order detail page and the label buttons so they
     * always agree.
     */
    public function courierDisplayName(): ?string
    {
        $name = trim((string) $this->courier_name);
        if ($name !== '') {
            return $name;
        }

        $latest = $this->relationLoaded('latestShipment')
            ? $this->latestShipment
            : $this->latestShipment()->first();

        if ($latest && $latest->trackingNumber()) {
            $label = trim($latest->partnerLabel());

            return $label !== '' ? $label : null;
        }

        return null;
    }

    /**
     * True when this order has an AWB and its courier (as shown on screen) matches $key.
     */
    public function hasAwbFrom(string $key): bool
    {
        if (! $this->awb()) {
            return false;
        }

        $courier = strtolower((string) $this->courierDisplayName());
        $key = strtolower($key);
        $configName = strtolower((string) config('couriers.partners.'.$key.'.name', $key));

        return $courier !== '' && (str_contains($courier, $key) || str_contains($courier, $configName));
    }

    public function usesDelhiveryCourier(): bool
    {
        $latest = $this->relationLoaded('latestShipment')
            ? $this->latestShipment
            : $this->latestShipment()->first();
        $partner = strtolower((string) ($latest?->courier_partner ?? ''));
        $name = strtolower(trim((string) $this->courier_name));

        if (str_contains($partner, 'delhivery') || str_contains($name, 'delhivery')) {
            return true;
        }

        return $this->awb() !== null && $name === '' && $partner === '';
    }

    /**
     * True only when an AWB has been generated/assigned for Delhivery courier.
     */
    public function hasShadowfaxAwb(): bool
    {
        return $this->hasAwbFrom('shadowfax');
    }

    public function hasDelhiveryAwb(): bool
    {
        return $this->hasAwbFrom('delhivery');
    }

    public function publicCourierTrackUrl(): ?string
    {
        $awb = $this->awb();
        if (! $awb) {
            return null;
        }

        $latest = $this->relationLoaded('latestShipment')
            ? $this->latestShipment
            : $this->latestShipment()->first();
        $partner = strtolower((string) ($latest?->courier_partner ?? ''));
        if ($partner === '') {
            $name = strtolower(trim((string) $this->courier_name));
            foreach (array_keys(config('couriers.partners', [])) as $key) {
                if (str_contains($name, (string) $key)) {
                    $partner = (string) $key;
                    break;
                }
            }
        }

        $template = $partner !== '' ? config('couriers.partners.'.$partner.'.track_url') : null;
        if (is_string($template) && $template !== '') {
            return str_replace('{awb}', rawurlencode($awb), $template);
        }

        if ($this->usesDelhiveryCourier()) {
            return 'https://www.delhivery.com/track/package/'.rawurlencode($awb);
        }

        return null;
    }

    public function needsDelhiveryPoll(): bool
    {
        if (! $this->awb() || in_array($this->status, ['delivered', 'cancelled', 'returned'], true)) {
            return false;
        }

        if (! $this->delhivery_last_attempt_at) {
            return true;
        }

        return $this->delhivery_last_attempt_at->lte(now()->subHours(2));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function couponUsages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->latest('id');
    }

    public function latestShipment(): HasOne
    {
        return $this->hasOne(Shipment::class)->latestOfMany('updated_at');
    }

    public function paymentLinks(): HasMany
    {
        return $this->hasMany(PaymentLink::class)->latest('id');
    }

    public function latestPaymentLink(): HasOne
    {
        return $this->hasOne(PaymentLink::class)->latestOfMany();
    }

    public function abandonedCartReminder(): HasOne
    {
        return $this->hasOne(AbandonedCartReminder::class)->where('type', AbandonedCartReminder::TYPE_ORDER);
    }

    public function shippingAddress(): HasOne
    {
        return $this->hasOne(ShippingAddress::class);
    }

    /**
     * Admin order status dropdown (value => label). Includes `placed` for new checkout orders.
     *
     * @return array<string, string>
     */
    public static function adminStatusOptions(): array
    {
        return [
            'pending' => __('Pending'),
            'placed' => __('Placed'),
            'confirmed' => __('Confirmed'),
            'processing' => __('Processing'),
            'packed' => __('Packed'),
            'shipped' => __('Shipped'),
            'delivered' => __('Delivered'),
            'cancelled' => __('Cancelled'),
            'returned' => __('Returned'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function allowedStatusValues(): array
    {
        return array_keys(static::adminStatusOptions());
    }

    public static function statusLabel(?string $status): string
    {
        $opts = static::adminStatusOptions();

        return $opts[$status] ?? Str::title(str_replace('_', ' ', (string) $status));
    }

    /**
     * Linear fulfillment steps (excludes cancelled) for customer timeline order.
     *
     * @return list<string>
     */
    public static function fulfillmentTimelineKeys(): array
    {
        return ['pending', 'confirmed', 'processing', 'packed', 'shipped', 'delivered'];
    }

    public static function paymentStatusOptions(): array
    {
        return [
            'paid' => __('Paid'),
            'unpaid' => __('Unpaid'),
            'failed' => __('Failed'),
            'refunded' => __('Refunded'),
        ];
    }

    public function payableAmount(): float
    {
        return max(0, (float) $this->total - (float) $this->wallet_used);
    }

    public function activePaymentLink(): ?PaymentLink
    {
        if ($this->payment_status === 'paid') {
            return null;
        }

        if ($this->relationLoaded('paymentLinks')) {
            return $this->paymentLinks->first(fn (PaymentLink $link) => $link->isActive());
        }

        if ($this->relationLoaded('latestPaymentLink')) {
            $latest = $this->latestPaymentLink;

            return ($latest && $latest->isActive()) ? $latest : null;
        }

        return $this->paymentLinks()->active()->first();
    }

    public function hasActivePaymentLink(): bool
    {
        return $this->activePaymentLink() !== null;
    }

    public function activePaymentLinkUrl(): ?string
    {
        return $this->activePaymentLink()?->effectiveUrl();
    }

    public function hasShippingDiscount(): bool
    {
        return (float) ($this->shipping_discount_amount ?? 0) > 0;
    }

    public function customerDisplayName(): string
    {
        return (string) ($this->customer_name ?: $this->user?->name ?: __('Customer'));
    }

    public function customerDisplayEmail(): ?string
    {
        $email = trim((string) ($this->customer_email ?: $this->user?->email ?: ''));

        return $email !== '' ? $email : null;
    }

    public function customerDisplayPhone(): string
    {
        return (string) ($this->customer_phone
            ?: $this->shippingAddress?->phone
            ?: $this->address?->phone
            ?: '—');
    }

    public function paymentMethodLabel(): string
    {
        $key = strtolower((string) $this->payment_method);

        return match ($key) {
            'razorpay' => __('Razorpay (UPI, Cards, Netbanking)'),
            'cod' => __('Cash on Delivery'),
            default => $key !== '' ? Str::title(str_replace('_', ' ', $key)) : __('N/A'),
        };
    }

    public function paymentStatusLabel(): string
    {
        $opts = static::paymentStatusOptions();

        return $opts[$this->payment_status] ?? Str::title((string) $this->payment_status);
    }

    public function shippingAddressLines(): array
    {
        return $this->formatAddressLines($this->shippingAddress);
    }

    public function billingAddressLines(): array
    {
        if ($this->address) {
            return $this->formatAddressLines($this->address);
        }

        return $this->shippingAddressLines();
    }

    /**
     * @return list<string>
     */
    protected function formatAddressLines($address): array
    {
        if (! $address) {
            return [__('Not available')];
        }

        $lines = array_filter([
            $address->name ?? null,
            $address->line1 ?? null,
            $address->line2 ?? null,
            trim(implode(', ', array_filter([
                $address->city ?? null,
                $address->state ?? null,
                $address->pincode ?? null,
            ]))),
            isset($address->phone) && $address->phone ? __('Phone: :phone', ['phone' => $address->phone]) : null,
        ]);

        return $lines !== [] ? array_values($lines) : [__('Not available')];
    }

    public static function generateOrderNumber(): string
    {
        $startAt = 100001;

        $maxNumeric = (int) DB::table('orders')
            ->whereRaw("order_number REGEXP '^[0-9]+$'")
            ->lockForUpdate()
            ->selectRaw('COALESCE(MAX(CAST(order_number AS UNSIGNED)), 0) as max_num')
            ->value('max_num');

        return (string) max($startAt, $maxNumeric + 1);
    }

    /** Customer account lists: exclude failed orders, show placed/pending/paid/unpaid orders. */
    public function scopeVisibleInAccount($query)
    {
        return $query->where('payment_status', '!=', 'failed');
    }

    public function scopePaid($query)
    {
        return $query->where('payment_status', 'paid');
    }
}
