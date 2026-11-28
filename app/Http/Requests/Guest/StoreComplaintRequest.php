<?php

namespace App\Http\Requests\Guest;

use App\Enums\ComplaintCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreComplaintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('description')) {
            $this->merge(['description' => trim((string) $this->input('description')) ?: null]);
        }
    }

    public function rules(): array
    {
        return [
            'category' => ['required', Rule::enum(ComplaintCategory::class)],
            'description' => [
                Rule::requiredIf(fn () => $this->input('category') === ComplaintCategory::Other->value),
                'nullable', 'string', 'min:5', 'max:500',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'description.required' => 'Jelaskan kendala Anda pada kolom deskripsi.',
            'description.min' => 'Deskripsi minimal 5 karakter.',
        ];
    }
}