<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\RentalTransactionType;
use App\Events\StaffNotificationCreated;
use App\Models\Complaint;
use App\Models\FoodOrder;
use App\Models\Payment;
use App\Models\RentalSession;
use App\Models\RentalTransaction;
use App\Models\StaffNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class NotificationService
{
    /** Bentuk data yang sama untuk API dan siaran realtime. */
    public static function payload(StaffNotification $n): array
    {
        return [
            'id' => $n->id,
            'type' => $n->type,
            'severity' => $n->severity,
            'title' => $n->title,
            'body' => $n->body,
            'data' => $n->data ?? [],
            'created_at' => $n->created_at?->toIso8601String(),
        ];
    }

    /**
     * Simpan notifikasi lalu siarkan setelah transaksi (jika ada) commit.
     * Tidak pernah melempar exception: urusan notifikasi tidak boleh menggagalkan proses bisnis.
     * Mengembalikan null jika duplikat (dedupe_key sudah ada) atau gagal disimpan.
     */
    public function publish(
        string $type,
        string $title,
        ?string $body = null,
        array $data = [],
        string $severity = 'info',
        ?string $dedupeKey = null,
        ?int $createdBy = null,
    ): ?StaffNotification {
        try {
            if ($dedupeKey !== null && StaffNotification::where('dedupe_key', $dedupeKey)->exists()) {
                return null;
            }

            $notification = StaffNotification::create([
                'type' => $type,
                'severity' => $severity,
                'title' => Str::limit($title, 150, ''),
                'body' => $body !== null ? Str::limit($body, 500, '') : null,
                'data' => $data ?: null,
                'dedupe_key' => $dedupeKey,
                'created_by' => $createdBy,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        DB::afterCommit(fn () => $this->broadcast($notification));

        return $notification;
    }

    private function broadcast(StaffNotification $notification): void
    {
        try {
            event(new StaffNotificationCreated($notification));
        } catch (Throwable $e) {
            // Reverb mati atau tidak terjangkau: notifikasi tetap ada di database dan terbaca lewat polling.
            Log::warning('Siaran notifikasi gagal: '.$e->getMessage());
        }
    }

    public function unreadCountFor(int $userId): int
    {
        return StaffNotification::whereDoesntHave('reads', fn ($q) => $q->where('user_id', $userId))->count();
    }

    // ------------------------------------------------------------------ pemicu

    public function complaintCreated(Complaint $c): ?StaffNotification
    {
        $body = $c->category->label();

        if ($c->description) {
            $body .= ': '.Str::limit($c->description, 150);
        }

        return $this->publish(
            'complaint.created',
            "Komplain baru: {$c->station_name}",
            $body,
            [
                'complaint_id' => $c->id,
                'code' => $c->code,
                'station_id' => $c->station_id,
                'station_name' => $c->station_name,
                'category' => $c->category->value,
                'status' => $c->status->value,
            ],
            'warning',
            "complaint.created:{$c->id}",
        );
    }

    public function foodOrderPaid(FoodOrder $o): ?StaffNotification
    {
        return $this->publish(
            'food_order.paid',
            "Pesanan baru: {$o->station_name}",
            "{$o->item_count} item, ".$this->rupiah($o->total_amount),
            [
                'order_id' => $o->id,
                'code' => $o->code,
                'short_code' => $o->shortCode(),
                'station_id' => $o->station_id,
                'station_name' => $o->station_name,
                'total_amount' => $o->total_amount,
            ],
            'success',
            "food_order.paid:{$o->id}",
        );
    }

    public function rentalQrisPaid(Payment $p, RentalTransaction $t): ?StaffNotification
    {
        $kind = $t->type === RentalTransactionType::Extension ? 'Perpanjangan' : 'Rental';

        return $this->publish(
            'payment.qris_paid',
            "QRIS berhasil: {$t->station_name}",
            "{$kind} {$t->duration_minutes} menit, ".$this->rupiah($p->amount),
            [
                'payment_order_id' => $p->order_id,
                'rental_id' => $t->id,
                'rental_code' => $t->code,
                'station_id' => $t->station_id,
                'station_name' => $t->station_name,
                'amount' => $p->amount,
            ],
            'success',
            "payment.qris_paid:{$p->id}",
        );
    }

    public function rentalQrisFailed(Payment $p, RentalTransaction $t): ?StaffNotification
    {
        $reason = $p->status === PaymentStatus::Expired ? 'QRIS kedaluwarsa' : 'QRIS ditolak';

        return $this->publish(
            'payment.qris_failed',
            "QRIS gagal: {$t->station_name}",
            "{$reason} untuk transaksi {$t->code}, ".$this->rupiah($p->amount),
            [
                'payment_order_id' => $p->order_id,
                'rental_id' => $t->id,
                'rental_code' => $t->code,
                'station_id' => $t->station_id,
                'station_name' => $t->station_name,
                'status' => $p->status->value,
            ],
            'error',
            "payment.qris_failed:{$p->id}",
        );
    }

    public function paymentNeedsReview(Payment $p): ?StaffNotification
    {
        return $this->publish(
            'payment.needs_review',
            'Pembayaran perlu ditinjau',
            $p->review_note,
            [
                'payment_order_id' => $p->order_id,
                'amount' => $p->amount,
                'payable_id' => $p->payable_id,
            ],
            'error',
            "payment.needs_review:{$p->id}",
        );
    }

    /**
     * Peringatan sesi untuk dipanggil scheduler: sisa waktu 5 menit atau kurang, dan waktu habis.
     * Idempoten lewat dedupe_key (perpanjangan membuat kunci baru karena ends_at berubah).
     *
     * @return array{ending: int, ended: int}
     */
    public function sweepSessionAlerts(): array
    {
        $ending = 0;
        $ended = 0;

        RentalSession::where('status', 'active')
            ->where('ends_at', '>', now())
            ->where('ends_at', '<=', now()->addMinutes(5))
            ->get()
            ->each(function (RentalSession $s) use (&$ending) {
                $n = $this->publish(
                    'session.ending',
                    "Waktu hampir habis: {$s->station_name}",
                    'Berakhir pukul '.$s->ends_at->format('H:i'),
                    [
                        'session_id' => $s->id,
                        'station_id' => $s->station_id,
                        'station_name' => $s->station_name,
                        'ends_at' => $s->ends_at->toIso8601String(),
                    ],
                    'warning',
                    "session.ending:{$s->id}:{$s->ends_at->getTimestamp()}",
                );

                $ending += $n ? 1 : 0;
            });

        RentalSession::where('status', 'completed')
            ->where('end_reason', 'expired')
            ->where('ended_at', '>=', now()->subMinutes(15))
            ->get()
            ->each(function (RentalSession $s) use (&$ended) {
                $n = $this->publish(
                    'session.ended',
                    "Waktu habis: {$s->station_name}",
                    'Sesi selesai pukul '.$s->ended_at->format('H:i'),
                    [
                        'session_id' => $s->id,
                        'station_id' => $s->station_id,
                        'station_name' => $s->station_name,
                    ],
                    'info',
                    "session.ended:{$s->id}",
                );

                $ended += $n ? 1 : 0;
            });

        return ['ending' => $ending, 'ended' => $ended];
    }

    public function prune(int $days): int
    {
        return StaffNotification::where('created_at', '<', now()->subDays($days))->delete();
    }

    private function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}