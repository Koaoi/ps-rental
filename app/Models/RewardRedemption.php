<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RewardRedemption extends Model
{
    protected $fillable = [
        'code', 'member_id', 'reward_setting_id', 'reward_name', 'points_spent', 'duration_minutes',
        'station_id', 'station_name', 'rental_session_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'points_spent' => 'integer',
            'duration_minutes' => 'integer',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(RentalSession::class, 'rental_session_id');
    }
}