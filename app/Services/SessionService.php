<?php

namespace App\Services;

use App\Enums\RentalSessionStatus;
use App\Enums\SessionEndReason;
use App\Enums\StationStatus;
use App\Models\Member;
use App\Models\RentalSession;
use App\Models\RentalSessionExtension;
use App\Models\RentalTransaction;
use App\Models\Station;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Urutan lock yang dipakai di seluruh modul rental: station -> transaksi -> sesi -> member.
 */
class SessionService
{
    public function __construct(
        private ActivityLogger $log,
        private PointService $points,
    ) {}

    /** Dipanggil di dalam DB transaction dengan station yang sudah di-lock. */
    public function start(RentalTransaction $trx, ?User $actor = null): RentalSession
    {
        $station = Station::withTrashed()->lockForUpdate()->findOrFail($trx->station_id);

        if ($station->trashed()) {
            abort(409, 'Station sudah dihapus.');
        }

        $this->closeExpiredForStation($station);
        $station->refresh();

        if ($station->status !== StationStatus::Available) {
            abort(409, 'Station tidak tersedia untuk memulai sesi.');
        }

        $now = now();

        $session = RentalSession::create([
            'station_id' => $station->id,
            'rental_transaction_id' => $trx->id,
            'member_id' => $trx->member_id,
            'station_name' => $trx->station_name,
            'ps_type_name' => $trx->ps_type_name,
            'hourly_price' => $trx->hourly_price,
            'is_reward' => false,
            'status' => RentalSessionStatus::Active,
            'started_at' => $now,
            'ends_at' => $now->copy()->addMinutes($trx->duration_minutes),
            'total_minutes' => $trx->duration_minutes,
            'started_by' => $actor?->id,
        ]);

        $station->update(['status' => StationStatus::Occupied]);
        $trx->forceFill(['rental_session_id' => $session->id])->save();

        $this->log->record('session.started', $session, [
            'station' => $session->station_name,
            'minutes' => $session->total_minutes,
            'ends_at' => $session->ends_at->toIso8601String(),
        ], $actor);

        return $session;
    }

    /**
     * Mulai sesi gratis dari penukaran poin.
     * Dipanggil di dalam DB transaction dengan station (relasi type dimuat) dan member sudah di-lock.
     */
    public function startReward(Station $station, Member $member, int $minutes, User $actor): RentalSession
    {
        $now = now();

        $session = RentalSession::create([
            'station_id' => $station->id,
            'rental_transaction_id' => null,
            'member_id' => $member->id,
            'station_name' => $station->name,
            'ps_type_name' => $station->type->name,
            'hourly_price' => $station->hourlyPrice() ?? 0,
            'is_reward' => true,
            'status' => RentalSessionStatus::Active,
            'started_at' => $now,
            'ends_at' => $now->copy()->addMinutes($minutes),
            'total_minutes' => $minutes,
            'started_by' => $actor->id,
        ]);

        $station->update(['status' => StationStatus::Occupied]);

        $this->log->record('session.started_reward', $session, [
            'station' => $session->station_name,
            'minutes' => $minutes,
            'member' => $member->member_code,
        ], $actor);

        return $session;
    }

    /** Dipanggil di dalam DB transaction dengan station dan transaksi sudah di-lock. */
    public function applyExtension(RentalTransaction $trx, ?User $actor = null): RentalSessionExtension
    {
        $session = RentalSession::lockForUpdate()->findOrFail($trx->rental_session_id);

        if ($session->status !== RentalSessionStatus::Active || $session->ends_at->lte(now())) {
            abort(409, 'Sesi sudah berakhir, perpanjangan tidak dapat diproses.');
        }

        if ($session->is_reward) {
            abort(409, 'Sesi reward tidak dapat diperpanjang.');
        }

        $previous = $session->ends_at->copy();
        $new = $previous->copy()->addMinutes($trx->duration_minutes);

        $session->forceFill([
            'ends_at' => $new,
            'total_minutes' => $session->total_minutes + $trx->duration_minutes,
        ])->save();

        $extension = RentalSessionExtension::create([
            'rental_session_id' => $session->id,
            'rental_transaction_id' => $trx->id,
            'minutes_added' => $trx->duration_minutes,
            'previous_ends_at' => $previous,
            'new_ends_at' => $new,
            'created_by' => $actor?->id,
        ]);

        $this->log->record('session.extended', $session, [
            'minutes_added' => $trx->duration_minutes,
            'previous_ends_at' => $previous->toIso8601String(),
            'new_ends_at' => $new->toIso8601String(),
        ], $actor);

        return $extension;
    }

    /** Tautkan member ke sesi yang sedang berjalan. Hanya sekali dan hanya selama sesi belum selesai. */
    public function attachMember(RentalSession $session, Member $member, User $actor): RentalSession
    {
        return DB::transaction(function () use ($session, $member, $actor) {
            Station::withTrashed()->lockForUpdate()->find($session->station_id);
            $locked = RentalSession::lockForUpdate()->findOrFail($session->id);

            if ($locked->status !== RentalSessionStatus::Active || $locked->ends_at->lte(now())) {
                abort(409, 'Sesi sudah selesai. Member tidak dapat ditautkan.');
            }

            if ($locked->member_id !== null) {
                abort(409, 'Sesi sudah terhubung ke member.');
            }

            $fresh = Member::findOrFail($member->id);

            if (! $fresh->is_active) {
                throw ValidationException::withMessages(['member_id' => 'Member nonaktif.']);
            }

            $locked->forceFill(['member_id' => $fresh->id])->save();

            if ($locked->rental_transaction_id) {
                RentalTransaction::whereKey($locked->rental_transaction_id)->update(['member_id' => $fresh->id]);
            }

            $this->log->record('session.member_attached', $locked, ['member' => $fresh->member_code], $actor);

            return $locked;
        });
    }

    /** Akhiri sesi secara manual oleh kasir/admin. Tanpa refund. */
    public function endManual(RentalSession $session, User $actor): RentalSession
    {
        return DB::transaction(function () use ($session, $actor) {
            Station::withTrashed()->lockForUpdate()->find($session->station_id);
            $locked = RentalSession::lockForUpdate()->findOrFail($session->id);

            if ($locked->status !== RentalSessionStatus::Active) {
                abort(409, 'Sesi sudah selesai.');
            }

            if ($locked->ends_at->lte(now())) {
                $this->finish($locked, SessionEndReason::Expired, $locked->ends_at->copy(), null);
            } else {
                $this->finish($locked, SessionEndReason::Manual, now(), $actor);
            }

            return $locked->refresh();
        });
    }

    /** Tutup semua sesi yang waktunya sudah habis. Aman dipanggil berulang. */
    public function closeExpired(): int
    {
        $rows = RentalSession::where('status', RentalSessionStatus::Active->value)
            ->where('ends_at', '<=', now())
            ->get(['id', 'station_id']);

        $closed = 0;

        foreach ($rows as $row) {
            DB::transaction(function () use ($row, &$closed) {
                Station::withTrashed()->lockForUpdate()->find($row->station_id);
                $session = RentalSession::lockForUpdate()->find($row->id);

                if ($session
                    && $session->status === RentalSessionStatus::Active
                    && $session->ends_at->lte(now())) {
                    $this->finish($session, SessionEndReason::Expired, $session->ends_at->copy(), null);
                    $closed++;
                }
            });
        }

        return $closed;
    }

    /** Dipanggil di dalam DB transaction dengan station yang sudah di-lock. */
    public function closeExpiredForStation(Station $station): void
    {
        $session = RentalSession::where('station_id', $station->id)
            ->where('status', RentalSessionStatus::Active->value)
            ->where('ends_at', '<=', now())
            ->lockForUpdate()
            ->first();

        if ($session) {
            $this->finish($session, SessionEndReason::Expired, $session->ends_at->copy(), null);
        }
    }

    /** Titik tunggal penutupan sesi: status, station, audit, dan poin loyalty. */
    private function finish(RentalSession $session, SessionEndReason $reason, Carbon $endedAt, ?User $actor): void
    {
        $remaining = max(0, $session->ends_at->getTimestamp() - now()->getTimestamp());

        $session->forceFill([
            'status' => RentalSessionStatus::Completed,
            'ended_at' => $endedAt,
            'end_reason' => $reason,
            'ended_by' => $actor?->id,
        ])->save();

        Station::withTrashed()
            ->whereKey($session->station_id)
            ->where('status', StationStatus::Occupied->value)
            ->update(['status' => StationStatus::Available->value]);

        $this->log->record('session.ended', $session, [
            'reason' => $reason->value,
            'ended_at' => $endedAt->toIso8601String(),
            'unused_seconds' => $reason === SessionEndReason::Manual ? $remaining : 0,
        ], $actor);

        // Idempoten, dan melewati sesi reward atau sesi tanpa member.
        $this->points->awardForSession($session);
    }
}