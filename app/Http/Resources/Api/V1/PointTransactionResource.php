<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PointTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'points' => $this->points,
            'balance_after' => $this->balance_after,
            'note' => $this->note,
            'ref_type' => $this->ref_type,
            'ref_id' => $this->ref_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}