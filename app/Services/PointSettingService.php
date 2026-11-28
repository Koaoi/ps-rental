<?php

namespace App\Services;

use App\Models\MemberPointSetting;
use App\Models\PlaystationType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PointSettingService
{
    public function __construct(private ActivityLogger $log) {}

    /** Atur tarif poin per jam untuk satu tipe. Aksi hanya dicatat jika nilainya berubah. */
    public function set(PlaystationType $type, int $pointsPerHour, User $actor): MemberPointSetting
    {
        return DB::transaction(function () use ($type, $pointsPerHour, $actor) {
            $old = (int) MemberPointSetting::where('playstation_type_id', $type->id)
                ->lockForUpdate()->value('points_per_hour');

            $setting = MemberPointSetting::updateOrCreate(
                ['playstation_type_id' => $type->id],
                ['points_per_hour' => $pointsPerHour, 'updated_by' => $actor->id],
            );

            if ($old !== $pointsPerHour) {
                $this->log->record('point_setting.updated', $type, [
                    'name' => $type->name,
                    'from' => $old,
                    'to' => $pointsPerHour,
                    'points' => $pointsPerHour,
                ], $actor);
            }

            return $setting;
        });
    }
}