<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreStationRequest;
use App\Http\Requests\Api\V1\Admin\UpdateStationRequest;
use App\Http\Resources\Api\V1\StationResource;
use App\Models\Station;
use App\Services\StationQrService;
use App\Services\StationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StationController extends Controller
{
    public function __construct(
        private StationService $stations,
        private StationQrService $qr,
    ) {}

    public function index(Request $request)
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));

        $stations = Station::with(['type', 'activeQrToken'])
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('playstation_type_id'), fn ($q, $v) => $q->where('playstation_type_id', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where('name', 'like', "%{$v}%"))
            ->orderBy('name')
            ->paginate($perPage);

        return StationResource::collection($stations);
    }

    public function show(Station $station)
    {
        return new StationResource($station->load(['type', 'activeQrToken']));
    }

    public function store(StoreStationRequest $request)
    {
        $station = $this->stations->create($request->validated(), $request->user());

        return new StationResource($station->load(['type', 'activeQrToken']));
    }

    public function update(UpdateStationRequest $request, Station $station)
    {
        $station = $this->stations->update($station, $request->validated(), $request->user());

        return new StationResource($station->load(['type', 'activeQrToken']));
    }

    public function destroy(Request $request, Station $station): JsonResponse
    {
        $this->stations->delete($station, $request->user());

        return response()->json(['message' => 'Station dihapus dan QR dinonaktifkan.']);
    }

    public function regenerateQr(Request $request, Station $station)
    {
        $this->stations->regenerateQr($station, $request->user());

        return new StationResource($station->refresh()->load(['type', 'activeQrToken']));
    }

    public function qr(Station $station)
    {
        $station->load('activeQrToken');
        $url = $this->qr->urlFor($station);

        abort_if($url === null, 404, 'Station tidak memiliki QR aktif.');

        return response($this->qr->renderSvg($url), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-store',
        ]);
    }
}