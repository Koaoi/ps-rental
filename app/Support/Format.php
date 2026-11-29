<?php

namespace App\Support;

use Carbon\CarbonInterface;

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

    /** 90 menjadi "1 jam 30 menit". */
    public static function minutes(int|float|null $minutes): string
    {
        $minutes = max(0, (int) $minutes);
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return match (true) {
            $h > 0 && $m > 0 => "{$h} jam {$m} menit",
            $h > 0 => "{$h} jam",
            default => "{$m} menit",
        };
    }

    public static function dateTime(?CarbonInterface $date): string
    {
        return $date ? $date->translatedFormat('j M Y, H:i') : '-';
    }
}