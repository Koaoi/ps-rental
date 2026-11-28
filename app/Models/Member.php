<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends Model
{
    // total_points dan member_code sengaja tidak mass-assignable: hanya diubah oleh service.
    protected $fillable = ['name', 'whatsapp', 'email', 'birth_date', 'is_active', 'source', 'registered_by'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'total_points' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function pointTransactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(RewardRedemption::class);
    }
}