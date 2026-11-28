<?php

namespace App\Services;

use App\Enums\FoodOrderStatus;
use App\Models\FoodOrder;
use App\Models\FoodOrderStatusHistory;
use App\Models\User;

/**
 * Satu-satunya tempat status pesanan F&B berubah (menulis riwayat dan log).
 * Pemanggil wajib sudah mengunci baris pesanan di dalam DB transaction.
 */
class FoodOrderStateService
{
    public function __construct(private ActivityLogger $log) {}

    public function transition(
        FoodOrder $order,
        FoodOrderStatus $to,
        ?string $note = null,
        ?User $actor = null,
        array $attributes = [],
    ): FoodOrder {
        $from = $order->status;

        $order->forceFill(array_merge(['status' => $to], $attributes))->save();

        FoodOrderStatusHistory::create([
            'food_order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'changed_by' => $actor?->id,
        ]);

        $this->log->record('food_order.'.$to->value, $order, [
            'from' => $from->value,
            'note' => $note,
            'code' => $order->code,
        ], $actor);

        return $order;
    }
}