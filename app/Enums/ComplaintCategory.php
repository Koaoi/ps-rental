<?php

namespace App\Enums;

enum ComplaintCategory: string
{
    case ControllerDead = 'controller_dead';
    case ControllerBroken = 'controller_broken';
    case TvOff = 'tv_off';
    case NoDisplay = 'no_display';
    case Internet = 'internet';
    case AcHot = 'ac_hot';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ControllerDead => 'Stik/controller mati',
            self::ControllerBroken => 'Stik/controller rusak',
            self::TvOff => 'TV mati',
            self::NoDisplay => 'Layar tidak menampilkan gambar',
            self::Internet => 'Koneksi internet bermasalah',
            self::AcHot => 'AC atau ruangan terlalu panas',
            self::Other => 'Kendala lainnya',
        };
    }
}