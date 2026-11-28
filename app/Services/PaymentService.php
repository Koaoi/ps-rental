<?php

namespace App\Services;

use App\Enums\FoodOrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RentalTransactionStatus;
use App\Events\FoodOrderPaid;
use App\Exceptions\MidtransException;
use App\Models\FoodOrder;
use App\Models\Payment;
use App\Models\RentalTransaction;
use App\Models\Station;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private RentalFulfillmentService $fulfillment,
        private FoodOrderStateService $orderState,
        private MidtransClient $midtrans,
        private ActivityLogger $log,
    ) {}

    // ------------------------------------------------------------------ CASH (rental)

    public function payCash(RentalTransaction $rental, int $received, User $cashier): Payment
    {
        $expired = false;

        $payment = DB::transaction(function () use ($rental, $received, $cashier, &$expired) {
            Station::withTrashed()->lockForUpdate()->find($rental->station_id);
            $trx = RentalTransaction::lockForUpdate()->findOrFail($rental->id);

            if ($trx->status !== RentalTransactionStatus::Pending) {
                abort(409, 'Transaksi sudah berstatus '.$trx->status->value.'.');
            }

            if ($trx->hold_expires_at === null || $trx->hold_expires_at->lte(now())) {
                $trx->forceFill(['status' => RentalTransactionStatus::Expired])->save();
                $expired = true;

                return null;
            }

            if ($trx->payments()->where('status', PaymentStatus::Pending->value)->exists()) {
                abort(409, 'Ada pembayaran QRIS yang masih menunggu. Batalkan QRIS terlebih dahulu.');
            }

            if ($received < $trx->total_amount) {
                throw ValidationException::withMessages([
                    'received' => 'Uang yang diterima kurang dari total pembayaran.',
                ]);
            }

            if ($reason = $this->fulfillment->unfulfillableReason($trx)) {
                abort(409, $reason);
            }

            $payment = $trx->payments()->create([
                'order_id' => 'PAY-'.Str::upper((string) Str::ulid()),
                'method' => PaymentMethod::Cash,
                'status' => PaymentStatus::Paid,
                'amount' => $trx->total_amount,
                'cash_received' => $received,
                'cash_change' => $received - $trx->total_amount,
                'paid_at' => now(),
                'received_by' => $cashier->id,
            ]);

            $this->fulfillment->fulfill($trx, $cashier);

            $this->log->record('rental.paid_cash', $trx, [
                'amount' => $payment->amount,
                'received' => $received,
                'change' => $payment->cash_change,
            ], $cashier);

            return $payment;
        });

        if ($expired) {
            abort(409, 'Waktu penahanan transaksi sudah habis. Buat transaksi baru.');
        }

        return $payment;
    }

    // ------------------------------------------------------------------ QRIS rental

    /** Buat pembayaran QRIS rental. Idempoten: jika sudah ada QRIS pending yang valid, dikembalikan apa adanya. */
    public function createQris(RentalTransaction $rental, User $cashier): Payment
    {
        [$payment, $isNew] = DB::transaction(function () use ($rental, $cashier) {
            Station::withTrashed()->lockForUpdate()->find($rental->station_id);
            $trx = RentalTransaction::lockForUpdate()->findOrFail($rental->id);

            if ($trx->status !== RentalTransactionStatus::Pending) {
                abort(409, 'Transaksi sudah berstatus '.$trx->status->value.'.');
            }

            if ($trx->hold_expires_at === null || $trx->hold_expires_at->lte(now())) {
                abort(409, 'Waktu penahanan transaksi sudah habis. Buat transaksi baru.');
            }

            $existing = $trx->payments()->where('status', PaymentStatus::Pending->value)->first();

            if ($existing) {
                if (! $this->isReusableQris($existing)) {
                    abort(409, 'Pembayaran sebelumnya masih diproses. Coba lagi sebentar.');
                }

                return [$existing, false];
            }

            if ($reason = $this->fulfillment->unfulfillableReason($trx)) {
                abort(409, $reason);
            }

            $expiresAt = now()->addMinutes((int) config('rental.qris_minutes'));

            $payment = $trx->payments()->create([
                'order_id' => 'RNT-'.Str::upper((string) Str::ulid()),
                'method' => PaymentMethod::Qris,
                'status' => PaymentStatus::Pending,
                'amount' => $trx->total_amount,
                'expires_at' => $expiresAt,
                'received_by' => $cashier->id,
            ]);

            if ($trx->hold_expires_at->lt($expiresAt)) {
                $trx->forceFill(['hold_expires_at' => $expiresAt])->save();
            }

            return [$payment, true];
        });

        if (! $isNew) {
            return $payment;
        }

        // Panggilan HTTP dilakukan di luar DB transaction.
        try {
            $result = $this->midtrans->chargeQris(
                $payment->order_id,
                $payment->amount,
                "Rental {$rental->station_name} {$rental->duration_minutes} menit"
            );
        } catch (MidtransException $e) {
            $payment->forceFill(['status' => PaymentStatus::Failed, 'provider_status' => 'charge_failed'])->save();
            $this->log->record('payment.qris_charge_failed', $payment, ['error' => $e->getMessage()], $cashier);

            abort(502, 'Gagal membuat QRIS di Midtrans: '.$e->getMessage());
        }

        if (! $this->storeCharge($payment, $result)) {
            $payment->forceFill(['status' => PaymentStatus::Failed, 'provider_status' => 'no_qr'])->save();

            abort(502, 'Midtrans tidak mengembalikan QR. Coba lagi.');
        }

        $this->log->record('payment.qris_created', $payment, [
            'amount' => $payment->amount,
            'expires_at' => $payment->expires_at->toIso8601String(),
        ], $cashier);

        return $payment->refresh();
    }

    // ------------------------------------------------------------------ QRIS F&B

    /** Buat pembayaran QRIS untuk pesanan F&B. Idempoten seperti rental. */
    public function createFoodQris(FoodOrder $order): Payment
    {
        [$payment, $isNew] = DB::transaction(function () use ($order) {
            $locked = FoodOrder::lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== FoodOrderStatus::AwaitingPayment) {
                abort(409, 'Pesanan sudah berstatus '.$locked->status->label().'.');
            }

            if ($locked->expires_at->lte(now())) {
                abort(409, 'Pesanan sudah kedaluwarsa. Buat pesanan baru.');
            }

            $existing = $locked->payments()->where('status', PaymentStatus::Pending->value)->first();

            if ($existing) {
                if (! $this->isReusableQris($existing)) {
                    abort(409, 'Pembayaran sebelumnya masih diproses. Coba lagi sebentar.');
                }

                return [$existing, false];
            }

            $payment = $locked->payments()->create([
                'order_id' => 'FNB-'.Str::upper((string) Str::ulid()),
                'method' => PaymentMethod::Qris,
                'status' => PaymentStatus::Pending,
                'amount' => $locked->total_amount,
                'expires_at' => $locked->expires_at,
            ]);

            return [$payment, true];
        });

        if (! $isNew) {
            return $payment;
        }

        try {
            $result = $this->midtrans->chargeQris(
                $payment->order_id,
                $payment->amount,
                "Pesanan F&B {$order->station_name}"
            );
        } catch (MidtransException $e) {
            $this->failFoodCharge($payment, $order->id, 'charge_failed');
            $this->log->record('payment.qris_charge_failed', $payment, ['error' => $e->getMessage()]);

            abort(502, 'Gagal membuat QRIS di Midtrans. Coba lagi.');
        }

        if (! $this->storeCharge($payment, $result)) {
            $this->failFoodCharge($payment, $order->id, 'no_qr');

            abort(502, 'Midtrans tidak mengembalikan QR. Coba lagi.');
        }

        $this->log->record('payment.qris_created', $payment, [
            'amount' => $payment->amount,
            'order' => $order->code,
            'expires_at' => $payment->expires_at->toIso8601String(),
        ]);

        return $payment->refresh();
    }

    private function failFoodCharge(Payment $payment, int $orderId, string $reason): void
    {
        DB::transaction(function () use ($payment, $orderId, $reason) {
            $order = FoodOrder::lockForUpdate()->find($orderId);

            $payment->forceFill(['status' => PaymentStatus::Failed, 'provider_status' => $reason])->save();

            if ($order && $order->status === FoodOrderStatus::AwaitingPayment) {
                $this->orderState->transition($order, FoodOrderStatus::Cancelled, 'Gagal membuat QRIS', null, [
                    'cancelled_at' => now(),
                    'cancel_reason' => 'Gagal membuat QRIS',
                ]);
            }
        });
    }

    // ------------------------------------------------------------ UMUM (rental dan F&B)

    /** Dipanggil endpoint status: cek ke Midtrans paling sering sekali per 5 detik. */
    public function refreshPaymentStatus(Model $payable): void
    {
        $payment = $payable->payments()
            ->where('method', PaymentMethod::Qris->value)
            ->where('status', PaymentStatus::Pending->value)
            ->first();

        if (! $payment) {
            return;
        }

        if ($payment->last_checked_at && $payment->last_checked_at->gt(now()->subSeconds(5))) {
            return;
        }

        $this->reconcile($payment);
    }

    /** Batalkan QRIS pending. Mengembalikan false jika tidak ada QRIS pending. */
    public function cancelPendingQris(Model $payable, ?User $actor): bool
    {
        $payment = $payable->payments()
            ->where('method', PaymentMethod::Qris->value)
            ->where('status', PaymentStatus::Pending->value)
            ->first();

        if (! $payment) {
            return false;
        }

        // Pastikan belum dibayar tepat sebelum dibatalkan.
        $this->reconcile($payment);
        $payment->refresh();

        if ($payment->status === PaymentStatus::Paid) {
            abort(409, 'QRIS sudah dibayar dan tidak dapat dibatalkan.');
        }

        if ($payment->status === PaymentStatus::Pending) {
            try {
                $this->midtrans->cancel($payment->order_id);
                $data = $this->midtrans->status($payment->order_id);
            } catch (MidtransException) {
                abort(502, 'Gagal membatalkan QRIS di Midtrans. Coba lagi.');
            }

            $this->applyProviderStatus($payment->refresh(), $data, 'cancel');
            $payment->refresh();

            if ($payment->status === PaymentStatus::Paid) {
                abort(409, 'QRIS sudah dibayar dan tidak dapat dibatalkan.');
            }

            if ($payment->status === PaymentStatus::Pending) {
                abort(409, 'QRIS belum dapat dibatalkan. Coba lagi sebentar.');
            }
        }

        $this->log->record('payment.qris_cancelled', $payment, [], $actor);

        return true;
    }

    // ------------------------------------------------------------ REKONSILIASI

    /** Dipanggil scheduler tiap menit. Mencakup QRIS rental dan F&B. */
    public function reconcilePending(): int
    {
        $count = 0;

        Payment::where('method', PaymentMethod::Qris->value)
            ->where('status', PaymentStatus::Pending->value)
            ->where(fn ($q) => $q->whereNull('last_checked_at')
                ->orWhere('last_checked_at', '<=', now()->subSeconds(30)))
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->each(function (Payment $payment) use (&$count) {
                $this->reconcile($payment);
                $count++;
            });

        return $count;
    }

    /** Samakan status satu pembayaran dengan Midtrans. Jika sudah lewat batas, expire-kan di Midtrans. */
    public function reconcile(Payment $payment): string
    {
        if ($payment->status !== PaymentStatus::Pending) {
            return 'skipped';
        }

        // Ditandai di awal agar polling berulang tidak membanjiri Midtrans.
        $payment->forceFill(['last_checked_at' => now()])->save();

        try {
            $data = $this->midtrans->status($payment->order_id);
        } catch (MidtransException) {
            return 'provider_error';
        }

        if ((string) ($data['status_code'] ?? '') === '404') {
            // Order belum/tidak dikenal Midtrans. Beri waktu 2 menit sebelum dianggap gagal.
            if ($payment->created_at->lt(now()->subMinutes(2))) {
                DB::transaction(function () use ($payment) {
                    $locked = Payment::lockForUpdate()->find($payment->id);

                    if ($locked && $locked->status === PaymentStatus::Pending) {
                        $locked->forceFill(['status' => PaymentStatus::Failed, 'provider_status' => 'not_found'])->save();
                    }
                });
            }

            return 'not_found';
        }

        $result = $this->applyProviderStatus($payment, $data, 'reconcile');
        $payment->refresh();

        if ($payment->status === PaymentStatus::Pending && $payment->expires_at && $payment->expires_at->lte(now())) {
            $this->expireAtProvider($payment);
        }

        return $result;
    }

    private function expireAtProvider(Payment $payment): void
    {
        try {
            $this->midtrans->expire($payment->order_id);
            $data = $this->midtrans->status($payment->order_id);
        } catch (MidtransException) {
            return; // dicoba lagi pada sweep berikutnya
        }

        $this->applyProviderStatus($payment->refresh(), $data, 'expire');
    }

    // --------------------------------------------------------- HANDLER UTAMA

    /**
     * Satu-satunya pintu perubahan status pembayaran dari Midtrans (webhook, rekonsiliasi, cancel, expire).
     * Idempoten: payment yang sudah paid tidak diproses ulang. Melayani rental dan pesanan F&B.
     */
    public function applyProviderStatus(Payment $payment, array $data, string $source): string
    {
        $outcome = $this->mapOutcome($data);

        if ($outcome === null) {
            return 'ignored_status';
        }

        if ($outcome === 'paid' && isset($data['gross_amount'])) {
            $gross = (int) round((float) $data['gross_amount']);

            if ($gross !== $payment->amount) {
                $this->log->record('payment.amount_mismatch', $payment, [
                    'expected' => $payment->amount,
                    'received' => $gross,
                    'source' => $source,
                ]);

                return 'amount_mismatch';
            }
        }

        $isRental = $payment->payable_type === (new RentalTransaction)->getMorphClass();
        $isFood = $payment->payable_type === (new FoodOrder)->getMorphClass();

        if (! $isRental && ! $isFood) {
            return 'unsupported_payable';
        }

        return DB::transaction(function () use ($payment, $data, $outcome, $source, $isRental) {
            // Urutan lock: rental = station -> transaksi -> payment. F&B = pesanan -> payment.
            $payable = $isRental
                ? $this->lockRental($payment)
                : FoodOrder::lockForUpdate()->findOrFail($payment->payable_id);

            $locked = Payment::lockForUpdate()->findOrFail($payment->id);

            if ($locked->status === PaymentStatus::Paid) {
                return 'already_paid';
            }

            if ($outcome !== 'paid' && $locked->status !== PaymentStatus::Pending) {
                return 'noop';
            }

            $common = [
                'provider_status' => $data['transaction_status'] ?? null,
                'provider_transaction_id' => $data['transaction_id'] ?? $locked->provider_transaction_id,
                'last_checked_at' => now(),
            ];

            if ($outcome === 'pending') {
                $locked->forceFill($common)->save();

                return 'pending';
            }

            if ($outcome !== 'paid') {
                $newStatus = match ($outcome) {
                    'failed' => PaymentStatus::Failed,
                    'cancelled' => PaymentStatus::Cancelled,
                    'expired' => PaymentStatus::Expired,
                };

                $locked->forceFill($common + ['status' => $newStatus])->save();

                $this->log->record('payment.'.$outcome, $locked, [
                    'source' => $source,
                    'provider_status' => $common['provider_status'],
                ]);

                if (! $isRental) {
                    $this->closeUnpaidFoodOrder($payable, $outcome);
                }

                return $outcome;
            }

            $locked->forceFill($common + ['status' => PaymentStatus::Paid, 'paid_at' => now()])->save();

            if ($isRental) {
                $this->settleRental($payable, $locked, $source);
            } else {
                $this->settleFoodOrder($payable, $locked, $source);
            }

            return 'paid';
        });
    }

    private function lockRental(Payment $payment): RentalTransaction
    {
        $stationId = RentalTransaction::whereKey($payment->payable_id)->value('station_id');

        Station::withTrashed()->lockForUpdate()->find($stationId);

        return RentalTransaction::lockForUpdate()->findOrFail($payment->payable_id);
    }

    /** Dipanggil di dalam DB transaction dengan station, transaksi, dan payment sudah di-lock. */
    private function settleRental(RentalTransaction $trx, Payment $payment, string $source): void
    {
        if ($trx->status === RentalTransactionStatus::Paid) {
            $payment->forceFill([
                'needs_review' => true,
                'review_note' => 'Transaksi sudah lunas lewat pembayaran lain (pembayaran ganda). Perlu refund manual.',
            ])->save();

            $this->log->record('payment.needs_review', $payment, ['reason' => 'duplicate', 'source' => $source]);

            return;
        }

        $actor = $payment->received_by ? User::find($payment->received_by) : null;
        $reason = $this->fulfillment->unfulfillableReason($trx);

        if ($reason === null) {
            $this->fulfillment->fulfill($trx, $actor);

            $this->log->record('payment.qris_paid', $payment, [
                'amount' => $payment->amount,
                'rental' => $trx->code,
                'source' => $source,
            ], $actor);

            return;
        }

        // Uang sudah diterima tetapi sesi tidak dapat dijalankan: tandai untuk penanganan manual.
        $trx->forceFill([
            'status' => RentalTransactionStatus::Paid,
            'paid_at' => now(),
            'hold_expires_at' => null,
        ])->save();

        $payment->forceFill([
            'needs_review' => true,
            'review_note' => 'Pembayaran diterima tetapi tidak dapat diproses: '.$reason.' Perlu penanganan manual atau refund.',
        ])->save();

        $this->log->record('payment.needs_review', $payment, ['reason' => $reason, 'source' => $source]);
    }

    /** Dipanggil di dalam DB transaction dengan pesanan dan payment sudah di-lock. */
    private function settleFoodOrder(FoodOrder $order, Payment $payment, string $source): void
    {
        if ($order->paid_at !== null) {
            $payment->forceFill([
                'needs_review' => true,
                'review_note' => 'Pesanan sudah dibayar lewat pembayaran lain (pembayaran ganda). Perlu refund manual.',
            ])->save();

            $this->log->record('payment.needs_review', $payment, ['reason' => 'duplicate', 'source' => $source]);

            return;
        }

        // Dibayar setelah pesanan kedaluwarsa/dibatalkan: uang diterima, jadi pesanan tetap diproses.
        $late = $order->status !== FoodOrderStatus::AwaitingPayment;

        $this->orderState->transition(
            $order,
            FoodOrderStatus::Paid,
            $late ? 'Dibayar setelah pesanan '.$order->status->label() : 'Pembayaran QRIS diterima',
            null,
            ['paid_at' => now(), 'cancelled_at' => null, 'cancel_reason' => null],
        );

        if ($late) {
            $payment->forceFill([
                'needs_review' => true,
                'review_note' => 'Dibayar setelah pesanan kedaluwarsa atau dibatalkan. Konfirmasi ke pelanggan atau lakukan refund.',
            ])->save();
        }

        $this->log->record('payment.qris_paid', $payment, [
            'amount' => $payment->amount,
            'order' => $order->code,
            'late' => $late,
            'source' => $source,
        ]);

        $orderId = $order->id;

        // Dipicu setelah commit agar listener (langkah 8) hanya melihat data yang sudah tersimpan.
        DB::afterCommit(function () use ($orderId) {
            $fresh = FoodOrder::find($orderId);

            if ($fresh) {
                event(new FoodOrderPaid($fresh));
            }
        });
    }

    private function closeUnpaidFoodOrder(FoodOrder $order, string $outcome): void
    {
        if ($order->status !== FoodOrderStatus::AwaitingPayment) {
            return;
        }

        if ($outcome === 'expired') {
            $this->orderState->transition($order, FoodOrderStatus::Expired, 'QRIS kedaluwarsa');

            return;
        }

        $this->orderState->transition($order, FoodOrderStatus::Cancelled, 'Pembayaran gagal atau dibatalkan', null, [
            'cancelled_at' => now(),
            'cancel_reason' => 'Pembayaran gagal atau dibatalkan',
        ]);
    }

    private function isReusableQris(Payment $payment): bool
    {
        return $payment->method === PaymentMethod::Qris
            && $payment->expires_at?->gt(now())
            && ($payment->qr_string || $payment->qr_image_url);
    }

    /** Simpan hasil charge. False jika Midtrans tidak mengembalikan QR apa pun. */
    private function storeCharge(Payment $payment, array $result): bool
    {
        $imageUrl = collect($result['actions'] ?? [])->firstWhere('name', 'generate-qr-code')['url'] ?? null;
        $qrString = $result['qr_string'] ?? null;

        if (! $imageUrl && ! $qrString) {
            return false;
        }

        $payment->forceFill([
            'provider_transaction_id' => $result['transaction_id'] ?? null,
            'provider_status' => $result['transaction_status'] ?? 'pending',
            'qr_string' => $qrString,
            'qr_image_url' => $imageUrl,
            'last_checked_at' => now(),
        ])->save();

        return true;
    }

    private function mapOutcome(array $data): ?string
    {
        $status = $data['transaction_status'] ?? null;
        $fraud = $data['fraud_status'] ?? null;
        $code = (string) ($data['status_code'] ?? '');

        return match (true) {
            in_array($status, ['settlement', 'capture'], true)
                => ($code === '200' && ($fraud === null || $fraud === 'accept')) ? 'paid' : null,
            $status === 'pending' => 'pending',
            in_array($status, ['deny', 'failure'], true) => 'failed',
            $status === 'cancel' => 'cancelled',
            $status === 'expire' => 'expired',
            default => null,
        };
    }
}