<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Services\SessionService;
use App\Services\StationQrService;
use Illuminate\Http\JsonResponse;

class StationController extends Controller
{
    public function show(string $token, StationQrService $qr, SessionService $sessions): JsonResponse
    {
        $sessions->closeExpired();

        $station = $qr->findStation($token);

        if (! $station) {
            return response()->json(['message' => 'QR tidak berlaku.'], 404);
        }

        $session = $station->activeSession;

        return response()->json(['data' => [
            'name' => $station->name,
            'type' => $station->type->name,
            'status' => $station->status->value,
            'status_label' => $station->status->label(),
            'session' => $session ? [
                'started_at' => $session->started_at->toIso8601String(),
                'ends_at' => $session->ends_at->toIso8601String(),
                'total_minutes' => $session->total_minutes,
                'remaining_seconds' => $session->remainingSeconds(),
            ] : null,
            'server_time' => now()->toIso8601String(),
        ]]);
    }
}