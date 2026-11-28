<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RedeemRewardRequest;
use App\Http\Requests\Api\V1\RegisterMemberRequest;
use App\Http\Resources\Api\V1\MemberResource;
use App\Http\Resources\Api\V1\PointTransactionResource;
use App\Http\Resources\Api\V1\RewardRedemptionResource;
use App\Models\Member;
use App\Models\RewardSetting;
use App\Models\Station;
use App\Services\MemberService;
use App\Services\RedemptionService;
use App\Support\Phone;
use Illuminate\Http\Request;

class MemberController extends Controller
{
    public function index(Request $request)
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $term = trim((string) $request->query('q', ''));

        $members = Member::query()
            ->when($term !== '', function ($query) use ($term) {
                $fragment = Phone::fragment($term);

                $query->where(function ($w) use ($term, $fragment) {
                    $w->where('name', 'like', "%{$term}%")
                        ->orWhere('member_code', 'like', "%{$term}%");

                    if (strlen($fragment) >= 3) {
                        $w->orWhere('whatsapp', 'like', "%{$fragment}%");
                    }
                });
            })
            ->orderBy('name')
            ->paginate($perPage);

        return MemberResource::collection($members);
    }

    public function store(RegisterMemberRequest $request, MemberService $members)
    {
        $member = $members->register($request->validated(), 'cashier', $request->user());

        return new MemberResource($member->refresh());
    }

    public function show(Member $member)
    {
        return new MemberResource($member);
    }

    public function points(Request $request, Member $member)
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));

        return PointTransactionResource::collection(
            $member->pointTransactions()->orderByDesc('id')->paginate($perPage)
        );
    }

    public function redemptions(Request $request, Member $member)
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));

        return RewardRedemptionResource::collection(
            $member->redemptions()->orderByDesc('id')->paginate($perPage)
        );
    }

    public function redeem(RedeemRewardRequest $request, Member $member, RedemptionService $redemptions)
    {
        $reward = RewardSetting::findOrFail($request->integer('reward_id'));
        $station = Station::findOrFail($request->integer('station_id'));

        $redemption = $redemptions->redeem($member, $reward, $station, $request->user());

        return (new RewardRedemptionResource($redemption->load(['session', 'member'])))
            ->response()->setStatusCode(201);
    }
}