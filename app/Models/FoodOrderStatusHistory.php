<?php

namespace App\Models;

use App\Enums\FoodOrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodOrderStatusHistory extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['food_order_id', 'from_status', 'to_status', 'note', 'changed_by'];

    protected function casts(): array
    {
        return [
            'from_status' => FoodOrderStatus::class,
            'to_status' => FoodOrderStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}