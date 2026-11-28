<?php

namespace App\Livewire\Admin\Rewards;

use Illuminate\Support\Facades\Auth;

use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDataTable;
use App\Models\PlaystationType;
use App\Models\RewardSetting;
use App\Services\RewardService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

#[Layout('layouts.admin')]
#[Title('Reward')]
class Index extends AdminComponent
{
    use WithDataTable;

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(as: 'tipe', except: '')]
    public string $typeFilter = '';

    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $pointsRequired = '';
    public string $durationMinutes = '';
    public string $typeId = '';
    public bool $isActive = true;
    public int $editingRedemptions = 0;

    protected function sortableFields(): array
    {
        return ['name', 'points_required', 'duration_minutes', 'redemptions_count', 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['points_required', 'asc'];
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'statusFilter', 'typeFilter');
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $reward = RewardSetting::withCount('redemptions')->findOrFail($id);

        $this->resetForm();
        $this->editingId = $reward->id;
        $this->name = $reward->name;
        $this->pointsRequired = (string) $reward->points_required;
        $this->durationMinutes = (string) $reward->duration_minutes;
        $this->typeId = $reward->playstation_type_id ? (string) $reward->playstation_type_id : '';
        $this->isActive = $reward->is_active;
        $this->editingRedemptions = (int) $reward->redemptions_count;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    public function save(RewardService $rewards): void
    {
        $this->name = trim($this->name);

        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'pointsRequired' => ['required', 'integer', 'min:1', 'max:10000000'],
            'durationMinutes' => ['required', 'integer', 'min:1', 'max:720'],
            'typeId' => ['nullable', Rule::exists('playstation_types', 'id')],
            'isActive' => ['boolean'],
        ], [
            'name.required' => 'Nama reward wajib diisi.',
            'name.max' => 'Nama reward maksimal 100 karakter.',
            'pointsRequired.required' => 'Poin yang dibutuhkan wajib diisi.',
            'pointsRequired.integer' => 'Poin harus berupa bilangan bulat.',
            'pointsRequired.min' => 'Poin minimal 1.',
            'pointsRequired.max' => 'Poin terlalu besar.',
            'durationMinutes.required' => 'Durasi wajib diisi.',
            'durationMinutes.integer' => 'Durasi harus berupa bilangan bulat (menit).',
            'durationMinutes.min' => 'Durasi minimal 1 menit.',
            'durationMinutes.max' => 'Durasi maksimal 720 menit (12 jam).',
            'typeId.exists' => 'Tipe PlayStation tidak valid.',
        ]);

        $payload = [
            'name' => $this->name,
            'points_required' => (int) $this->pointsRequired,
            'duration_minutes' => (int) $this->durationMinutes,
            'playstation_type_id' => $this->typeId === '' ? null : (int) $this->typeId,
            'is_active' => $this->isActive,
        ];

        if ($this->editingId) {
            $rewards->update(RewardSetting::findOrFail($this->editingId), $payload, Auth::user());
            $message = "Reward {$this->name} diperbarui.";
        } else {
            $rewards->create($payload, Auth::user());
            $message = "Reward {$this->name} ditambahkan.";
        }

        $this->closeForm();
        $this->dispatch('toast', type: 'success', message: $message);
    }

    public function toggleActive(int $id, RewardService $rewards): void
    {
        $reward = RewardSetting::find($id);

        if (! $reward) {
            $this->dispatch('toast', type: 'error', message: 'Reward tidak ditemukan.');

            return;
        }

        $activate = ! $reward->is_active;
        $rewards->update($reward, ['is_active' => $activate], Auth::user());

        $this->dispatch('toast', type: 'success',
            message: $activate ? "{$reward->name} diaktifkan." : "{$reward->name} dinonaktifkan.");
    }

    public function render()
    {
        [$field, $direction] = $this->sortState();

        $query = RewardSetting::query()
            ->with('type')
            ->withCount('redemptions')
            ->when($this->searchTerm() !== '', fn ($q) => $q->where('name', 'like', $this->likeTerm()))
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($this->typeFilter === 'all', fn ($q) => $q->whereNull('playstation_type_id'))
            ->when(ctype_digit($this->typeFilter), fn ($q) => $q->where('playstation_type_id', (int) $this->typeFilter));

        // $field berasal dari daftar putih sortableFields().
        $query->orderBy($field, $direction)->orderBy('id');

        return view('livewire.admin.rewards.index', [
            'rewards' => $this->paginateRows($query),
            'sort' => [$field, $direction],
            'types' => PlaystationType::orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'pointsRequired', 'durationMinutes', 'typeId', 'isActive', 'editingRedemptions');
        $this->resetErrorBag();
    }
}