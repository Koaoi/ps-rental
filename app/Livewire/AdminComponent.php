<?php

namespace App\Livewire;

use App\Enums\RoleName;
use Livewire\Component;

/**
 * Dasar semua halaman admin. boot() berjalan pada setiap permintaan Livewire (termasuk polling
 * dan aksi), jadi role dicek ulang di setiap interaksi, bukan hanya saat halaman dibuka.
 * Subclass yang mendefinisikan boot() sendiri wajib memanggil parent::boot().
 */
abstract class AdminComponent extends Component
{
    public function boot(): void
    {
        $user = auth()->user();

        abort_unless($user && $user->is_active && $user->hasRole(RoleName::Admin), 403);
    }
}