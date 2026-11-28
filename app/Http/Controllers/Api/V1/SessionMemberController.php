<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AttachMemberRequest;
use App\Http\Resources\Api\V1\SessionResource;
use App\Models\Member;
use App\Models\RentalSession;
use App\Services\SessionService;

class SessionMemberController extends Controller
{
    public function __invoke(AttachMemberRequest $request, RentalSession $session, SessionService $sessions)
    {
        $member = Member::findOrFail($request->integer('member_id'));

        $session = $sessions->attachMember($session, $member, $request->user());

        return new SessionResource($session->load('extensions'));
    }
}