<?php

namespace App\Support;

class Phone
{
    /** Normalisasi ke format 62xxxxxxxxxx. Null jika tidak valid. */
    public static function normalize(?string $raw): ?string
    {
        $digits = self::toInternational(self::digits($raw));

        return preg_match('/^62\d{8,13}$/', $digits) === 1 ? $digits : null;
    }

    /** Potongan nomor untuk pencarian (tanpa validasi panjang). */
    public static function fragment(string $raw): string
    {
        return self::toInternational(self::digits($raw));
    }

    private static function digits(?string $raw): string
    {
        return preg_replace('/\D+/', '', (string) $raw) ?? '';
    }

    private static function toInternational(string $digits): string
    {
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }
}