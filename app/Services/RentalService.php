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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RentalService
{
    public function __construct(
        private SessionService $sessions,
        private ActivityLogger $log,
    ) {}

    /** Harga dihitung backend, dibulatkan ke atas ke rupiah penuh. */
    public function calculateTotal(int $hourlyPrice, int $minutes): int
    {
        return (int) ceil($hourlyPrice * $minutes / 60);
    }

    /** Buat transaksi rental baru (pending) dan tahan station. */
    public function create(Station $station, int $minutes, User $actor, ?int $memberId = null): RentalTransaction
    {
        return DB::transaction(function () use ($station, $minutes, $actor, $memberId) {
            $locked = Station::with('type')->lockForUpdate()->findOrFail($station->id);

            $this->sessions->closeExpiredForStation($locked);
            $this->expireStaleHolds($locked->id);
            $locked->refresh();

            if ($locked->status === StationStatus::Occupied) {
                abort(409, 'Station sedang dipakai.');
            }

            if ($locked->status === StationStatus::Maintenance) {
                abort(409, 'Station sedang dalam perawatan.');
            }

            $hold = RentalTransaction::where('station_id', $locked->id)
                ->where('type', RentalTransactionType::New->value)
                ->where('status', RentalTransactionStatus::Pending->value)
                ->first();

            if ($hold) {
                abort(409, 'Station sedang ditahan untuk transaksi lain sampai '
                    .$hold->hold_expires_at->format('H:i').'.');
            }

            if (! $locked->type->is_active) {
                throw ValidationException::withMessages(['station_id' => 'Jenis PlayStation station ini nonaktif.']);
            }

            $hourly = $locked->hourlyPrice();

            if ($hourly === null) {
                throw ValidationException::withMessages(['station_id' => 'Harga rental belum diatur untuk station ini.']);
            }

            $trx = RentalTransaction::create([
                'code' => 'RNT-'.Str::upper((string) Str::ulid()),
                'type' => RentalTransactionType::New,
                'station_id' => $locked->id,
                'member_id' => $memberId,
                'station_name' => $locked->name,
                'ps_type_name' => $locked->type->name,
                'hourly_price' => $hourly,
                'duration_minutes' => $minutes,
                'total_amount' => $this->calculateTotal($hourly, $minutes),
                'status' => RentalTransactionStatus::Pending,
                'hold_expires_at' => now()->addMinutes((int) config('rental.hold_minutes')),
                'created_by' => $actor->id,
            ]);

            $this->log->record('rental.created', $trx, [
                'station' => $trx->station_name,
                'minutes' => $minutes,
                'total' => $trx->total_amount,
                'member_id' => $memberId,
            ], $actor);

            return $trx;
        });
    }

    /** Buat transaksi perpanjangan (pending) untuk sesi aktif. Tarif mengikuti snapshot sesi. */
    public function createExtension(RentalSession $session, int $minutes, User $actor): RentalTransaction
    {
        return DB::transaction(function () use ($session, $minutes, $actor) {
            Station::withTrashed()->lockForUpdate()->find($session->station_id);
            $locked = RentalSession::lockForUpdate()->findOrFail($session->id);

            if ($locked->status !== RentalSessionStatus::Active || $locked->ends_at->lte(now())) {
                abort(409, 'Sesi sudah berakhir. Buat rental baru.');
            }

            if ($locked->is_reward) {
                abort(409, 'Sesi reward tidak dapat diperpanjang.');
            }

            $trx = RentalTransaction::create([
                'code' => 'RNT-'.Str::upper((string) Str::ulid()),
                'type' => RentalTransactionType::Extension,
                'station_id' => $locked->station_id,
                'rental_session_id' => $locked->id,
                'member_id' => $locked->member_id,
                'station_name' => $locked->station_name,
                'ps_type_name' => $locked->ps_type_name,
                'hourly_price' => $locked->hourly_price,
                'duration_minutes' => $minutes,
                'total_amount' => $this->calculateTotal($locked->hourly_price, $minutes),
                'status' => RentalTransactionStatus::Pending,
                'hold_expires_at' => now()->addMinutes((int) config('rental.hold_minutes')),
                'created_by' => $actor->id,
            ]);

            $this->log->record('rental.extension_created', $trx, [
                'session_id' => $locked->id,
                'minutes' => $minutes,
                'total' => $trx->total_amount,
            ], $actor);

            return $trx;
        });
    }

    public function cancel(RentalTransaction $rental, User $actor): RentalTransaction
    {
        return DB::transaction(function () use ($rental, $actor) {
            Station::withTrashed()->lockForUpdate()->find($rental->station_id);
            $trx = RentalTransaction::lockForUpdate()->findOrFail($rental->id);

            if ($trx->status !== RentalTransactionStatus::Pending) {
                abort(409, 'Hanya transaksi yang menunggu pembayaran yang dapat dibatalkan.');
            }

            $trx->forceFill(['status' => RentalTransactionStatus::Cancelled, 'hold_expires_at' => null])->save();
            $this->log->record('rental.cancelled', $trx, [], $actor);

            return $trx;
        });
    }

    /** Tandai transaksi pending yang holdnya habis sebagai expired. Dipakai scheduler. */
    public function expirePending(): int
    {
        return $this->expireStaleHolds(null);
    }

    private function expireStaleHolds(?int $stationId): int
    {
        return RentalTransaction::where('status', RentalTransactionStatus::Pending->value)
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->when($stationId, fn ($q) => $q->where('station_id', $stationId))
            ->update(['status' => RentalTransactionStatus::Expired->value]);
    }
}