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

    /** 6281234567890 menjadi 081234567890 untuk tampilan. */
    public static function whatsapp(?string $number): string
    {
        $number = (string) $number;

        return str_starts_with($number, '62') ? '0'.substr($number, 2) : $number;
    }
}