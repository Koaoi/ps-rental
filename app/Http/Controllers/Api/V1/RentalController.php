<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PayCashRequest;
use App\Http\Requests\Api\V1\StoreRentalRequest;
use App\Http\Resources\Api\V1\RentalResource;
use App\Models\RentalTransaction;
use App\Models\Station;
use App\Services\PaymentService;
use App\Services\RentalService;
use Illuminate\Http\Request;

class RentalController extends Controller
{
    public function store(StoreRentalRequest $request, RentalService $rentals)
    {
        $station = Station::findOrFail($request->integer('station_id'));
        $memberId = $request->filled('member_id') ? $request->integer('member_id') : null;

        $rental = $rentals->create($station, $request->integer('duration_minutes'), $request->user(), $memberId);

        return (new RentalResource($rental))->response()->setStatusCode(201);
    }

    public function show(RentalTransaction $rental)
    {
        return new RentalResource($rental->load(['payments', 'session']));
    }

    public function payCash(PayCashRequest $request, RentalTransaction $rental, PaymentService $payments)
    {
        $payments->payCash($rental, $request->integer('received'), $request->user());

        return new RentalResource($rental->refresh()->load(['payments', 'session']));
    }

    public function payQris(Request $request, RentalTransaction $rental, PaymentService $payments)
    {
        $payments->createQris($rental, $request->user());

        return new RentalResource($rental->refresh()->load(['payments', 'session']));
    }

    /** Dipolling Flutter untuk mengetahui status pembayaran. */
    public function paymentStatus(RentalTransaction $rental, PaymentService $payments)
    {
        $payments->refreshPaymentStatus($rental);

        return new RentalResource($rental->refresh()->load(['payments', 'session']));
    }

    public function cancelQris(Request $request, RentalTransaction $rental, PaymentService $payments)
    {
        $payments->cancelPendingQris($rental, $request->user());

        return new RentalResource($rental->refresh()->load(['payments', 'session']));
    }

    public function cancel(Request $request, RentalTransaction $rental, RentalService $rentals, PaymentService $payments)
    {
        // QRIS yang masih menunggu harus dimatikan di Midtrans lebih dulu.
        $payments->cancelPendingQris($rental, $request->user());

        $rentals->cancel($rental, $request->user());

        return new RentalResource($rental->refresh()->load(['payments']));
    }
}