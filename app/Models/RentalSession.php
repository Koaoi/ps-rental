<?php

namespace App\Models;

use App\Enums\RentalSessionStatus;
use App\Enums\SessionEndReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentalSession extends Model
{
    protected $fillable = [
        'station_id', 'rental_transaction_id', 'member_id',
        'station_name', 'ps_type_name', 'hourly_price',
        'is_reward', 'status', 'started_at', 'ends_at', 'ended_at', 'end_reason',
        'total_minutes', 'started_by', 'ended_by',
    ];

    protected $hidden = ['active_station_id'];

    protected function casts(): array
    {
        return [
            'status' => RentalSessionStatus::class,
            'end_reason' => SessionEndReason::class,
            'is_reward' => 'boolean',
            'hourly_price' => 'integer',
            'total_minutes' => 'integer',
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class)->withTrashed();
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(RentalTransaction::class, 'rental_transaction_id');
    }

    public function extensions(): HasMany
    {
        return $this->hasMany(RentalSessionExtension::class)->orderBy('id');
    }

    public function remainingSeconds(): int
    {
        if ($this->status !== RentalSessionStatus::Active) {
            return 0;
        }

        return max(0, $this->ends_at->getTimestamp() - now()->getTimestamp());
    }
}