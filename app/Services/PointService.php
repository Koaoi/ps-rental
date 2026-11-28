<?php

namespace App\Services;

use App\Enums\PointTransactionType;
use App\Enums\RentalSessionStatus;
use App\Models\Member;
use App\Models\MemberPointSetting;
use App\Models\PointTransaction;
use App\Models\RentalSession;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PointService
{
    public function __construct(private ActivityLogger $log) {}

    /**
     * Beri poin untuk jam penuh yang sudah dimainkan. Idempoten.
     * Dipanggil dari SessionService::finish() di dalam DB transaction
     * (urutan lock: station -> sesi -> member).
     */
    public function awardForSession(RentalSession $session): ?PointTransaction
    {
        if ($session->is_reward
            || $session->member_id === null
            || $session->status !== RentalSessionStatus::Completed
            || $session->ended_at === null) {
            return null;
        }

        $elapsed = intdiv(max(0, $session->ended_at->getTimestamp() - $session->started_at->getTimestamp()), 60);
        $hours = intdiv(min($session->total_minutes, $elapsed), 60);

        if ($hours < 1) {
            return null;
        }

        $typeId = Station::withTrashed()->whereKey($session->station_id)->value('playstation_type_id');
        $rate = (int) MemberPointSetting::where('playstation_type_id', $typeId)->value('points_per_hour');
        $points = $hours * $rate;

        if ($points <= 0) {
            return null;
        }

        $member = Member::lockForUpdate()->find($session->member_id);

        if (! $member) {
            return null;
        }

        $already = PointTransaction::where('type', PointTransactionType::Earn->value)
            ->where('ref_type', 'rental_session')
            ->where('ref_id', $session->id)
            ->exists();

        if ($already) {
            return null;
        }

        $balance = $member->total_points + $points;

        $entry = PointTransaction::create([
            'member_id' => $member->id,
            'type' => PointTransactionType::Earn,
            'points' => $points,
            'balance_after' => $balance,
            'ref_type' => 'rental_session',
            'ref_id' => $session->id,
            'note' => "{$hours} jam {$session->station_name}",
        ]);

        $member->forceFill(['total_points' => $balance])->save();

        $this->log->record('points.earned', $member, [
            'points' => $points,
            'hours' => $hours,
            'session_id' => $session->id,
        ]);

        return $entry;
    }

    /** Koreksi manual oleh admin. Saldo tidak boleh menjadi negatif. */
    public function adjust(Member $member, int $points, string $note, User $actor): PointTransaction
    {
        return DB::transaction(function () use ($member, $points, $note, $actor) {
            $locked = Member::lockForUpdate()->findOrFail($member->id);
            $balance = $locked->total_points + $points;

            if ($balance < 0) {
                throw ValidationException::withMessages(['points' => 'Saldo poin tidak boleh menjadi negatif.']);
            }

            $entry = PointTransaction::create([
                'member_id' => $locked->id,
                'type' => PointTransactionType::Adjust,
                'points' => $points,
                'balance_after' => $balance,
                'note' => $note,
                'created_by' => $actor->id,
            ]);

            $locked->forceFill(['total_points' => $balance])->save();

            $this->log->record('points.adjusted', $locked, ['points' => $points, 'note' => $note], $actor);

            return $entry;
        });
    }
}