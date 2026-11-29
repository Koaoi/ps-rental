<?php

namespace App\Enums;

enum RentalTransactionType: string
{
    case New = 'new';
    case Extension = 'extension';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Rental baru',
            self::Extension => 'Perpanjangan',
        };
    }
}