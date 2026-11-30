<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class FlashSale extends Model
{
    protected $fillable = [
        'product_id', 'discount_percent', 'sale_price', 'starts_at', 'ends_at', 'is_active',
    ];

    protected $casts = [
        'discount_percent' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function isLive(): bool
    {
        $now = now();
        return (bool) ($this->is_active && $this->starts_at <= $now && $this->ends_at >= $now);
    }

    public function status(): string
    {
        if (!$this->is_active) {
            return 'inactive';
        }
        $now = now();
        if ($this->starts_at > $now) {
            return 'upcoming';
        }
        if ($this->ends_at < $now) {
            return 'expired';
        }
        return 'active';
    }

    protected static function booted(): void
    {
        $flush = function () {
            Cache::forget('home.flash_sales');
        };
        static::saved($flush);
        static::deleted($flush);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
