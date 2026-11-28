<?php

namespace App\Enums;

enum FoodOrderStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Processing = 'processing';
    case Ready = 'ready';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Menunggu pembayaran',
            self::Paid => 'Dibayar',
            self::Processing => 'Diproses',
            self::Ready => 'Siap',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
            self::Expired => 'Kedaluwarsa',
        };
    }

    /** Warna badge di dashboard admin. */
    public function tone(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'warn',
            self::Paid, self::Processing => 'info',
            self::Ready, self::Completed => 'ok',
            self::Cancelled => 'bad',
            self::Expired => 'neutral',
        };
    }
}