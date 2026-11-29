<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Payment extends Model
{
    protected $fillable = [
        'order_id', 'method', 'status', 'amount',
        'cash_received', 'cash_change', 'paid_at', 'expires_at', 'received_by',
        'provider_transaction_id', 'provider_status', 'qr_string', 'qr_image_url',
        'last_checked_at', 'needs_review', 'review_note',
    ];

    protected $hidden = ['pending_key'];

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount' => 'integer',
            'cash_received' => 'integer',
            'cash_change' => 'integer',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'needs_review' => 'boolean',
        ];
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}