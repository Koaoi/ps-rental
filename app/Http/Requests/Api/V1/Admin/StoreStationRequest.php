<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80',
                Rule::unique('stations', 'name')->whereNull('deleted_at')],
            'playstation_type_id' => ['required',
                Rule::exists('playstation_types', 'id')->where('is_active', true)],
            'hourly_price_override' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['available', 'maintenance'])],
        ];
    }
}