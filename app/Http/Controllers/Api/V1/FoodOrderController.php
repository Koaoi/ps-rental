<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\FoodOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateFoodOrderStatusRequest;
use App\Http\Resources\Api\V1\FoodOrderResource;
use App\Models\FoodOrder;
use App\Services\FoodOrderService;
use Illuminate\Http\Request;

class FoodOrderController extends Controller
{
    public function index(Request $request)
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 30)));
        $status = $request->query('status');
        $date = (string) $request->query('date', '');
        $active = $status === 'active';

        $orders = FoodOrder::with(['items', 'payments'])
            // Pesanan yang belum dibayar tidak pernah masuk antrean kasir.
            ->whereNotNull('paid_at')
            ->when($active, fn ($q) => $q->whereIn('status', ['paid', 'processing', 'ready']))
            ->when(in_array($status, ['paid', 'processing', 'ready', 'completed', 'cancelled'], true),
                fn ($q) => $q->where('status', $status))
            ->when($request->query('station_id'), fn ($q, $v) => $q->where('station_id', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('code', 'like', "%{$v}%")
                ->orWhere('station_name', 'like', "%{$v}%")))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1, fn ($q) => $q->whereDate('paid_at', $date))
            // Antrean aktif: yang paling lama menunggu di atas.
            ->when($active, fn ($q) => $q->orderBy('paid_at')->orderBy('id'), fn ($q) => $q->orderByDesc('id'))
            ->paginate($perPage);

        return FoodOrderResource::collection($orders)
            ->additional(['server_time' => now()->toIso8601String()]);
    }

    public function show(FoodOrder $foodOrder)
    {
        abort_if($foodOrder->paid_at === null, 404);

        return new FoodOrderResource($foodOrder->load(['items', 'payments', 'handler', 'histories.user']));
    }

    public function updateStatus(UpdateFoodOrderStatusRequest $request, FoodOrder $foodOrder, FoodOrderService $orders)
    {
        abort_if($foodOrder->paid_at === null, 404);

        $updated = $orders->updateStatus(
            $foodOrder,
            FoodOrderStatus::from($request->input('status')),
            $request->input('note'),
            $request->user(),
        );

        return new FoodOrderResource($updated->load(['items', 'payments', 'handler', 'histories.user']));
    }
}