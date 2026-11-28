<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ComplaintResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'station' => ['id' => $this->station_id, 'name' => $this->station_name],
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'description' => $this->description,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'session_id' => $this->rental_session_id,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'handled_by' => $this->whenLoaded('handler', fn () => $this->handler?->name),
            'histories' => $this->whenLoaded('histories', fn () => $this->histories->map(fn ($h) => [
                'from' => $h->from_status?->value,
                'to' => $h->to_status->value,
                'to_label' => $h->to_status->label(),
                'note' => $h->note,
                'by' => $h->user?->name,
                'at' => $h->created_at?->toIso8601String(),
            ])),
        ];
    }
}