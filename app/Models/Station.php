<?php

namespace App\Models;

use App\Enums\StationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Station extends Model
{
    use SoftDeletes;

    protected $fillable = ['playstation_type_id', 'name', 'hourly_price_override', 'status'];

    protected $hidden = ['active_name'];

    protected function casts(): array
    {
        return [
            'status' => StationStatus::class,
            'hourly_price_override' => 'integer',
        ];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(PlaystationType::class, 'playstation_type_id');
    }

    public function qrTokens(): HasMany
    {
        return $this->hasMany(StationQrToken::class);
    }

    public function activeQrToken(): HasOne
    {
        return $this->hasOne(StationQrToken::class)->whereNull('revoked_at');
    }

    public function activeSession(): HasOne
    {
        return $this->hasOne(RentalSession::class)->where('status', 'active');
    }

    /** Rental baru yang menunggu pembayaran dan masih menahan station. */
    public function liveHold(): HasOne
    {
        return $this->hasOne(RentalTransaction::class)
            ->where('type', 'new')
            ->where('status', 'pending')
            ->where('hold_expires_at', '>', now());
    }

    /** Harga efektif: override station jika ada, selain itu harga tipe yang berlaku. */
    public function hourlyPrice(): ?int
    {
        return $this->hourly_price_override ?? $this->type?->currentPrice();
    }
}