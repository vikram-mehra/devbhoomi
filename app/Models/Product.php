<?php

namespace App\Models;

use App\Services\ProductStorefrontService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected $fillable = [
        'vendor_id', 'menu_item_id', 'name', 'slug', 'weight_kg', 'sku', 'barcode', 'brand', 'gst', 'hsn', 'description', 'short_description',
        'base_price', 'compare_price', 'rating_avg', 'rating_count', 'sales_count',
        'is_active', 'is_featured', 'meta_title', 'meta_description', 'meta_keywords', 'canonical_url', 'og_image', 'variant_label',
    ];

    protected $casts = [
        'weight_kg' => 'decimal:3',
        'gst' => 'decimal:2',
        'base_price' => 'decimal:2',
        'compare_price' => 'decimal:2',
        'rating_avg' => 'decimal:2',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
    ];

    protected static function booted(): void
    {
        $flush = static function () {
            app(ProductStorefrontService::class)->flushHomeCaches();
        };
        static::saved($flush);
        static::deleted($flush);
    }

    public function scopeStorefront(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereHas('vendor', fn ($q) => $q->where('status', 'approved'));
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->orderBy('sort_order');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * Variants shown on storefront (active only; stock checked per action).
     */
    public function storefrontVariants()
    {
        return $this->variants()->where('status', ProductVariant::STATUS_ACTIVE);
    }

    /**
     * Published within the last 30 days.
     */
    public function isNew(): bool
    {
        return (bool) ($this->created_at && $this->created_at->greaterThanOrEqualTo(now()->subDays(30)));
    }

    public function flashSale(): HasOne
    {
        return $this->hasOne(FlashSale::class)->where('is_active', true)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now());
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class)->where('is_approved', true);
    }

    /** Formatted weight for PDP (e.g. "1 kg", "500 gm"), or null if not set. */
    public function formattedWeightKg(): ?string
    {
        if ($this->weight_kg === null || $this->weight_kg === '') {
            return null;
        }
        $kg = (float) $this->weight_kg;
        if ($kg <= 0) {
            return null;
        }

        if ($kg < 1) {
            $grams = (int) round($kg * 1000);
            if ($grams <= 0) {
                return null;
            }
            if ($grams >= 1000) {
                return '1 '.__('kg');
            }

            return $grams.' '.__('gm');
        }

        $text = rtrim(rtrim(number_format($kg, 3, '.', ''), '0'), '.');

        return $text.' '.__('kg');
    }

    public function effectivePrice(): float
    {
        $flash = $this->relationLoaded('flashSale')
            ? $this->flashSale
            : $this->flashSale()->first();
        if ($flash) {
            if ($flash->discount_percent > 0) {
                return round((float) $this->base_price * (1 - ((float) $flash->discount_percent / 100)), 2);
            }
            if ($flash->sale_price !== null && (float) $flash->sale_price > 0) {
                return (float) $flash->sale_price;
            }
        }

        return (float) $this->base_price;
    }

    /**
     * Public URL for a product_images.path value, or null if missing / use placeholder instead.
     * Picsum and other random stock URLs are ignored so card art matches the product title.
     */
    public static function publicImageUrl(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }
        $path = trim($path);
        if (Str::startsWith($path, ['http://', 'https://'])) {
            if (Str::contains(Str::lower($path), 'picsum.photos')) {
                return null;
            }

            return $path;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        return $disk->url($path);
    }

    /** Branded placeholder when no real image (teal blocks, product name as label). */
    public function namedPlaceholderUrl(bool $alternate = false): string
    {
        $bg = $alternate ? '0f766e' : '14b8a6';
        $text = rawurlencode(Str::limit($this->name, 24));

        return 'https://placehold.co/520x620/'.$bg.'/ffffff?text='.$text;
    }

    public function primaryImageUrl(): ?string
    {
        $im = $this->relationLoaded('images')
            ? $this->images->first()
            : ($this->relationLoaded('primaryImage') ? $this->primaryImage : $this->primaryImage()->first());

        return ($im && $im->path) ? self::publicImageUrl($im->path) : null;
    }

    /**
     * Primary / secondary image URLs for product cards (listing + home swiper).
     */
    public function cardImageUrls(): array
    {
        $imgs = $this->relationLoaded('images')
            ? $this->images
            : $this->images()->get();

        $img1 = $imgs->first();
        $img2 = $imgs->skip(1)->first();

        $primaryResolved = ($img1 && $img1->path) ? self::publicImageUrl($img1->path) : null;
        $url1 = $primaryResolved ?? $this->namedPlaceholderUrl(false);

        $secondaryResolved = ($img2 && $img2->path) ? self::publicImageUrl($img2->path) : null;
        if ($secondaryResolved) {
            $url2 = $secondaryResolved;
        } elseif ($primaryResolved) {
            $url2 = $url1;
        } else {
            $url2 = $this->namedPlaceholderUrl(true);
        }

        return [$url1, $url2];
    }

    /**
     * Parse numeric weight in grams from variant size string (e.g. "5kg" => 5000, "500gm" => 500).
     */
    public static function parseSizeWeight(?string $size): float
    {
        if ($size === null || trim($size) === '') {
            return 0.0;
        }

        $s = strtolower(trim($size));

        if (preg_match('/^([\d.]+)\s*(kg|kgs|k\.g\.)\b/i', $s, $m)) {
            return ((float) $m[1]) * 1000.0;
        }

        if (preg_match('/^([\d.]+)\s*(g|gm|gms|gram|grams)\b/i', $s, $m)) {
            return (float) $m[1];
        }

        if (preg_match('/^([\d.]+)\s*(l|ltr|litre|liter|litres|liters)\b/i', $s, $m)) {
            return ((float) $m[1]) * 1000.0;
        }

        if (preg_match('/^([\d.]+)\s*(ml|millilitre|milliliter)\b/i', $s, $m)) {
            return (float) $m[1];
        }

        $clothingRanks = [
            'xs' => 10, 's' => 20, 'm' => 30, 'l' => 40, 'xl' => 50,
            '2xl' => 60, 'xxl' => 60, '3xl' => 70, 'xxxl' => 70, '4xl' => 80, '5xl' => 90,
        ];
        if (isset($clothingRanks[$s])) {
            return (float) $clothingRanks[$s];
        }

        if (preg_match('/^([\d.]+)/', $s, $m)) {
            return (float) $m[1];
        }

        return 0.0;
    }

    /**
     * Determine the default selected variant for product cards, quick view and PDP.
     * Orders variants from smallest size/weight to largest:
     * - Selects the smallest variant that is buyable (in stock), e.g. 500gm before 1kg.
     * - If the smallest is out of stock, selects the next smallest buyable (e.g. 1kg).
     * - If all variants are out of stock, selects the smallest variant overall.
     * Variants with no readable size go last.
     * Keep in sync with the JS in market/product.blade.php (applyColorFilter)
     * and market/partials/scripts-quick-view.blade.php.
     */
    public function defaultVariant(?iterable $variants = null): ?ProductVariant
    {
        $vars = $variants !== null
            ? collect($variants)
            : ($this->relationLoaded('variants') ? $this->variants : $this->variants()->get());

        if ($vars->isEmpty()) {
            return null;
        }

        $activeVars = $vars->filter(fn ($v) => $v->isActiveStatus())->values();
        if ($activeVars->isEmpty()) {
            $activeVars = $vars->values();
        }

        // Sort from smallest size/weight to largest (e.g. 500gm < 1kg < 2kg < 5kg)
        $sortedAsc = $activeVars->sort(function ($a, $b) {
            $wa = self::parseSizeWeight($a->size);
            $wb = self::parseSizeWeight($b->size);
            if ($wa !== $wb) {
                if ($wa <= 0) {
                    return 1; // unknown size last
                }
                if ($wb <= 0) {
                    return -1;
                }
                return $wa <=> $wb; // Smallest weight first
            }
            $pa = (float) $a->effectivePrice();
            $pb = (float) $b->effectivePrice();
            if ($pa !== $pb) {
                return $pa <=> $pb; // Lowest price first
            }
            return $a->id <=> $b->id;
        })->values();

        // 1. Smallest variant that is in stock (buyable)
        $smallestBuyable = $sortedAsc->first(fn ($v) => $v->isBuyable());
        if ($smallestBuyable) {
            return $smallestBuyable;
        }

        // 2. If all out of stock, default to the smallest variant overall
        return $sortedAsc->first();
    }
}
