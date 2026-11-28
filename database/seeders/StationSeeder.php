<?php

namespace Database\Seeders;

use App\Models\PlaystationType;
use App\Models\Station;
use App\Services\StationService;
use Illuminate\Database\Seeder;

class StationSeeder extends Seeder
{
    public function run(StationService $stations): void
    {
        if (Station::exists()) {
            return;
        }

        foreach (['PS4' => ['PS4 Station 01', 'PS4 Station 02'], 'PS5' => ['PS5 Station 01', 'PS5 Station 02']] as $type => $names) {
            $typeId = PlaystationType::where('name', $type)->value('id');

            foreach ($names as $name) {
                $stations->create(['name' => $name, 'playstation_type_id' => $typeId]);
            }
        }
    }
}