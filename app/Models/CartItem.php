<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItem extends Model
{
    protected $fillable = [
        'user_id',
        'session_id',
        'product_variant_id',
        'qty',
        'unit_price',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'product_variant_id' => 'integer',
        'qty' => 'integer',
        'unit_price' => 'decimal:2',
    ];

    /**
     * Price locked when the item was added. Later flash sales do not change it.
     */
    public function cartUnitPrice(): float
    {
        if ($this->unit_price !== null && $this->unit_price !== '') {
            return (float) \App\Support\Rupee::round($this->unit_price);
        }

        $this->loadMissing('variant');

        return $this->variant ? (float) \App\Support\Rupee::round($this->variant->unitPrice()) : 0.0;
    }
    
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
