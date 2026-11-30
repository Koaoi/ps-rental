<?php

namespace Tests\Concerns;

use App\Models\Payment;
use App\Models\RentalSession;
use App\Models\RentalTransaction;
use App\Models\Station;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\RentalService;

/** Pembuat rental dan sesi uji lewat service yang sama dengan API. */
trait CreatesRentals
{
    protected function makePendingRental(Station $station, int $minutes = 60, ?User $cashier = null): RentalTransaction
    {
        return app(RentalService::class)->create($station, $minutes, $cashier ?? $this->makeCashier());
    }

    protected function payRentalCash(RentalTransaction $rental, ?int $received = null, ?User $cashier = null): Payment
    {
        return app(PaymentService::class)->payCash(
            $rental,
            $received ?? $rental->total_amount,
            $cashier ?? $this->makeCashier()
        );
    }

    /** Rental baru yang sudah dibayar tunai pas, sehingga sesi langsung berjalan. */
    protected function startSessionFor(Station $station, int $minutes = 60): RentalSession
    {
        $rental = $this->makePendingRental($station, $minutes);
        $this->payRentalCash($rental);

        return RentalSession::findOrFail($rental->fresh()->rental_session_id);
    }
}