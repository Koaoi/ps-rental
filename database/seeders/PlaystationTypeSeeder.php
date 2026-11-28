<?php

namespace Database\Seeders;

use App\Models\PlaystationType;
use Illuminate\Database\Seeder;

class PlaystationTypeSeeder extends Seeder
{
    public function run(): void
    {
        // Harga hanya contoh awal. Ubah lewat endpoint admin.
        foreach ([['PS4', 10000], ['PS5', 15000]] as [$name, $price]) {
            $type = PlaystationType::firstOrCreate(['name' => $name]);

            if (! $type->prices()->exists()) {
                $type->prices()->create([
                    'price_per_hour' => $price,
                    'effective_from' => now()->subMinute(),
                ]);
            }
        }
    }
}