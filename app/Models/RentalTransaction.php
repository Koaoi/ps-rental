<?php

namespace App\Models;

use App\Enums\RentalTransactionStatus;
use App\Enums\RentalTransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class RentalTransaction extends Model
{
    protected $fillable = [
        'code', 'type', 'station_id', 'rental_session_id', 'member_id',
        'station_name', 'ps_type_name', 'hourly_price', 'duration_minutes', 'total_amount',
        'status', 'hold_expires_at', 'paid_at', 'created_by',
    ];

    protected $hidden = ['hold_station_id'];

    protected function casts(): array
    {
        return [
            'type' => RentalTransactionType::class,
            'status' => RentalTransactionStatus::class,
            'hourly_price' => 'integer',
            'duration_minutes' => 'integer',
            'total_amount' => 'integer',
            'hold_expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class)->withTrashed();
    }

    /** Sesi yang dihasilkan (rental baru) atau sesi yang diperpanjang (perpanjangan). */
    public function session(): BelongsTo
    {
        return $this->belongsTo(RentalSession::class, 'rental_session_id');
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }
}