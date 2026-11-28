<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\AdjustPointsRequest;
use App\Http\Requests\Api\V1\Admin\UpdateMemberRequest;
use App\Http\Resources\Api\V1\MemberResource;
use App\Http\Resources\Api\V1\PointTransactionResource;
use App\Models\Member;
use App\Services\MemberService;
use App\Services\PointService;

class MemberController extends Controller
{
    public function update(UpdateMemberRequest $request, Member $member, MemberService $members)
    {
        return new MemberResource($members->update($member, $request->validated(), $request->user()));
    }

    public function adjustPoints(AdjustPointsRequest $request, Member $member, PointService $points)
    {
        $entry = $points->adjust($member, $request->integer('points'), $request->input('note'), $request->user());

        return response()->json([
            'data' => new PointTransactionResource($entry),
            'member' => new MemberResource($member->refresh()),
        ], 201);
    }
}