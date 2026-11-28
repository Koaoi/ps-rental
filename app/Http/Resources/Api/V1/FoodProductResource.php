<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FoodProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'photo_url' => $this->photoUrl(),
            'is_available' => $this->is_available,
            'sort_order' => $this->sort_order,
            'category' => $this->whenLoaded('category',
                fn () => ['id' => $this->category->id, 'name' => $this->category->name]),
            'food_category_id' => $this->food_category_id,
        ];
    }
}