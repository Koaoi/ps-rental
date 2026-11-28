<?php

namespace App\Livewire\Admin\FoodCategories;

use Illuminate\Support\Facades\Auth;

use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDataTable;
use App\Models\FoodCategory;
use App\Services\FoodCategoryService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Layout('layouts.admin')]
#[Title('Kategori Makanan')]
class Index extends AdminComponent
{
    use WithDataTable;

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $sortOrder = '0';
    public bool $isActive = true;
    public int $editingProducts = 0;

    protected function sortableFields(): array
    {
        return ['name', 'sort_order', 'products_count', 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['sort_order', 'asc'];
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'statusFilter');
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->sortOrder = (string) ((int) FoodCategory::max('sort_order') + 1);
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $category = FoodCategory::withCount('products')->findOrFail($id);

        $this->resetForm();
        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->sortOrder = (string) $category->sort_order;
        $this->isActive = $category->is_active;
        $this->editingProducts = (int) $category->products_count;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    public function save(FoodCategoryService $categories): void
    {
        $this->name = trim($this->name);
        $this->sortOrder = trim($this->sortOrder) === '' ? '0' : trim($this->sortOrder);

        $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('food_categories', 'name')->ignore($this->editingId)],
            'sortOrder' => ['required', 'integer', 'min:0', 'max:9999'],
            'isActive' => ['boolean'],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.unique' => 'Nama kategori sudah dipakai.',
            'name.max' => 'Nama kategori maksimal 80 karakter.',
            'sortOrder.integer' => 'Urutan harus berupa bilangan bulat.',
            'sortOrder.min' => 'Urutan tidak boleh negatif.',
            'sortOrder.max' => 'Urutan maksimal 9999.',
        ]);

        $payload = [
            'name' => $this->name,
            'sort_order' => (int) $this->sortOrder,
            'is_active' => $this->isActive,
        ];

        if ($this->editingId) {
            $categories->update(FoodCategory::findOrFail($this->editingId), $payload, Auth::user());
            $message = "Kategori {$this->name} diperbarui.";
        } else {
            $categories->create($payload, Auth::user());
            $message = "Kategori {$this->name} ditambahkan.";
        }

        $this->closeForm();
        $this->dispatch('toast', type: 'success', message: $message);
    }

    public function toggleActive(int $id, FoodCategoryService $categories): void
    {
        $category = FoodCategory::find($id);

        if (! $category) {
            $this->dispatch('toast', type: 'error', message: 'Kategori tidak ditemukan.');

            return;
        }

        $activate = ! $category->is_active;
        $categories->update($category, ['is_active' => $activate], Auth::user());

        $this->dispatch('toast', type: 'success',
            message: $activate ? "{$category->name} diaktifkan." : "{$category->name} dinonaktifkan.");
    }

    public function delete(int $id, FoodCategoryService $categories): void
    {
        $category = FoodCategory::find($id);

        if (! $category) {
            $this->dispatch('toast', type: 'error', message: 'Kategori tidak ditemukan.');

            return;
        }

        try {
            $categories->delete($category, Auth::user());
        } catch (HttpException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }

        $this->dispatch('toast', type: 'success', message: "Kategori {$category->name} dihapus.");
    }

    public function render()
    {
        [$field, $direction] = $this->sortState();

        $query = FoodCategory::query()
            ->withCount('products')
            ->when($this->searchTerm() !== '', fn ($q) => $q->where('name', 'like', $this->likeTerm()))
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false));

        // $field berasal dari daftar putih sortableFields().
        $query->orderBy($field, $direction)->orderBy('id');

        return view('livewire.admin.food-categories.index', [
            'categories' => $this->paginateRows($query),
            'sort' => [$field, $direction],
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'sortOrder', 'isActive', 'editingProducts');
        $this->resetErrorBag();
    }
}