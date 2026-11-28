<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StationQrToken extends Model
{
    protected $fillable = ['station_id', 'token_hash', 'token_encrypted', 'revoked_at'];

    protected $hidden = ['token_hash', 'token_encrypted', 'active_station_id'];

    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'revoked_at' => 'datetime',
        ];
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }
}