<?php

namespace App\Livewire\Admin\Complaints;

use Illuminate\Support\Facades\Auth;

use App\Enums\ComplaintCategory;
use App\Enums\ComplaintStatus;
use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDataTable;
use App\Livewire\Concerns\WithDateRangeFilter;
use App\Models\Complaint;
use App\Models\Station;
use App\Services\ComplaintService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Layout('layouts.admin')]
#[Title('Komplain')]
class Index extends AdminComponent
{
    use WithDataTable, WithDateRangeFilter;

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(as: 'kategori', except: '')]
    public string $categoryFilter = '';

    #[Url(as: 'station', except: '')]
    public string $stationFilter = '';

    #[Locked]
    public ?int $detailId = null;

    public string $statusNote = '';

    protected function sortableFields(): array
    {
        return ['created_at', 'status', 'station_name', 'category'];
    }

    protected function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStationFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'statusFilter', 'categoryFilter', 'stationFilter', 'dateFrom', 'dateTo');
        $this->resetPage();
    }

    // ------------------------------------------------------------ detail

    public function openDetail(int $id): void
    {
        $this->detailId = Complaint::findOrFail($id)->id;
        $this->statusNote = '';
        $this->resetErrorBag();
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
        $this->statusNote = '';
        $this->resetErrorBag();
    }

    public function changeStatus(string $status, ComplaintService $complaints): void
    {
        $target = ComplaintStatus::tryFrom($status);
        $complaint = $this->detailId ? Complaint::find($this->detailId) : null;

        if (! $target || ! $complaint) {
            $this->dispatch('toast', type: 'error', message: 'Komplain atau status tidak valid.');

            return;
        }

        $this->statusNote = trim($this->statusNote);

        $this->validate([
            'statusNote' => ['nullable', 'string', 'max:255'],
        ], ['statusNote.max' => 'Catatan maksimal 255 karakter.']);

        try {
            $complaints->updateStatus($complaint, $target, $this->statusNote === '' ? null : $this->statusNote, Auth::user());
        } catch (HttpException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }

        $this->statusNote = '';
        $this->dispatch('toast', type: 'success', message: "Komplain {$complaint->code} ditandai {$target->label()}.");
    }

    // ------------------------------------------------------------ render

    private function filteredQuery(): Builder
    {
        $categoryValues = array_map(fn (ComplaintCategory $c) => $c->value, ComplaintCategory::cases());

        $query = Complaint::query()
            ->when($this->searchTerm() !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('code', 'like', $this->likeTerm())->orWhere('station_name', 'like', $this->likeTerm())
            ))
            ->when($this->statusFilter === 'open', fn ($q) => $q->whereIn('status', ['pending', 'processing']))
            ->when(in_array($this->statusFilter, ['pending', 'processing', 'resolved'], true),
                fn ($q) => $q->where('status', $this->statusFilter))
            ->when(in_array($this->categoryFilter, $categoryValues, true), fn ($q) => $q->where('category', $this->categoryFilter))
            ->when(ctype_digit($this->stationFilter), fn ($q) => $q->where('station_id', (int) $this->stationFilter));

        $this->applyDateRange($query, 'created_at');

        return $query;
    }

    public function render()
    {
        [$field, $direction] = $this->sortState();

        $list = $this->filteredQuery()->with('handler');

        if ($field === 'status') {
            // Menunggu lebih dulu pada arah naik. $direction sudah divalidasi (asc/desc).
            $list->orderByRaw("FIELD(status, 'pending', 'processing', 'resolved') {$direction}");
        } else {
            // $field berasal dari daftar putih sortableFields().
            $list->orderBy($field, $direction);
        }

        $list->orderByDesc('id');

        $avg = Complaint::where('status', 'resolved')
            ->where('resolved_at', '>=', now()->subDays(30))
            ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, created_at, resolved_at)) AS m')
            ->first();

        $detail = $this->detailId
            ? Complaint::with(['handler', 'histories.user'])->find($this->detailId)
            : null;

        return view('livewire.admin.complaints.index', [
            'complaints' => $this->paginateRows($list),
            'sort' => [$field, $direction],
            'stats' => [
                'pending' => Complaint::where('status', 'pending')->count(),
                'processing' => Complaint::where('status', 'processing')->count(),
                'resolved_today' => Complaint::where('status', 'resolved')
                    ->whereBetween('resolved_at', [now()->startOfDay(), now()->endOfDay()])->count(),
                'avg_minutes' => $avg?->m !== null ? (int) round((float) $avg->m) : null,
            ],
            'categories' => ComplaintCategory::cases(),
            'stations' => Station::withTrashed()->orderBy('name')->get(['id', 'name', 'deleted_at']),
            'detail' => $detail,
            'anyFilter' => $this->searchTerm() !== '' || $this->statusFilter !== '' || $this->categoryFilter !== ''
                || $this->stationFilter !== '' || $this->hasDateRange(),
        ]);
    }
}