<?php

namespace App\Enums;

enum SessionEndReason: string
{
    case Expired = 'expired';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Expired => 'Waktu habis',
            self::Manual => 'Diakhiri kasir',
        };
    }
}