<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RegisterMemberRequest;
use App\Services\MemberService;
use App\Services\StationQrService;
use Illuminate\Http\JsonResponse;

class MemberController extends Controller
{
    public function store(string $token, RegisterMemberRequest $request, StationQrService $qr, MemberService $members): JsonResponse
    {
        // Registrasi hanya lewat QR station yang masih berlaku.
        if (! $qr->findStation($token)) {
            return response()->json(['message' => 'QR tidak berlaku.'], 404);
        }

        $member = $members->register($request->validated(), 'guest');

        // Sengaja hanya data minimal: tidak ada saldo atau data pribadi lain.
        return response()->json(['data' => [
            'member_code' => $member->member_code,
            'name' => $member->name,
        ]], 201);
    }
}