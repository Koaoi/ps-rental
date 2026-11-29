<?php

namespace App\Providers;

use App\Models\Payment;
use App\Observers\PaymentObserver;
use App\Services\SettingsService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Payment::observe(PaymentObserver::class);

        // Pengaturan dari database menimpa konfigurasi. Aman bila tabel atau cache belum ada (misalnya saat migrasi awal).
        try {
            app(SettingsService::class)->apply();
        } catch (Throwable) {
            //
        }

        // Setiap limiter punya hitungan sendiri. Dengan nama, hitungan tidak saling tercampur.
        $byUser = fn (Request $r) => $r->user() ? 'u'.$r->user()->id : 'ip'.$r->ip();

        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
        RateLimiter::for('webhook', fn (Request $r) => Limit::perMinute(300)->by($r->ip()));

        RateLimiter::for('staff-write', fn (Request $r) => Limit::perMinute(60)->by($byUser($r)));
        RateLimiter::for('staff-sensitive', fn (Request $r) => Limit::perMinute(30)->by($byUser($r)));
        RateLimiter::for('staff-poll', fn (Request $r) => Limit::perMinute(120)->by($byUser($r)));

        RateLimiter::for('admin-export', fn (Request $r) => Limit::perMinute(10)->by($byUser($r)));

        RateLimiter::for('guest-read', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('guest-register', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
        RateLimiter::for('guest-complaint', fn (Request $r) => Limit::perMinute(5)->by($r->ip()));
        RateLimiter::for('guest-complaint-status', fn (Request $r) => Limit::perMinute(30)->by($r->ip()));
        RateLimiter::for('guest-order', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
        RateLimiter::for('guest-order-status', fn (Request $r) => Limit::perMinute(90)->by($r->ip()));
    }
}