<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RentalSessionExtension extends Model
{
    protected $fillable = [
        'rental_session_id', 'rental_transaction_id', 'minutes_added',
        'previous_ends_at', 'new_ends_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'minutes_added' => 'integer',
            'previous_ends_at' => 'datetime',
            'new_ends_at' => 'datetime',
        ];
    }
}