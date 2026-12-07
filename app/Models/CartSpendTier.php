<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CartSpendTier extends Model
{
    protected $fillable = [
        'min_amount',
        'discount_percent',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'min_amount' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('min_amount')->orderBy('sort_order')->orderBy('id');
    }

    protected static function booted(): void
    {
        static::saved(fn () => \App\Services\CartSpendOfferService::clearCache());
        static::deleted(fn () => \App\Services\CartSpendOfferService::clearCache());
    }
}
