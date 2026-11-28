<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreFoodProductRequest;
use App\Http\Requests\Api\V1\Admin\UpdateFoodProductRequest;
use App\Http\Resources\Api\V1\FoodProductResource;
use App\Models\FoodProduct;
use App\Services\FoodMenuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class FoodProductController extends Controller
{
    public function __construct(private FoodMenuService $menu) {}

    public function index(Request $request)
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $available = $request->query('is_available');

        $products = FoodProduct::with('category')
            ->when($request->query('food_category_id'), fn ($q, $v) => $q->where('food_category_id', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where('name', 'like', "%{$v}%"))
            ->when(in_array($available, ['0', '1', 'true', 'false'], true),
                fn ($q) => $q->where('is_available', filter_var($available, FILTER_VALIDATE_BOOLEAN)))
            ->orderBy('food_category_id')->orderBy('sort_order')->orderBy('name')
            ->paginate($perPage);

        return FoodProductResource::collection($products);
    }

    public function store(StoreFoodProductRequest $request)
    {
        $product = $this->menu->createProduct(
            Arr::except($request->validated(), ['photo']),
            $request->file('photo'),
            $request->user(),
        );

        return new FoodProductResource($product->refresh()->load('category'));
    }

    /** Dipetakan ke POST dan PATCH: PHP tidak mengisi file upload pada request PATCH multipart. */
    public function update(UpdateFoodProductRequest $request, FoodProduct $foodProduct)
    {
        $product = $this->menu->updateProduct(
            $foodProduct,
            Arr::except($request->validated(), ['photo', 'remove_photo']),
            $request->file('photo'),
            $request->boolean('remove_photo'),
            $request->user(),
        );

        return new FoodProductResource($product->load('category'));
    }

    public function destroy(Request $request, FoodProduct $foodProduct): JsonResponse
    {
        $this->menu->deleteProduct($foodProduct, $request->user());

        return response()->json(['message' => 'Produk dihapus.']);
    }
}