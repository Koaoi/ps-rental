<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\FoodOrderResource;
use App\Models\FoodOrder;
use Illuminate\Http\Request;

class FoodOrderController extends Controller
{
    public function index(Request $request)
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $status = $request->query('status');
        $date = (string) $request->query('date', '');

        $orders = FoodOrder::with(['items', 'payments'])
            ->when(in_array($status, ['awaiting_payment', 'paid', 'processing', 'ready', 'completed', 'cancelled', 'expired'], true),
                fn ($q) => $q->where('status', $status))
            ->when($request->query('station_id'), fn ($q, $v) => $q->where('station_id', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('code', 'like', "%{$v}%")
                ->orWhere('station_name', 'like', "%{$v}%")))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1, fn ($q) => $q->whereDate('created_at', $date))
            ->orderByDesc('id')
            ->paginate($perPage);

        return FoodOrderResource::collection($orders);
    }

    public function show(FoodOrder $foodOrder)
    {
        return new FoodOrderResource($foodOrder->load(['items', 'payments', 'handler', 'histories.user']));
    }
}