<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\RentalDuration;
use Illuminate\Foundation\Http\FormRequest;

class ExtendSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'duration_minutes' => ['required', 'integer', new RentalDuration],
        ];
    }
}