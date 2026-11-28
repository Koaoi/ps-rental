<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'member_code' => $this->member_code,
            'name' => $this->name,
            'whatsapp' => $this->whatsapp,
            'email' => $this->email,
            'birth_date' => $this->birth_date?->toDateString(),
            'total_points' => $this->total_points,
            'is_active' => $this->is_active,
            'source' => $this->source,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}