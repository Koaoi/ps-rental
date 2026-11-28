<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlaystationTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:50',
                Rule::unique('playstation_types', 'name')->ignore($this->route('playstationType')?->id)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}