<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RewardSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'points_required' => $this->points_required,
            'duration_minutes' => $this->duration_minutes,
            'playstation_type' => $this->whenLoaded('type',
                fn () => $this->type ? ['id' => $this->type->id, 'name' => $this->type->name] : null),
            'playstation_type_id' => $this->playstation_type_id,
            'is_active' => $this->is_active,
        ];
    }
}