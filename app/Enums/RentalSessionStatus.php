<?php

namespace App\Enums;

enum RentalSessionStatus: string
{
    case Active = 'active';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Berjalan',
            self::Completed => 'Selesai',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'info',
            self::Completed => 'neutral',
        };
    }
}