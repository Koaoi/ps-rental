<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'station' => [
                'id' => $this->station_id,
                'name' => $this->station_name,
                'type' => $this->ps_type_name,
            ],
            'status' => $this->status->value,
            'is_reward' => $this->is_reward,
            'hourly_price' => $this->hourly_price,
            'member_id' => $this->member_id,
            'started_at' => $this->started_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'end_reason' => $this->end_reason?->value,
            'total_minutes' => $this->total_minutes,
            'remaining_seconds' => $this->remainingSeconds(),
            'extensions' => $this->whenLoaded('extensions', fn () => $this->extensions->map(fn ($e) => [
                'id' => $e->id,
                'minutes_added' => $e->minutes_added,
                'previous_ends_at' => $e->previous_ends_at->toIso8601String(),
                'new_ends_at' => $e->new_ends_at->toIso8601String(),
                'created_at' => $e->created_at->toIso8601String(),
            ])),
        ];
    }
}