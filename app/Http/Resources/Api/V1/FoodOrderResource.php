<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FoodOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'short_code' => $this->shortCode(),
            'station' => ['id' => $this->station_id, 'name' => $this->station_name],
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'total_amount' => $this->total_amount,
            'item_count' => $this->item_count,
            'note' => $this->note,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'product_id' => $i->food_product_id,
                'name' => $i->product_name,
                'unit_price' => $i->unit_price,
                'quantity' => $i->quantity,
                'subtotal' => $i->subtotal,
            ])->values()),
            'payment' => $this->whenLoaded('payments', function () {
                $payment = $this->payments->sortByDesc('id')->first();

                return $payment ? [
                    'order_id' => $payment->order_id,
                    'method' => $payment->method->value,
                    'status' => $payment->status->value,
                    'amount' => $payment->amount,
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                    'needs_review' => $payment->needs_review,
                    'review_note' => $payment->review_note,
                ] : null;
            }),
            'created_at' => $this->created_at->toIso8601String(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'handled_by' => $this->whenLoaded('handler', fn () => $this->handler?->name),
            'histories' => $this->whenLoaded('histories', fn () => $this->histories->map(fn ($h) => [
                'from' => $h->from_status?->value,
                'to' => $h->to_status->value,
                'to_label' => $h->to_status->label(),
                'note' => $h->note,
                'by' => $h->user?->name,
                'at' => $h->created_at?->toIso8601String(),
            ])->values()),
            'server_time' => now()->toIso8601String(),
        ];
    }
}