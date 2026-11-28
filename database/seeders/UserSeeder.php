<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(['email' => 'admin@psrental.test'], [
            'role_id' => Role::where('name', RoleName::Admin->value)->value('id'),
            'name' => 'Administrator',
            'password' => 'password123',
            'is_active' => true,
        ]);

        User::updateOrCreate(['email' => 'kasir@psrental.test'], [
            'role_id' => Role::where('name', RoleName::Cashier->value)->value('id'),
            'name' => 'Kasir Satu',
            'password' => 'password123',
            'is_active' => true,
        ]);
    }
}