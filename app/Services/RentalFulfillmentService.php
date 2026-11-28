<?php

namespace App\Services;

use App\Enums\RentalSessionStatus;
use App\Enums\RentalTransactionStatus;
use App\Enums\RentalTransactionType;
use App\Enums\StationStatus;
use App\Models\RentalSession;
use App\Models\RentalTransaction;
use App\Models\Station;
use App\Models\User;

/**
 * Efek setelah pembayaran terkonfirmasi. Dipakai bersama oleh cash dan QRIS.
 * Semua method dipanggil di dalam DB transaction dengan station dan transaksi sudah di-lock.
 */
class RentalFulfillmentService
{
    public function __construct(private SessionService $sessions) {}

    /** Alasan transaksi tidak bisa diproses menjadi sesi/perpanjangan. Null jika bisa. */
    public function unfulfillableReason(RentalTransaction $trx): ?string
    {
        if ($trx->type === RentalTransactionType::New) {
            $station = Station::withTrashed()->lockForUpdate()->find($trx->station_id);

            if (! $station || $station->trashed()) {
                return 'Station sudah dihapus.';
            }

            $this->sessions->closeExpiredForStation($station);
            $station->refresh();

            if ($station->status !== StationStatus::Available) {
                return 'Station tidak tersedia (sedang dipakai atau dalam perawatan).';
            }

            $otherHold = RentalTransaction::where('station_id', $station->id)
                ->where('type', RentalTransactionType::New->value)
                ->where('status', RentalTransactionStatus::Pending->value)
                ->where('id', '!=', $trx->id)
                ->where('hold_expires_at', '>', now())
                ->exists();

            return $otherHold ? 'Station sedang ditahan oleh transaksi lain.' : null;
        }

        $session = RentalSession::find($trx->rental_session_id);

        if (! $session || $session->status !== RentalSessionStatus::Active || $session->ends_at->lte(now())) {
            return 'Sesi yang akan diperpanjang sudah berakhir.';
        }

        return $session->is_reward ? 'Sesi reward tidak dapat diperpanjang.' : null;
    }

    public function fulfill(RentalTransaction $trx, ?User $actor = null): RentalTransaction
    {
        $trx->forceFill([
            'status' => RentalTransactionStatus::Paid,
            'paid_at' => now(),
            'hold_expires_at' => null,
        ])->save();

        if ($trx->type === RentalTransactionType::New) {
            $this->sessions->start($trx, $actor);
        } else {
            $this->sessions->applyExtension($trx, $actor);
        }

        return $trx;
    }
}