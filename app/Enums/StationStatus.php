<?php

namespace App\Enums;

enum StationStatus: string
{
    case Available = 'available';
    case Occupied = 'occupied';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Tersedia',
            self::Occupied => 'Dipakai',
            self::Maintenance => 'Perawatan',
        };
    }
}