<?php

namespace App\Support;

class Rupee
{
    public static function round($amount): int
    {
        return (int) round((float) $amount, 0, PHP_ROUND_HALF_UP);
    }
}
