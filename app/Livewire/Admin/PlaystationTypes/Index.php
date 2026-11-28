<?php

namespace App\Livewire\Admin\PlaystationTypes;

use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDataTable;
use App\Models\PlaystationType;
use App\Services\PlaystationTypeService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

#[Layout('layouts.admin')]
#[Title('Tipe PlayStation')]
class Index extends AdminComponent
{
    use WithDataTable;

    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public bool $isActive = true;
    public int $editingStationCount = 0;

    protected function sortableFields(): array
    {
        return ['name', 'stations_count', 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['name', 'asc'];
    }

    public function resetFilters(): void
    {
        $this->reset('search');
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $type = PlaystationType::withCount('stations')->findOrFail($id);

        $this->resetForm();
        $this->editingId = $type->id;
        $this->name = $type->name;
        $this->isActive = $type->is_active;
        $this->editingStationCount = (int) $type->stations_count;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    public function save(PlaystationTypeService $types): void
    {
        $this->name = trim($this->name);

        $this->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('playstation_types', 'name')->ignore($this->editingId)],
            'isActive' => ['boolean'],
        ], [
            'name.required' => 'Nama tipe wajib diisi.',
            'name.unique' => 'Nama tipe sudah dipakai.',
            'name.max' => 'Nama tipe maksimal 50 karakter.',
        ]);

        $payload = ['name' => $this->name, 'is_active' => $this->isActive];

        if ($this->editingId) {
            $types->update(PlaystationType::findOrFail($this->editingId), $payload, Auth::user());
            $message = "Tipe {$this->name} diperbarui.";
        } else {
            $types->create($payload, Auth::user());
            $message = "Tipe {$this->name} ditambahkan. Atur harganya di menu Harga Rental.";
        }

        $this->closeForm();
        $this->dispatch('toast', type: 'success', message: $message);
    }

    public function render()
    {
        [$sortField, $sortDir] = $this->sortState();

        $query = PlaystationType::query()
            ->withCount('stations')
            ->when($this->searchTerm() !== '', fn ($q) => $q->where('name', 'like', $this->likeTerm()));

        match ($sortField) {
            'stations_count' => $query->orderBy('stations_count', $sortDir),
            'created_at' => $query->orderBy('created_at', $sortDir),
            default => $query->orderBy('name', $sortDir),
        };

        $query->orderBy('id');

        return view('livewire.admin.playstation-types.index', [
            'types' => $this->paginateRows($query),
            'sort' => [$sortField, $sortDir],
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'isActive', 'editingStationCount');
        $this->resetErrorBag();
    }
}