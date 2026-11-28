<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreFoodCategoryRequest;
use App\Http\Requests\Api\V1\Admin\UpdateFoodCategoryRequest;
use App\Http\Resources\Api\V1\FoodCategoryResource;
use App\Models\FoodCategory;
use App\Services\FoodCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FoodCategoryController extends Controller
{
    public function __construct(private FoodCategoryService $categories) {}

    public function index()
    {
        return FoodCategoryResource::collection(
            FoodCategory::withCount('products')->orderBy('sort_order')->orderBy('name')->get()
        );
    }

    public function store(StoreFoodCategoryRequest $request)
    {
        $category = $this->categories->create($request->validated(), $request->user());

        return new FoodCategoryResource($category->refresh());
    }

    public function update(UpdateFoodCategoryRequest $request, FoodCategory $foodCategory)
    {
        return new FoodCategoryResource($this->categories->update($foodCategory, $request->validated(), $request->user()));
    }

    public function destroy(Request $request, FoodCategory $foodCategory): JsonResponse
    {
        $this->categories->delete($foodCategory, $request->user());

        return response()->json(['message' => 'Kategori dihapus.']);
    }
}