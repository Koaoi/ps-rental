<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:80',
                Rule::unique('stations', 'name')->whereNull('deleted_at')
                    ->ignore($this->route('station')?->id)],
            'playstation_type_id' => ['sometimes', 'required',
                Rule::exists('playstation_types', 'id')->where('is_active', true)],
            'hourly_price_override' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::in(['available', 'maintenance'])],
        ];
    }
}