<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreRewardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'points_required' => ['required', 'integer', 'min:1', 'max:10000000'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:720'],
            'playstation_type_id' => ['nullable', 'integer', 'exists:playstation_types,id'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}