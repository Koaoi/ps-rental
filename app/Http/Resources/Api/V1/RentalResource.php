<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RentalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'station' => [
                'id' => $this->station_id,
                'name' => $this->station_name,
                'type' => $this->ps_type_name,
            ],
            'session_id' => $this->rental_session_id,
            'duration_minutes' => $this->duration_minutes,
            'hourly_price' => $this->hourly_price,
            'total_amount' => $this->total_amount,
            'hold_expires_at' => $this->hold_expires_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'payment' => $this->whenLoaded('payments',
                fn () => $this->paymentData($this->payments->first(fn ($p) => $p->status === PaymentStatus::Paid))),
            'pending_payment' => $this->whenLoaded('payments',
                fn () => $this->paymentData($this->payments->first(fn ($p) => $p->status === PaymentStatus::Pending))),
            'needs_review' => $this->whenLoaded('payments',
                fn () => $this->payments->contains(fn ($p) => $p->needs_review)),
            'session' => $this->whenLoaded('session',
                fn () => $this->session ? new SessionResource($this->session) : null),
            'server_time' => now()->toIso8601String(),
        ];
    }

    private function paymentData(?Payment $payment): ?array
    {
        if (! $payment) {
            return null;
        }

        return [
            'order_id' => $payment->order_id,
            'method' => $payment->method->value,
            'status' => $payment->status->value,
            'amount' => $payment->amount,
            'cash_received' => $payment->cash_received,
            'cash_change' => $payment->cash_change,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'expires_at' => $payment->expires_at?->toIso8601String(),
            'qr_string' => $payment->qr_string,
            'qr_image_url' => $payment->qr_image_url,
            'needs_review' => $payment->needs_review,
            'review_note' => $payment->review_note,
        ];
    }
}