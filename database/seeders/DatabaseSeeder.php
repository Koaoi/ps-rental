<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            UserSeeder::class,
            PlaystationTypeSeeder::class,
            StationSeeder::class,
            LoyaltySeeder::class,
            FoodSeeder::class,
        ]);
    }
}