<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFoodOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['processing', 'ready', 'completed', 'cancelled'])],
            'note' => ['nullable', 'required_if:status,cancelled', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['note.required_if' => 'Alasan pembatalan wajib diisi.'];
    }
}