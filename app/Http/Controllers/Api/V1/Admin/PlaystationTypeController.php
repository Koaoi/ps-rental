<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StorePlaystationTypeRequest;
use App\Http\Requests\Api\V1\Admin\StorePriceRequest;
use App\Http\Requests\Api\V1\Admin\UpdatePlaystationTypeRequest;
use App\Http\Resources\Api\V1\PlaystationTypeResource;
use App\Models\PlaystationType;
use App\Services\PlaystationTypeService;
use Illuminate\Http\JsonResponse;

class PlaystationTypeController extends Controller
{
    public function __construct(private PlaystationTypeService $types) {}

    public function index()
    {
        return PlaystationTypeResource::collection(PlaystationType::orderBy('name')->get());
    }

    public function store(StorePlaystationTypeRequest $request)
    {
        return new PlaystationTypeResource($this->types->create($request->validated(), $request->user()));
    }

    public function update(UpdatePlaystationTypeRequest $request, PlaystationType $playstationType)
    {
        return new PlaystationTypeResource($this->types->update($playstationType, $request->validated(), $request->user()));
    }

    public function prices(PlaystationType $playstationType): JsonResponse
    {
        $rows = $playstationType->prices()
            ->orderByDesc('effective_from')->orderByDesc('id')->limit(50)->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'price_per_hour' => $p->price_per_hour,
                'effective_from' => $p->effective_from->toIso8601String(),
            ]);

        return response()->json(['data' => $rows]);
    }

    public function storePrice(StorePriceRequest $request, PlaystationType $playstationType): JsonResponse
    {
        $price = $this->types->setPrice(
            $playstationType,
            $request->integer('price_per_hour'),
            $request->date('effective_from'),
            $request->user(),
        );

        return response()->json(['data' => [
            'id' => $price->id,
            'price_per_hour' => $price->price_per_hour,
            'effective_from' => $price->effective_from->toIso8601String(),
        ]], 201);
    }
}