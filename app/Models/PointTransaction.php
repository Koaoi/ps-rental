<?php

namespace App\Models;

use App\Enums\PointTransactionType;
use Illuminate\Database\Eloquent\Model;

class PointTransaction extends Model
{
    const UPDATED_AT = null;

    protected $fillable = [
        'member_id', 'type', 'points', 'balance_after', 'ref_type', 'ref_id', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => PointTransactionType::class,
            'points' => 'integer',
            'balance_after' => 'integer',
        ];
    }
}