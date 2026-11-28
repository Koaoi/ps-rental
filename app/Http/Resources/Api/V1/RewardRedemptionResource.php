<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RewardRedemptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'reward' => ['id' => $this->reward_setting_id, 'name' => $this->reward_name],
            'points_spent' => $this->points_spent,
            'duration_minutes' => $this->duration_minutes,
            'station' => ['id' => $this->station_id, 'name' => $this->station_name],
            'session_id' => $this->rental_session_id,
            'created_at' => $this->created_at->toIso8601String(),
            'session' => $this->whenLoaded('session', fn () => new SessionResource($this->session)),
            'member' => $this->whenLoaded('member', fn () => new MemberResource($this->member)),
        ];
    }
}