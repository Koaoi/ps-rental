<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreRewardRequest;
use App\Http\Requests\Api\V1\Admin\UpdateRewardRequest;
use App\Http\Resources\Api\V1\RewardSettingResource;
use App\Models\RewardSetting;
use App\Services\RewardService;

class RewardController extends Controller
{
    public function __construct(private RewardService $rewards) {}

    public function index()
    {
        return RewardSettingResource::collection(
            RewardSetting::with('type')->orderBy('points_required')->get()
        );
    }

    public function store(StoreRewardRequest $request)
    {
        $reward = $this->rewards->create($request->validated(), $request->user());

        return new RewardSettingResource($reward->refresh()->load('type'));
    }

    public function update(UpdateRewardRequest $request, RewardSetting $reward)
    {
        $reward = $this->rewards->update($reward, $request->validated(), $request->user());

        return new RewardSettingResource($reward->load('type'));
    }
}