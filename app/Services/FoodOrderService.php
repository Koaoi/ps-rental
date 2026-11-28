<?php

namespace App\Services;

use App\Enums\FoodOrderStatus;
use App\Enums\PaymentStatus;
use App\Models\FoodOrder;
use App\Models\FoodOrderItem;
use App\Models\FoodOrderStatusHistory;
use App\Models\FoodProduct;
use App\Models\RentalSession;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FoodOrderService
{
    public function __construct(
        private FoodOrderStateService $state,
        private PaymentService $payments,
        private ActivityLogger $log,
    ) {}

    /**
     * Buat pesanan dari guest. Harga diambil dari database, bukan dari request.
     *
     * @param  array<int, array{product_id: int|string, quantity: int|string}>  $lines
     */
    public function create(Station $station, array $lines, ?string $note, ?string $ip): FoodOrder
    {
        // Gabungkan baris dengan produk yang sama.
        $quantities = [];

        foreach ($lines as $line) {
            $id = (int) $line['product_id'];
            $quantities[$id] = ($quantities[$id] ?? 0) + (int) $line['quantity'];
        }

        $maxQty = (int) config('food.max_quantity');

        foreach ($quantities as $qty) {
            if ($qty > $maxQty) {
                throw ValidationException::withMessages(['items' => "Jumlah per produk maksimal {$maxQty}."]);
            }
        }

        return DB::transaction(function () use ($station, $quantities, $note, $ip) {
            $awaiting = FoodOrder::where('station_id', $station->id)
                ->where('status', FoodOrderStatus::AwaitingPayment->value)
                ->where('expires_at', '>', now())
                ->count();

            if ($awaiting >= (int) config('food.max_awaiting_per_station')) {
                abort(429, 'Terlalu banyak pesanan yang menunggu pembayaran dari station ini. Selesaikan atau batalkan pesanan sebelumnya.');
            }

            $products = FoodProduct::with('category')
                ->whereIn('id', array_keys($quantities))
                ->get()
                ->keyBy('id');

            $problems = [];
            $total = 0;
            $count = 0;
            $rows = [];

            foreach ($quantities as $id => $qty) {
                $product = $products->get($id);

                if (! $product) {
                    $problems[] = "Produk #{$id} tidak ditemukan.";

                    continue;
                }

                if (! $product->is_available || ! $product->category?->is_active) {
                    $problems[] = "{$product->name} sedang tidak tersedia.";

                    continue;
                }

                $subtotal = $product->price * $qty;
                $total += $subtotal;
                $count += $qty;

                $rows[] = [
                    'food_product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $product->price,
                    'quantity' => $qty,
                    'subtotal' => $subtotal,
                ];
            }

            if ($problems !== []) {
                throw ValidationException::withMessages(['items' => $problems]);
            }

            if ($total <= 0) {
                throw ValidationException::withMessages(['items' => 'Total pesanan tidak valid.']);
            }

            $order = FoodOrder::create([
                'code' => 'FNB-'.Str::upper((string) Str::ulid()),
                'station_id' => $station->id,
                'station_name' => $station->name,
                'rental_session_id' => RentalSession::where('station_id', $station->id)
                    ->where('status', 'active')->value('id'),
                'status' => FoodOrderStatus::AwaitingPayment,
                'total_amount' => $total,
                'item_count' => $count,
                'note' => $note,
                'customer_ip' => $ip,
                'expires_at' => now()->addMinutes((int) config('food.qris_minutes')),
            ]);

            foreach ($rows as $row) {
                FoodOrderItem::create($row + ['food_order_id' => $order->id]);
            }

            FoodOrderStatusHistory::create([
                'food_order_id' => $order->id,
                'from_status' => null,
                'to_status' => FoodOrderStatus::AwaitingPayment,
            ]);

            $this->log->record('food_order.created', $order, [
                'code' => $order->code,
                'station' => $order->station_name,
                'total' => $total,
                'items' => $count,
            ]);

            return $order;
        });
    }

    /** Guest membatalkan pesanan yang belum dibayar. */
    public function cancelAwaiting(FoodOrder $order): FoodOrder
    {
        // Mematikan QRIS di Midtrans lebih dulu. Menolak (409) jika ternyata sudah dibayar.
        $this->payments->cancelPendingQris($order, null);

        return DB::transaction(function () use ($order) {
            $locked = FoodOrder::lockForUpdate()->findOrFail($order->id);

            if ($locked->paid_at !== null) {
                abort(409, 'Pesanan sudah dibayar dan tidak dapat dibatalkan dari sini.');
            }

            if ($locked->status === FoodOrderStatus::AwaitingPayment) {
                $this->state->transition($locked, FoodOrderStatus::Cancelled, 'Dibatalkan pelanggan', null, [
                    'cancelled_at' => now(),
                    'cancel_reason' => 'Dibatalkan pelanggan',
                ]);
            }

            return $locked;
        });
    }

    /** Ubah status pesanan yang sudah dibayar (kasir/admin). Hanya maju, atau batal dengan catatan. */
    public function updateStatus(FoodOrder $order, FoodOrderStatus $to, ?string $note, User $actor): FoodOrder
    {
        return DB::transaction(function () use ($order, $to, $note, $actor) {
            $locked = FoodOrder::lockForUpdate()->findOrFail($order->id);

            if ($locked->paid_at === null) {
                abort(404); // pesanan belum dibayar bukan bagian dari antrean kasir
            }

            $from = $locked->status;

            if (! in_array($from, [FoodOrderStatus::Paid, FoodOrderStatus::Processing, FoodOrderStatus::Ready], true)) {
                abort(409, 'Pesanan berstatus '.$from->label().' dan tidak dapat diubah lagi.');
            }

            $rank = ['paid' => 1, 'processing' => 2, 'ready' => 3, 'completed' => 4];
            $attributes = ['handled_by' => $actor->id];

            if ($to === FoodOrderStatus::Cancelled) {
                if ($note === null || trim($note) === '') {
                    throw ValidationException::withMessages(['note' => 'Alasan pembatalan wajib diisi.']);
                }

                $attributes += ['cancelled_at' => now(), 'cancel_reason' => $note];
            } else {
                if (! isset($rank[$to->value]) || $to === FoodOrderStatus::Paid || $rank[$to->value] <= $rank[$from->value]) {
                    abort(409, "Perubahan status dari {$from->label()} ke {$to->label()} tidak valid.");
                }

                if ($to === FoodOrderStatus::Completed) {
                    $attributes += ['completed_at' => now()];
                }
            }

            $this->state->transition($locked, $to, $note, $actor, $attributes);

            if ($to === FoodOrderStatus::Cancelled) {
                // Uang sudah diterima: tandai untuk refund manual.
                $locked->payments()->where('status', PaymentStatus::Paid->value)->update([
                    'needs_review' => true,
                    'review_note' => 'Pesanan dibatalkan setelah dibayar: '.$note.'. Perlu refund manual.',
                ]);
            }

            return $locked;
        });
    }

    /** Dipanggil scheduler: tutup pesanan menunggu bayar yang sudah lewat batas. */
    public function expireStale(): int
    {
        $count = 0;

        FoodOrder::where('status', FoodOrderStatus::AwaitingPayment->value)
            ->where('expires_at', '<=', now())
            ->get(['id'])
            ->each(function (FoodOrder $row) use (&$count) {
                DB::transaction(function () use ($row, &$count) {
                    $order = FoodOrder::lockForUpdate()->find($row->id);

                    if (! $order
                        || $order->status !== FoodOrderStatus::AwaitingPayment
                        || $order->expires_at->gt(now())) {
                        return;
                    }

                    $hasPending = $order->payments()->where('status', PaymentStatus::Pending->value)->exists();

                    // QRIS yang masih pending ditutup oleh rekonsiliasi. Beri toleransi 5 menit
                    // jika Midtrans tidak dapat dijangkau.
                    if ($hasPending && $order->expires_at->gt(now()->subMinutes(5))) {
                        return;
                    }

                    $this->state->transition($order, FoodOrderStatus::Expired, 'Waktu pembayaran habis');
                    $count++;
                });
            });

        return $count;
    }
}