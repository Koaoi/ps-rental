<?php

namespace App\Livewire\Admin\FoodProducts;

use Illuminate\Support\Facades\Auth;

use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDataTable;
use App\Models\FoodCategory;
use App\Models\FoodProduct;
use App\Services\FoodMenuService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

#[Layout('layouts.admin')]
#[Title('Produk Makanan')]
class Index extends AdminComponent
{
    use WithDataTable, WithFileUploads;

    #[Url(as: 'kategori', except: '')]
    public string $categoryFilter = '';

    #[Url(as: 'stok', except: '')]
    public string $availabilityFilter = '';

    public bool $showForm = false;
    public ?int $editingId = null;
    public string $categoryId = '';
    public string $name = '';
    public string $description = '';
    public string $price = '';
    public string $sortOrder = '0';
    public bool $isAvailable = true;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $photo = null;
    public ?string $currentPhoto = null;
    public bool $removePhoto = false;

    protected function sortableFields(): array
    {
        return ['name', 'category', 'price', 'sort_order', 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['category', 'asc'];
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedAvailabilityFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'categoryFilter', 'availabilityFilter');
        $this->resetPage();
    }

    // ------------------------------------------------------------ form

    public function openCreate(): void
    {
        $this->resetForm();
        $this->categoryId = ctype_digit($this->categoryFilter) ? $this->categoryFilter : '';
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $product = FoodProduct::findOrFail($id);

        $this->resetForm();
        $this->editingId = $product->id;
        $this->categoryId = (string) $product->food_category_id;
        $this->name = $product->name;
        $this->description = (string) $product->description;
        $this->price = (string) $product->price;
        $this->sortOrder = (string) $product->sort_order;
        $this->isAvailable = $product->is_available;
        $this->currentPhoto = $product->photo_path;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    /** Validasi segera setelah file dipilih, supaya galat tampil sebelum menekan Simpan. */
    public function updatedPhoto(): void
    {
        try {
            $this->validateOnly('photo', ['photo' => $this->photoRules()], $this->photoMessages());
            $this->resetErrorBag('photo');
        } catch (ValidationException $e) {
            $this->addError('photo', (string) $e->validator->errors()->first('photo'));
            $this->photo = null;
        }
    }

    public function save(FoodMenuService $menu): void
    {
        $this->name = trim($this->name);
        $this->description = trim($this->description);
        $this->sortOrder = trim($this->sortOrder) === '' ? '0' : trim($this->sortOrder);

        $product = $this->editingId ? FoodProduct::findOrFail($this->editingId) : null;

        $categoryUnchanged = $product && (int) $this->categoryId === $product->food_category_id;
        $categoryRule = $categoryUnchanged
            ? Rule::exists('food_categories', 'id')
            : Rule::exists('food_categories', 'id')->where('is_active', true);

        $this->validate([
            'categoryId' => ['required', $categoryRule],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'integer', 'min:1', 'max:10000000'],
            'sortOrder' => ['required', 'integer', 'min:0', 'max:9999'],
            'isAvailable' => ['boolean'],
            'photo' => $this->photoRules(),
        ], [
            'categoryId.required' => 'Pilih kategori.',
            'categoryId.exists' => 'Kategori tidak valid atau nonaktif.',
            'name.required' => 'Nama produk wajib diisi.',
            'name.max' => 'Nama produk maksimal 120 karakter.',
            'description.max' => 'Deskripsi maksimal 500 karakter.',
            'price.required' => 'Harga wajib diisi.',
            'price.integer' => 'Harga harus berupa angka bulat (rupiah).',
            'price.min' => 'Harga minimal Rp 1.',
            'price.max' => 'Harga terlalu besar.',
            'sortOrder.integer' => 'Urutan harus berupa bilangan bulat.',
            'sortOrder.min' => 'Urutan tidak boleh negatif.',
        ] + $this->photoMessages());

        $payload = [
            'food_category_id' => (int) $this->categoryId,
            'name' => $this->name,
            'description' => $this->description === '' ? null : $this->description,
            'price' => (int) $this->price,
            'is_available' => $this->isAvailable,
            'sort_order' => (int) $this->sortOrder,
        ];

        if ($product) {
            $menu->updateProduct($product, $payload, $this->photo, $this->removePhoto, Auth::user());
            $message = "Produk {$this->name} diperbarui.";
        } else {
            $menu->createProduct($payload, $this->photo, Auth::user());
            $message = "Produk {$this->name} ditambahkan.";
        }

        $this->closeForm();
        $this->dispatch('toast', type: 'success', message: $message);
    }

    // ------------------------------------------------------------ aksi baris

    public function toggleAvailable(int $id, FoodMenuService $menu): void
    {
        $product = FoodProduct::find($id);

        if (! $product) {
            $this->dispatch('toast', type: 'error', message: 'Produk tidak ditemukan.');

            return;
        }

        $available = ! $product->is_available;
        $menu->updateProduct($product, ['is_available' => $available], null, false, Auth::user());

        $this->dispatch('toast', type: 'success',
            message: $available ? "{$product->name} tersedia lagi." : "{$product->name} ditandai habis.");
    }

    public function delete(int $id, FoodMenuService $menu): void
    {
        $product = FoodProduct::find($id);

        if (! $product) {
            $this->dispatch('toast', type: 'error', message: 'Produk tidak ditemukan.');

            return;
        }

        $menu->deleteProduct($product, Auth::user());

        $this->dispatch('toast', type: 'success', message: "Produk {$product->name} dihapus. Riwayat pesanan tetap tersimpan.");
    }

    // ------------------------------------------------------------ render

    public function render()
    {
        [$field, $direction] = $this->sortState();

        $query = FoodProduct::query()
            ->with('category')
            ->when($this->searchTerm() !== '', fn ($q) => $q->where('name', 'like', $this->likeTerm()))
            ->when(ctype_digit($this->categoryFilter), fn ($q) => $q->where('food_category_id', (int) $this->categoryFilter))
            ->when($this->availabilityFilter === 'available', fn ($q) => $q->where('is_available', true))
            ->when($this->availabilityFilter === 'sold_out', fn ($q) => $q->where('is_available', false));

        match ($field) {
            'category' => $query->orderBy(
                FoodCategory::select('name')->whereColumn('food_categories.id', 'food_products.food_category_id'),
                $direction
            )->orderBy('sort_order'),
            'price' => $query->orderBy('price', $direction),
            'sort_order' => $query->orderBy('sort_order', $direction),
            'created_at' => $query->orderBy('created_at', $direction),
            default => $query->orderBy('name', $direction),
        };

        $query->orderBy('name')->orderBy('id');

        $categoryOptions = FoodCategory::query()
            ->where('is_active', true)
            ->when($this->categoryId !== '', fn ($q) => $q->orWhere('id', (int) $this->categoryId))
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        return view('livewire.admin.food-products.index', [
            'products' => $this->paginateRows($query),
            'sort' => [$field, $direction],
            'allCategories' => FoodCategory::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'categoryOptions' => $categoryOptions,
        ]);
    }

    private function photoRules(): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
    }

    private function photoMessages(): array
    {
        return [
            'photo.image' => 'File harus berupa gambar.',
            'photo.mimes' => 'Format foto harus JPG, PNG, atau WebP.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
            'photo.uploaded' => 'Unggahan gagal. Periksa ukuran file (maksimal 2 MB) lalu coba lagi.',
        ];
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'categoryId', 'name', 'description', 'price', 'sortOrder', 'isAvailable',
            'photo', 'currentPhoto', 'removePhoto');
        $this->resetErrorBag();
    }
}