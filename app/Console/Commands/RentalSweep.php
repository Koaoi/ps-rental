<?php

namespace App\Console\Commands;

use App\Services\FoodOrderService;
use App\Services\NotificationService;
use App\Services\PaymentService;
use App\Services\RentalService;
use App\Services\SessionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class RentalSweep extends Command
{
    protected $signature = 'rental:sweep';

    protected $description = 'Tutup sesi habis, rekonsiliasi QRIS, kedaluwarsakan transaksi tak dibayar, dan kirim peringatan sesi';

    public function handle(
        SessionService $sessions,
        PaymentService $payments,
        RentalService $rentals,
        FoodOrderService $foods,
        NotificationService $notifier,
    ): int {
        // Detak untuk halaman Pengaturan Sistem: terlihat bila scheduler berhenti.
        Cache::forever('rental_sweep_last', now()->getTimestamp());

        $closed = $sessions->closeExpired();
        // Rekonsiliasi lebih dulu agar pembayaran yang sudah masuk tidak ikut dikedaluwarsakan.
        $checked = $payments->reconcilePending();
        $expired = $rentals->expirePending();
        $foodExpired = $foods->expireStale();
        $alerts = $notifier->sweepSessionAlerts();

        $this->info("Sesi ditutup: {$closed}, QRIS dicek: {$checked}, rental kedaluwarsa: {$expired}, "
            ."pesanan F&B kedaluwarsa: {$foodExpired}, peringatan sesi: {$alerts['ending']} hampir habis, {$alerts['ended']} habis");

        return self::SUCCESS;
    }
}