<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RentalPrice extends Model
{
    protected $fillable = ['playstation_type_id', 'price_per_hour', 'effective_from', 'created_by'];

    protected function casts(): array
    {
        return [
            'price_per_hour' => 'integer',
            'effective_from' => 'datetime',
        ];
    }
}