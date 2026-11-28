<?php

namespace App\Services;

use App\Enums\PointTransactionType;
use App\Enums\StationStatus;
use App\Models\Member;
use App\Models\PointTransaction;
use App\Models\RentalTransaction;
use App\Models\RewardRedemption;
use App\Models\RewardSetting;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RedemptionService
{
    public function __construct(
        private SessionService $sessions,
        private ActivityLogger $log,
    ) {}

    public function redeem(Member $member, RewardSetting $reward, Station $station, User $actor): RewardRedemption
    {
        return DB::transaction(function () use ($member, $reward, $station, $actor) {
            // Urutan lock: station -> member (sama dengan penutupan sesi).
            $locked = Station::with('type')->lockForUpdate()->findOrFail($station->id);

            $this->sessions->closeExpiredForStation($locked);
            $locked->refresh();

            if ($locked->status !== StationStatus::Available) {
                abort(409, 'Station tidak tersedia (sedang dipakai atau dalam perawatan).');
            }

            $held = RentalTransaction::where('station_id', $locked->id)
                ->where('type', 'new')
                ->where('status', 'pending')
                ->where('hold_expires_at', '>', now())
                ->exists();

            if ($held) {
                abort(409, 'Station sedang ditahan untuk transaksi rental lain.');
            }

            $m = Member::lockForUpdate()->findOrFail($member->id);
            $r = RewardSetting::findOrFail($reward->id);

            if (! $m->is_active) {
                throw ValidationException::withMessages(['member' => 'Member nonaktif.']);
            }

            if (! $r->is_active) {
                throw ValidationException::withMessages(['reward_id' => 'Reward tidak aktif.']);
            }

            if ($r->playstation_type_id !== null && $r->playstation_type_id !== $locked->playstation_type_id) {
                throw ValidationException::withMessages([
                    'reward_id' => 'Reward ini tidak berlaku untuk jenis PlayStation station tersebut.',
                ]);
            }

            if ($m->total_points < $r->points_required) {
                throw ValidationException::withMessages([
                    'points' => "Saldo poin tidak cukup. Saldo {$m->total_points}, dibutuhkan {$r->points_required}.",
                ]);
            }

            $balance = $m->total_points - $r->points_required;

            $session = $this->sessions->startReward($locked, $m, $r->duration_minutes, $actor);

            $redemption = RewardRedemption::create([
                'code' => 'RDM-'.Str::upper((string) Str::ulid()),
                'member_id' => $m->id,
                'reward_setting_id' => $r->id,
                'reward_name' => $r->name,
                'points_spent' => $r->points_required,
                'duration_minutes' => $r->duration_minutes,
                'station_id' => $locked->id,
                'station_name' => $locked->name,
                'rental_session_id' => $session->id,
                'created_by' => $actor->id,
            ]);

            PointTransaction::create([
                'member_id' => $m->id,
                'type' => PointTransactionType::Redeem,
                'points' => -$r->points_required,
                'balance_after' => $balance,
                'ref_type' => 'reward_redemption',
                'ref_id' => $redemption->id,
                'note' => $r->name,
                'created_by' => $actor->id,
            ]);

            $m->forceFill(['total_points' => $balance])->save();

            $this->log->record('reward.redeemed', $redemption, [
                'member' => $m->member_code,
                'reward' => $r->name,
                'points' => $r->points_required,
                'station' => $locked->name,
            ], $actor);

            return $redemption;
        });
    }
}