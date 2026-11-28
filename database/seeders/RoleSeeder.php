<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        Role::updateOrCreate(['name' => RoleName::Admin->value], ['label' => 'Administrator']);
        Role::updateOrCreate(['name' => RoleName::Cashier->value], ['label' => 'Kasir']);
    }
}