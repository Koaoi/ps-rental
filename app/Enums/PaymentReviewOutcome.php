<?php

namespace App\Enums;

enum PaymentReviewOutcome: string
{
    case Refunded = 'refunded';
    case Confirmed = 'confirmed';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Refunded => 'Sudah direfund ke pelanggan',
            self::Confirmed => 'Sudah dikonfirmasi ke pelanggan (tanpa refund)',
            self::Other => 'Penanganan lain',
        };
    }
}