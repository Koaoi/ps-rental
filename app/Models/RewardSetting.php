<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RewardSetting extends Model
{
    protected $fillable = ['name', 'points_required', 'duration_minutes', 'playstation_type_id', 'is_active'];

    protected function casts(): array
    {
        return [
            'points_required' => 'integer',
            'duration_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(PlaystationType::class, 'playstation_type_id');
    }
}