<?php

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Hanya staf aktif (kasir atau admin) yang boleh mengikuti channel private-staff.
Broadcast::channel('staff', function (User $user) {
    return $user->is_active && $user->hasRole(RoleName::Admin, RoleName::Cashier);
});