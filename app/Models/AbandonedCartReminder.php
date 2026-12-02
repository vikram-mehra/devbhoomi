<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AbandonedCartReminder extends Model
{
    public const TYPE_CART = 'cart';

    public const TYPE_ORDER = 'order';

    protected $fillable = [
        'type',
        'target_key',
        'user_id',
        'order_id',
        'claim_token',
        'claimed_at',
        'stage_1_sent_at',
        'stage_2_sent_at',
        'stage_3_sent_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'order_id' => 'integer',
        'claimed_at' => 'datetime',
        'stage_1_sent_at' => 'datetime',
        'stage_2_sent_at' => 'datetime',
        'stage_3_sent_at' => 'datetime',
    ];

    public static function cartKey(int $userId): string
    {
        return self::TYPE_CART.':'.$userId;
    }

    public static function orderKey(int $orderId): string
    {
        return self::TYPE_ORDER.':'.$orderId;
    }

    public static function stageColumn(int $stage): string
    {
        $columns = [
            1 => 'stage_1_sent_at',
            2 => 'stage_2_sent_at',
            3 => 'stage_3_sent_at',
        ];
        if (! isset($columns[$stage])) {
            throw new \InvalidArgumentException("Unknown abandoned-cart reminder stage: {$stage}");
        }

        return $columns[$stage];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
