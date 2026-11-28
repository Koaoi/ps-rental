<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffNotification extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['type', 'severity', 'title', 'body', 'data', 'dedupe_key', 'created_by'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function reads(): HasMany
    {
        return $this->hasMany(StaffNotificationRead::class, 'notification_id');
    }
}