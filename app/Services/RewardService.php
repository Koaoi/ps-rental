<?php

namespace App\Services;

use App\Models\RewardSetting;
use App\Models\User;
use Illuminate\Support\Arr;

class RewardService
{
    public function __construct(private ActivityLogger $log) {}

    public function create(array $data, User $actor): RewardSetting
    {
        $reward = RewardSetting::create([
            'name' => $data['name'],
            'points_required' => $data['points_required'],
            'duration_minutes' => $data['duration_minutes'],
            'playstation_type_id' => $data['playstation_type_id'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $this->log->record('reward.created', $reward, [
            'name' => $reward->name,
            'points' => $reward->points_required,
            'minutes' => $reward->duration_minutes,
        ], $actor);

        return $reward;
    }

    public function update(RewardSetting $reward, array $data, User $actor): RewardSetting
    {
        $reward->fill(Arr::only($data, [
            'name', 'points_required', 'duration_minutes', 'playstation_type_id', 'is_active',
        ]))->save();

        if ($reward->getChanges() !== []) {
            $this->log->record('reward.updated', $reward, ['name' => $reward->name] + $reward->getChanges(), $actor);
        }

        return $reward;
    }
}