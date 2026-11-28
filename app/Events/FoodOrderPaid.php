<?php

namespace App\Events;

use App\Models\FoodOrder;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Dipicu setelah pesanan F&B terbayar (setelah commit). Listener notifikasi kasir dipasang di langkah 8. */
class FoodOrderPaid
{
    use Dispatchable, SerializesModels;

    public function __construct(public FoodOrder $order) {}
}