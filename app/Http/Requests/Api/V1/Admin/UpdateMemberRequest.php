<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('whatsapp')) {
            $raw = (string) $this->input('whatsapp');
            $this->merge(['whatsapp' => Phone::normalize($raw) ?? $raw]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'whatsapp' => ['sometimes', 'required', 'string', 'regex:/^62\d{8,13}$/',
                Rule::unique('members', 'whatsapp')->ignore($this->route('member')?->id)],
            'email' => ['sometimes', 'nullable', 'email', 'max:120'],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before:today'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890.',
            'whatsapp.unique' => 'Nomor WhatsApp sudah terdaftar.',
        ];
    }
}