<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\RoleName;
use App\Services\StationQrService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'type' => ['id' => $this->type->id, 'name' => $this->type->name],
            'hourly_price' => $this->hourlyPrice(),
            'has_price_override' => $this->hourly_price_override !== null,
            'session' => $this->whenLoaded('activeSession',
                fn () => $this->activeSession ? new SessionResource($this->activeSession) : null),
            'hold' => $this->whenLoaded('liveHold', fn () => $this->liveHold ? [
                'rental_id' => $this->liveHold->id,
                'expires_at' => $this->liveHold->hold_expires_at->toIso8601String(),
            ] : null),
            // URL berisi token rahasia: hanya untuk admin.
            'qr_url' => $this->when(
                $request->user()?->hasRole(RoleName::Admin),
                fn () => app(StationQrService::class)->urlFor($this->resource)
            ),
        ];
    }
}