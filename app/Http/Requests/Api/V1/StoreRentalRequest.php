<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\RentalDuration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRentalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'station_id' => ['required', 'integer', Rule::exists('stations', 'id')->whereNull('deleted_at')],
            'duration_minutes' => ['required', 'integer', new RentalDuration],
            'member_id' => ['nullable', 'integer', Rule::exists('members', 'id')->where('is_active', true)],
        ];
    }
}