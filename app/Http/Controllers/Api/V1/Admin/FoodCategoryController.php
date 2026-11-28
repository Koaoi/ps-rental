<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreFoodCategoryRequest;
use App\Http\Requests\Api\V1\Admin\UpdateFoodCategoryRequest;
use App\Http\Resources\Api\V1\FoodCategoryResource;
use App\Models\FoodCategory;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FoodCategoryController extends Controller
{
    public function __construct(private ActivityLogger $log) {}

    public function index()
    {
        return FoodCategoryResource::collection(
            FoodCategory::withCount('products')->orderBy('sort_order')->orderBy('name')->get()
        );
    }

    public function store(StoreFoodCategoryRequest $request)
    {
        $category = FoodCategory::create($request->validated());
        $this->log->record('food_category.created', $category, ['name' => $category->name], $request->user());

        return new FoodCategoryResource($category->refresh());
    }

    public function update(UpdateFoodCategoryRequest $request, FoodCategory $foodCategory)
    {
        $foodCategory->update($request->validated());
        $this->log->record('food_category.updated', $foodCategory, $foodCategory->getChanges(), $request->user());

        return new FoodCategoryResource($foodCategory);
    }

    public function destroy(Request $request, FoodCategory $foodCategory): JsonResponse
    {
        if ($foodCategory->products()->withTrashed()->exists()) {
            abort(409, 'Kategori masih memiliki produk. Nonaktifkan saja kategori ini.');
        }

        $foodCategory->delete();
        $this->log->record('food_category.deleted', $foodCategory, ['name' => $foodCategory->name], $request->user());

        return response()->json(['message' => 'Kategori dihapus.']);
    }
}