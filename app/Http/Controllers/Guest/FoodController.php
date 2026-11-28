<?php

namespace App\Http\Controllers\Guest;

use App\Enums\FoodOrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guest\StoreFoodOrderRequest;
use App\Models\FoodCategory;
use App\Models\FoodOrder;
use App\Services\FoodOrderService;
use App\Services\PaymentService;
use App\Services\StationQrService;
use Illuminate\Http\JsonResponse;

class FoodController extends Controller
{
    public function menu(string $token, StationQrService $qr): JsonResponse
    {
        $station = $qr->findStation($token);

        if (! $station) {
            return response()->json(['message' => 'QR tidak berlaku.'], 404);
        }

        $categories = FoodCategory::where('is_active', true)
            ->with(['products' => fn ($q) => $q->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')->orderBy('name')
            ->get()
            ->filter(fn ($c) => $c->products->isNotEmpty())
            ->values();

        return response()->json(['data' => [
            'station' => ['name' => $station->name],
            // Produk habis tetap ditampilkan (is_available=false) agar bisa ditandai di UI.
            'categories' => $categories->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'products' => $c->products->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'description' => $p->description,
                    'price' => $p->price,
                    'photo_url' => $p->photoUrl(),
                    'is_available' => $p->is_available,
                ])->values(),
            ])->values(),
        ]]);
    }

    public function store(
        string $token,
        StoreFoodOrderRequest $request,
        StationQrService $qr,
        FoodOrderService $orders,
        PaymentService $payments,
    ): JsonResponse {
        $station = $qr->findStation($token);

        if (! $station) {
            return response()->json(['message' => 'QR tidak berlaku.'], 404);
        }

        $order = $orders->create($station, $request->validated()['items'], $request->input('note'), $request->ip());

        // Jika QRIS gagal dibuat, pesanan otomatis dibatalkan dan guest menerima 502.
        $payments->createFoodQris($order);

        return response()->json(['data' => $this->orderData($order->refresh()->load(['items', 'payments']))], 201);
    }

    public function status(string $code, PaymentService $payments): JsonResponse
    {
        $order = $this->findByCode($code);

        if (! $order) {
            return response()->json(['message' => 'Pesanan tidak ditemukan.'], 404);
        }

        $payments->refreshPaymentStatus($order);

        return response()->json(['data' => $this->orderData($order->refresh()->load(['items', 'payments']))]);
    }

    public function cancel(string $code, FoodOrderService $orders): JsonResponse
    {
        $order = $this->findByCode($code);

        if (! $order) {
            return response()->json(['message' => 'Pesanan tidak ditemukan.'], 404);
        }

        if ($order->status !== FoodOrderStatus::AwaitingPayment) {
            return response()->json(['message' => 'Hanya pesanan yang belum dibayar yang dapat dibatalkan.'], 409);
        }

        $orders->cancelAwaiting($order);

        return response()->json(['data' => $this->orderData($order->refresh()->load(['items', 'payments']))]);
    }

    private function findByCode(string $code): ?FoodOrder
    {
        return preg_match('/^FNB-[0-9A-Z]{26}$/', $code) === 1
            ? FoodOrder::where('code', $code)->first()
            : null;
    }

    /** Data publik untuk guest: tanpa IP, tanpa identitas kasir, tanpa data internal. */
    private function orderData(FoodOrder $order): array
    {
        $pending = $order->payments->first(fn ($p) => $p->status === PaymentStatus::Pending);

        return [
            'code' => $order->code,
            'short_code' => $order->shortCode(),
            'station_name' => $order->station_name,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'total_amount' => $order->total_amount,
            'items' => $order->items->map(fn ($i) => [
                'name' => $i->product_name,
                'unit_price' => $i->unit_price,
                'quantity' => $i->quantity,
                'subtotal' => $i->subtotal,
            ])->values(),
            'note' => $order->note,
            'created_at' => $order->created_at->toIso8601String(),
            'expires_at' => $order->expires_at->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'completed_at' => $order->completed_at?->toIso8601String(),
            // QR hanya ditampilkan selama masih menunggu pembayaran.
            'payment' => ($order->status === FoodOrderStatus::AwaitingPayment && $pending) ? [
                'qr_string' => $pending->qr_string,
                'qr_image_url' => $pending->qr_image_url,
                'expires_at' => $pending->expires_at?->toIso8601String(),
            ] : null,
            'server_time' => now()->toIso8601String(),
        ];
    }
}