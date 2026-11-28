<?php

namespace App\Http\Requests\Guest;

use Illuminate\Foundation\Http\FormRequest;

class StoreFoodOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('note')) {
            $this->merge(['note' => trim((string) $this->input('note')) ?: null]);
        }
    }

    /** Sengaja tidak ada field harga atau total: semuanya dihitung server. */
    public function rules(): array
    {
        $maxLines = (int) config('food.max_lines');
        $maxQty = (int) config('food.max_quantity');

        return [
            'items' => ['required', 'array', 'min:1', "max:{$maxLines}"],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', "max:{$maxQty}"],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Keranjang masih kosong.',
            'items.min' => 'Keranjang masih kosong.',
        ];
    }
}