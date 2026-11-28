<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\UpdatePointSettingRequest;
use App\Models\MemberPointSetting;
use App\Models\PlaystationType;
use App\Services\PointSettingService;
use Illuminate\Http\JsonResponse;

class PointSettingController extends Controller
{
    public function __construct(private PointSettingService $settings) {}

    public function index(): JsonResponse
    {
        $existing = MemberPointSetting::all()->keyBy('playstation_type_id');

        $rows = PlaystationType::orderBy('name')->get()->map(fn ($type) => [
            'playstation_type_id' => $type->id,
            'playstation_type' => $type->name,
            'points_per_hour' => (int) ($existing->get($type->id)?->points_per_hour ?? 0),
        ]);

        return response()->json(['data' => $rows]);
    }

    public function update(UpdatePointSettingRequest $request, PlaystationType $playstationType): JsonResponse
    {
        $setting = $this->settings->set($playstationType, $request->integer('points_per_hour'), $request->user());

        return response()->json(['data' => [
            'playstation_type_id' => $playstationType->id,
            'playstation_type' => $playstationType->name,
            'points_per_hour' => $setting->points_per_hour,
        ]]);
    }
}