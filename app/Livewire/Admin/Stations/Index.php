<?php

namespace App\Livewire\Admin\Stations;

use App\Enums\StationStatus;
use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDataTable;
use App\Models\PlaystationType;
use App\Models\Station;
use App\Services\SessionService;
use App\Services\StationQrService;
use App\Services\StationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Layout('layouts.admin')]
#[Title('Station')]
class Index extends AdminComponent
{
    use WithDataTable;

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(as: 'tipe', except: '')]
    public string $typeFilter = '';

    // Form tambah/ubah
    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $playstationTypeId = '';
    public string $priceOverride = '';
    public string $formStatus = 'available';
    public bool $editingLocked = false;

    // Modal QR
    public ?int $qrStationId = null;

    protected function sortableFields(): array
    {
        return ['name', 'type', 'status', 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['name', 'asc'];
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

    // ------------------------------------------------------------ form

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $station = Station::findOrFail($id);

        $this->resetForm();
        $this->editingId = $station->id;
        $this->name = $station->name;
        $this->playstationTypeId = (string) $station->playstation_type_id;
        $this->priceOverride = $station->hourly_price_override ? (string) $station->hourly_price_override : '';
        $this->formStatus = $station->status === StationStatus::Maintenance ? 'maintenance' : 'available';
        $this->editingLocked = $station->status === StationStatus::Occupied || $station->liveHold()->exists();
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    public function save(StationService $stations): void
    {
        $this->name = trim($this->name);
        $station = $this->editingId ? Station::findOrFail($this->editingId) : null;

        $typeUnchanged = $station && (int) $this->playstationTypeId === $station->playstation_type_id;
        $typeRule = $typeUnchanged
            ? Rule::exists('playstation_types', 'id')
            : Rule::exists('playstation_types', 'id')->where('is_active', true);

        $this->validate([
            'name' => ['required', 'string', 'max:80',
                Rule::unique('stations', 'name')->whereNull('deleted_at')->ignore($this->editingId)],
            'playstationTypeId' => ['required', $typeRule],
            'priceOverride' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'formStatus' => ['required', Rule::in(['available', 'maintenance'])],
        ], [
            'name.required' => 'Nama station wajib diisi.',
            'name.unique' => 'Nama station sudah dipakai.',
            'name.max' => 'Nama station maksimal 80 karakter.',
            'playstationTypeId.required' => 'Pilih jenis PlayStation.',
            'playstationTypeId.exists' => 'Jenis PlayStation tidak valid atau nonaktif.',
            'priceOverride.integer' => 'Harga harus berupa angka bulat (rupiah).',
            'priceOverride.min' => 'Harga minimal Rp 1.',
            'priceOverride.max' => 'Harga terlalu besar.',
        ]);

        $payload = [
            'name' => $this->name,
            'playstation_type_id' => (int) $this->playstationTypeId,
            'hourly_price_override' => $this->priceOverride === '' ? null : (int) $this->priceOverride,
            'status' => $this->formStatus,
        ];

        if ($station) {
            // Status dan tipe terkunci saat station dipakai atau ditahan: jangan dikirim sama sekali.
            if ($this->editingLocked || $station->status === StationStatus::Occupied) {
                unset($payload['status']);
            }

            $stations->update($station, $payload, Auth::user());
            $message = "Station {$this->name} diperbarui.";
        } else {
            $stations->create($payload, Auth::user());
            $message = "Station {$this->name} ditambahkan beserta QR Code-nya.";
        }

        $this->closeForm();
        $this->dispatch('toast', type: 'success', message: $message);
    }

    // ------------------------------------------------------------ hapus

    public function delete(int $id, StationService $stations): void
    {
        $station = Station::find($id);

        if (! $station) {
            $this->dispatch('toast', type: 'error', message: 'Station tidak ditemukan.');

            return;
        }

        try {
            $stations->delete($station, Auth::user());
        } catch (HttpException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }

        $this->dispatch('toast', type: 'success', message: "Station {$station->name} dihapus. QR Code dinonaktifkan.");
    }

    // ------------------------------------------------------------ QR

    public function showQr(int $id): void
    {
        $this->qrStationId = Station::findOrFail($id)->id;
    }

    public function closeQr(): void
    {
        $this->qrStationId = null;
    }

    public function regenerateQr(int $id, StationService $stations): void
    {
        $station = Station::find($id);

        if (! $station) {
            $this->dispatch('toast', type: 'error', message: 'Station tidak ditemukan.');

            return;
        }

        $stations->regenerateQr($station, Auth::user());
        $this->dispatch('toast', type: 'success', message: 'QR Code baru dibuat. QR lama tidak berlaku lagi.');
    }

    // ------------------------------------------------------------ render

    public function render(SessionService $sessions, StationQrService $qrService)
    {
        $sessions->closeExpired();

        [$sortField, $sortDir] = $this->sortState();

        $query = Station::query()
            ->with(['type', 'activeSession', 'liveHold'])
            ->when($this->searchTerm() !== '', fn ($q) => $q->where('name', 'like', $this->likeTerm()))
            ->when(in_array($this->statusFilter, ['available', 'occupied', 'maintenance'], true),
                fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->typeFilter !== '', fn ($q) => $q->where('playstation_type_id', (int) $this->typeFilter));

        match ($sortField) {
            'type' => $query->orderBy(
                PlaystationType::select('name')->whereColumn('playstation_types.id', 'stations.playstation_type_id'),
                $sortDir
            ),
            'status' => $query->orderBy('status', $sortDir),
            'created_at' => $query->orderBy('created_at', $sortDir),
            default => $query->orderBy('name', $sortDir),
        };

        $query->orderBy('id');

        $typeOptions = PlaystationType::query()
            ->where('is_active', true)
            ->when($this->playstationTypeId !== '', fn ($q) => $q->orWhere('id', (int) $this->playstationTypeId))
            ->orderBy('name')
            ->get(['id', 'name']);

        $qr = null;

        if ($this->qrStationId) {
            $station = Station::with('activeQrToken')->find($this->qrStationId);
            $url = $station ? $qrService->urlFor($station) : null;

            if ($station && $url) {
                $qr = [
                    'id' => $station->id,
                    'name' => $station->name,
                    'url' => $url,
                    'svg' => preg_replace('/^<\?xml[^>]*\?>\s*/', '', $qrService->renderSvg($url, 320)),
                    'file' => 'qr-'.Str::slug($station->name).'.svg',
                ];
            }
        }

        return view('livewire.admin.stations.index', [
            'stations' => $this->paginateRows($query),
            'sort' => [$sortField, $sortDir],
            'allTypes' => PlaystationType::orderBy('name')->get(['id', 'name']),
            'typeOptions' => $typeOptions,
            'qr' => $qr,
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'playstationTypeId', 'priceOverride', 'formStatus', 'editingLocked');
        $this->resetErrorBag();
    }
}