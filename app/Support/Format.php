<?php

namespace App\Support;

class Format
{
    public static function rupiah(int|float|null $amount): string
    {
        return 'Rp '.number_format((int) $amount, 0, ',', '.');
    }

    public static function number(int|float|null $value): string
    {
        return number_format((int) $value, 0, ',', '.');
    }
}