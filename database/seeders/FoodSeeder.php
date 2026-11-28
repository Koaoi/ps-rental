<?php

namespace Database\Seeders;

use App\Models\FoodCategory;
use App\Models\FoodProduct;
use Illuminate\Database\Seeder;

class FoodSeeder extends Seeder
{
    public function run(): void
    {
        if (FoodCategory::exists()) {
            return;
        }

        // Menu dan harga hanya contoh awal. Ubah lewat endpoint admin.
        $menu = [
            'Makanan' => [['Nasi Goreng', 18000], ['Mie Instan Telur', 12000]],
            'Minuman' => [['Es Teh Manis', 5000], ['Kopi Susu', 12000]],
            'Snack' => [['Kentang Goreng', 10000], ['Roti Bakar', 11000]],
        ];

        $order = 1;

        foreach ($menu as $categoryName => $products) {
            $category = FoodCategory::create(['name' => $categoryName, 'sort_order' => $order++]);

            foreach ($products as $i => [$name, $price]) {
                FoodProduct::create([
                    'food_category_id' => $category->id,
                    'name' => $name,
                    'price' => $price,
                    'sort_order' => $i + 1,
                ]);
            }
        }
    }
}