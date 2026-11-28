<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlaystationType extends Model
{
    protected $fillable = ['name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function prices(): HasMany
    {
        return $this->hasMany(RentalPrice::class);
    }

    public function stations(): HasMany
    {
        return $this->hasMany(Station::class);
    }

    /** Harga per jam yang berlaku sekarang, null jika belum ada. */
    public function currentPrice(): ?int
    {
        $price = $this->prices()
            ->where('effective_from', '<=', now())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->value('price_per_hour');

        return $price === null ? null : (int) $price;
    }
}