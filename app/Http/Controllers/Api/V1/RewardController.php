<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\RewardSettingResource;
use App\Models\RewardSetting;

class RewardController extends Controller
{
    public function index()
    {
        return RewardSettingResource::collection(
            RewardSetting::with('type')->where('is_active', true)->orderBy('points_required')->get()
        );
    }
}