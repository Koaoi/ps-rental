<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StorePriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'price_per_hour' => ['required', 'integer', 'min:1'],
            // Kosongkan agar berlaku langsung. Isi untuk menjadwalkan harga di masa depan.
            'effective_from' => ['nullable', 'date', 'after_or_equal:now'],
        ];
    }
}