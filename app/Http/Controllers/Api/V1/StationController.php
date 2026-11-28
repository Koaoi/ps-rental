<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\StationResource;
use App\Models\Station;
use App\Services\SessionService;
use Illuminate\Http\Request;

class StationController extends Controller
{
    public function __construct(private SessionService $sessions) {}

    public function index(Request $request)
    {
        $this->sessions->closeExpired();

        $stations = Station::with(['type', 'activeSession', 'liveHold'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('q'), fn ($q, $term) => $q->where('name', 'like', "%{$term}%"))
            ->orderBy('name')
            ->get();

        return StationResource::collection($stations)
            ->additional(['server_time' => now()->toIso8601String()]);
    }

    public function show(Station $station)
    {
        $this->sessions->closeExpired();

        return (new StationResource($station->load(['type', 'activeSession', 'liveHold'])))
            ->additional(['server_time' => now()->toIso8601String()]);
    }
}