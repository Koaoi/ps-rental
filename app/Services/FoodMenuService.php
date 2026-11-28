<?php

namespace App\Services;

use App\Models\FoodProduct;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

class FoodMenuService
{
    public function __construct(private ActivityLogger $log) {}

    public function createProduct(array $data, ?UploadedFile $photo, User $actor): FoodProduct
    {
        $path = $photo?->store('food-products', 'public');

        try {
            $product = FoodProduct::create($data + ['photo_path' => $path]);
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }

            throw $e;
        }

        $this->log->record('food_product.created', $product, ['name' => $product->name, 'price' => $product->price], $actor);

        return $product;
    }

    public function updateProduct(FoodProduct $product, array $data, ?UploadedFile $photo, bool $removePhoto, User $actor): FoodProduct
    {
        $old = $product->photo_path;
        $new = null;

        if ($photo) {
            $new = $photo->store('food-products', 'public');
            $data['photo_path'] = $new;
        } elseif ($removePhoto) {
            $data['photo_path'] = null;
        }

        try {
            $product->fill($data)->save();
        } catch (Throwable $e) {
            if ($new) {
                Storage::disk('public')->delete($new);
            }

            throw $e;
        }

        if (($photo || $removePhoto) && $old) {
            Storage::disk('public')->delete($old);
        }

        $this->log->record('food_product.updated', $product, $product->getChanges(), $actor);

        return $product;
    }

    /** Soft delete. Riwayat pesanan aman karena nama dan harga sudah disalin ke item pesanan. */
    public function deleteProduct(FoodProduct $product, User $actor): void
    {
        $path = $product->photo_path;

        $product->forceFill(['photo_path' => null])->save();
        $product->delete();

        if ($path) {
            Storage::disk('public')->delete($path);
        }

        $this->log->record('food_product.deleted', $product, ['name' => $product->name], $actor);
    }
}