<?php

namespace App\Models;

use App\Enums\FoodOrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class FoodOrder extends Model
{
    protected $fillable = [
        'code', 'station_id', 'station_name', 'rental_session_id', 'status', 'total_amount', 'item_count',
        'note', 'customer_ip', 'expires_at', 'paid_at', 'completed_at', 'cancelled_at', 'cancel_reason', 'handled_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => FoodOrderStatus::class,
            'total_amount' => 'integer',
            'item_count' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(FoodOrderItem::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(FoodOrderStatusHistory::class)->orderBy('id');
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** Potongan kode pendek untuk dibacakan/ditampilkan di kasir. */
    public function shortCode(): string
    {
        return Str::substr($this->code, -6);
    }
}