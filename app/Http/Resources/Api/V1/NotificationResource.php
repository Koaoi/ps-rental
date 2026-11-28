<?php

namespace App\Http\Resources\Api\V1;

use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return NotificationService::payload($this->resource) + [
            'is_read' => (bool) ($this->is_read ?? false),
        ];
    }
}