<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RedeemRewardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reward_id' => ['required', 'integer', Rule::exists('reward_settings', 'id')->where('is_active', true)],
            'station_id' => ['required', 'integer', Rule::exists('stations', 'id')->whereNull('deleted_at')],
        ];
    }
}