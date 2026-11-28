<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private ActivityLogger $log) {}

    public function showLogin()
    {
        return view('admin.login');
    }

    public function login(AdminLoginRequest $request): RedirectResponse
    {
        $email = Str::lower($request->input('email'));
        $key = 'admin-login:'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        // Hanya akun aktif ber-role admin. Pesan galat sama untuk semua kegagalan.
        $ok = Auth::attempt([
            'email' => $email,
            'password' => $request->input('password'),
            'is_active' => true,
            fn (Builder $query) => $query->whereHas('role', fn ($r) => $r->where('name', RoleName::Admin->value)),
        ], $request->boolean('remember'));

        if (! $ok) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => 'Email atau password salah, atau akun tidak memiliki akses admin.',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        $this->log->record('admin.login', null, [], Auth::user());

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->log->record('admin.logout', null, [], $request->user());

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}