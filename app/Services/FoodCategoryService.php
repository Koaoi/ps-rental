<?php

namespace App\Services;

use App\Models\FoodCategory;
use App\Models\User;
use Illuminate\Support\Arr;

class FoodCategoryService
{
    public function __construct(private ActivityLogger $log) {}

    public function create(array $data, User $actor): FoodCategory
    {
        $category = FoodCategory::create([
            'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $this->log->record('food_category.created', $category, ['name' => $category->name], $actor);

        return $category;
    }

    public function update(FoodCategory $category, array $data, User $actor): FoodCategory
    {
        $category->fill(Arr::only($data, ['name', 'sort_order', 'is_active']))->save();

        if ($category->getChanges() !== []) {
            $this->log->record('food_category.updated', $category, ['name' => $category->name] + $category->getChanges(), $actor);
        }

        return $category;
    }

    /** Hanya kategori tanpa produk (termasuk produk terhapus) yang boleh dihapus. */
    public function delete(FoodCategory $category, User $actor): void
    {
        if ($category->products()->withTrashed()->exists()) {
            abort(409, 'Kategori masih memiliki produk (termasuk yang sudah dihapus). Nonaktifkan saja kategori ini.');
        }

        $name = $category->name;
        $category->delete();

        $this->log->record('food_category.deleted', $category, ['name' => $name], $actor);
    }
}