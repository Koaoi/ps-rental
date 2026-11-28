<?php

namespace App\Livewire\Admin\RentalPricing;

use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDataTable;
use App\Models\PlaystationType;
use App\Models\RentalPrice;
use App\Models\Station;
use App\Services\PlaystationTypeService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Layout('layouts.admin')]
#[Title('Harga Rental')]
class Index extends AdminComponent
{
    use WithDataTable;

    #[Url(as: 'tipe', except: '')]
    public string $typeFilter = '';

    public bool $showForm = false;
    public string $formTypeId = '';
    public string $formPrice = '';
    public string $formMode = 'now';
    public string $formEffective = '';

    protected function sortableFields(): array
    {
        return ['effective_from', 'price_per_hour', 'type'];
    }

    protected function defaultSort(): array
    {
        return ['effective_from', 'desc'];
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('typeFilter');
        $this->resetPage();
    }

    public function openForm(?int $typeId = null): void
    {
        $this->resetForm();
        $this->formTypeId = $typeId ? (string) $typeId : $this->typeFilter;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    public function save(PlaystationTypeService $types): void
    {
        $scheduled = $this->formMode === 'schedule';

        $this->validate([
            'formTypeId' => ['required', Rule::exists('playstation_types', 'id')],
            'formPrice' => ['required', 'integer', 'min:1', 'max:10000000'],
            'formMode' => ['required', Rule::in(['now', 'schedule'])],
            'formEffective' => $scheduled ? ['required', 'date', 'after:now'] : ['nullable'],
        ], [
            'formTypeId.required' => 'Pilih tipe PlayStation.',
            'formTypeId.exists' => 'Tipe PlayStation tidak valid.',
            'formPrice.required' => 'Harga per jam wajib diisi.',
            'formPrice.integer' => 'Harga harus berupa angka bulat (rupiah).',
            'formPrice.min' => 'Harga minimal Rp 1.',
            'formPrice.max' => 'Harga terlalu besar.',
            'formEffective.required' => 'Tentukan tanggal dan jam berlaku.',
            'formEffective.date' => 'Tanggal dan jam tidak valid.',
            'formEffective.after' => 'Waktu berlaku harus di masa depan.',
        ]);

        $type = PlaystationType::findOrFail((int) $this->formTypeId);

        $types->setPrice(
            $type,
            (int) $this->formPrice,
            $scheduled ? Carbon::parse($this->formEffective) : null,
            Auth::user(),
        );

        $message = $scheduled
            ? "Harga {$type->name} dijadwalkan berlaku {$this->formatEffective()}."
            : "Harga {$type->name} diperbarui dan berlaku sekarang.";

        $this->closeForm();
        $this->dispatch('toast', type: 'success', message: $message);
    }

    public function deleteScheduled(int $id, PlaystationTypeService $types): void
    {
        $price = RentalPrice::find($id);

        if (! $price) {
            $this->dispatch('toast', type: 'error', message: 'Harga tidak ditemukan.');

            return;
        }

        try {
            $types->deleteScheduledPrice($price, Auth::user());
        } catch (HttpException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }

        $this->dispatch('toast', type: 'success', message: 'Harga terjadwal dibatalkan.');
    }

    public function render()
    {
        [$sortField, $sortDir] = $this->sortState();

        $summaries = PlaystationType::orderBy('name')->get()->map(function (PlaystationType $type) {
            $base = RentalPrice::where('playstation_type_id', $type->id);

            return [
                'type' => $type,
                'current' => (clone $base)->where('effective_from', '<=', now())
                    ->orderByDesc('effective_from')->orderByDesc('id')->first(),
                'next' => (clone $base)->where('effective_from', '>', now())
                    ->orderBy('effective_from')->first(),
            ];
        });

        $currentIds = $summaries->map(fn ($s) => $s['current']?->id)->filter()->all();

        $query = RentalPrice::query()
            ->join('playstation_types', 'playstation_types.id', '=', 'rental_prices.playstation_type_id')
            ->leftJoin('users', 'users.id', '=', 'rental_prices.created_by')
            ->select('rental_prices.*', 'playstation_types.name as type_name', 'users.name as creator_name')
            ->when($this->typeFilter !== '', fn ($q) => $q->where('rental_prices.playstation_type_id', (int) $this->typeFilter));

        match ($sortField) {
            'price_per_hour' => $query->orderBy('rental_prices.price_per_hour', $sortDir),
            'type' => $query->orderBy('playstation_types.name', $sortDir),
            default => $query->orderBy('rental_prices.effective_from', $sortDir),
        };

        $query->orderByDesc('rental_prices.id');

        return view('livewire.admin.rental-pricing.index', [
            'summaries' => $summaries,
            'currentIds' => $currentIds,
            'prices' => $this->paginateRows($query),
            'sort' => [$sortField, $sortDir],
            'overrides' => Station::with('type')->whereNotNull('hourly_price_override')->orderBy('name')->limit(20)->get(),
            'minEffective' => now()->addMinute()->format('Y-m-d\TH:i'),
        ]);
    }

    private function formatEffective(): string
    {
        return Carbon::parse($this->formEffective)->translatedFormat('j M Y, H:i');
    }

    private function resetForm(): void
    {
        $this->reset('formTypeId', 'formPrice', 'formMode', 'formEffective');
        $this->resetErrorBag();
    }
}