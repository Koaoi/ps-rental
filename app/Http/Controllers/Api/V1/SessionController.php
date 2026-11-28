<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ExtendSessionRequest;
use App\Http\Resources\Api\V1\RentalResource;
use App\Http\Resources\Api\V1\SessionResource;
use App\Models\RentalSession;
use App\Services\RentalService;
use App\Services\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    public function __construct(private SessionService $sessions) {}

    public function index(Request $request)
    {
        $this->sessions->closeExpired();

        $status = in_array($request->query('status'), ['active', 'completed'], true)
            ? $request->query('status') : null;

        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));

        $rows = RentalSession::query()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('started_at')
            ->paginate($perPage);

        return SessionResource::collection($rows)
            ->additional(['server_time' => now()->toIso8601String()]);
    }

    public function show(RentalSession $session)
    {
        $this->sessions->closeExpired();

        return (new SessionResource($session->refresh()->load('extensions')))
            ->additional(['server_time' => now()->toIso8601String()]);
    }

    public function extend(ExtendSessionRequest $request, RentalSession $session, RentalService $rentals)
    {
        $rental = $rentals->createExtension($session, $request->integer('duration_minutes'), $request->user());

        return (new RentalResource($rental))->response()->setStatusCode(201);
    }

    public function end(Request $request, RentalSession $session)
    {
        $ended = $this->sessions->endManual($session, $request->user());

        return new SessionResource($ended->load('extensions'));
    }

    public function history(RentalSession $session): JsonResponse
    {
        return response()->json(['data' => (new SessionResource($session->load('extensions')))
            ->toArray(request())['extensions']]);
    }
}