<?php

namespace App\Services;

final class Money
{
    public static function format(int|float|string $value, ?string $currency = null): string
    {
        $amount = (int) $value;

        return number_format($amount / 100, $amount % 100 ? 2 : 0).' '.($currency ?: Desk::brand()['currency']);
    }
}
