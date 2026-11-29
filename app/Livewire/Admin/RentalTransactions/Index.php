<?php

namespace App\Livewire\Admin\RentalTransactions;

use App\Enums\RentalTransactionStatus;
use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDataTable;
use App\Livewire\Concerns\WithDateRangeFilter;
use App\Models\Member;
use App\Models\PlaystationType;
use App\Models\RentalTransaction;
use App\Models\Station;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

#[Layout('layouts.admin')]
#[Title('Transaksi Rental')]
class Index extends AdminComponent
{
    use WithDataTable, WithDateRangeFilter;

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(as: 'jenis', except: '')]
    public string $kindFilter = '';

    #[Url(as: 'tipe', except: '')]
    public string $typeFilter = '';

    #[Url(as: 'metode', except: '')]
    public string $methodFilter = '';

    #[Locked]
    public ?int $detailId = null;

    protected function sortableFields(): array
    {
        return ['created_at', 'paid_at', 'total_amount', 'station_name', 'duration_minutes'];
    }

    protected function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedKindFilter(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedMethodFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'statusFilter', 'kindFilter', 'typeFilter', 'methodFilter', 'dateFrom', 'dateTo');
        $this->resetPage();
    }

    public function openDetail(int $id): void
    {
        $this->detailId = RentalTransaction::findOrFail($id)->id;
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    private function filteredQuery(): Builder
    {
        $statusValues = array_map(fn (RentalTransactionStatus $s) => $s->value, RentalTransactionStatus::cases());

        $query = RentalTransaction::query()
            ->when($this->searchTerm() !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('code', 'like', $this->likeTerm())->orWhere('station_name', 'like', $this->likeTerm())
            ))
            ->when(in_array($this->statusFilter, $statusValues, true), fn ($q) => $q->where('status', $this->statusFilter))
            ->when(in_array($this->kindFilter, ['new', 'extension'], true), fn ($q) => $q->where('type', $this->kindFilter))
            // Memakai tipe station saat ini, bukan nama tipe yang disalin ke transaksi.
            ->when(ctype_digit($this->typeFilter), fn ($q) => $q->whereIn(
                'station_id',
                Station::withTrashed()->where('playstation_type_id', (int) $this->typeFilter)->select('id')
            ))
            // Hanya pembayaran yang lunas yang dihitung sebagai metode transaksi.
            ->when(in_array($this->methodFilter, ['cash', 'qris'], true), fn ($q) => $q->whereHas(
                'payments',
                fn ($p) => $p->where('method', $this->methodFilter)->where('status', 'paid')
            ));

        $this->applyDateRange($query, 'created_at');

        return $query;
    }

    public function render()
    {
        [$field, $direction] = $this->sortState();

        $base = $this->filteredQuery();
        $paid = (clone $base)->where('status', 'paid');

        $stats = [
            'total' => (clone $base)->count(),
            'paid' => (clone $paid)->count(),
            'paid_amount' => (int) (clone $paid)->sum('total_amount'),
            'closed' => (clone $base)->whereIn('status', ['cancelled', 'expired'])->count(),
        ];

        // $field berasal dari daftar putih sortableFields().
        $list = (clone $base)->with('payments')->orderBy($field, $direction)->orderByDesc('id');

        $detail = null;
        $session = null;
        $member = null;
        $creator = null;
        $siblings = collect();

        if ($this->detailId) {
            $detail = RentalTransaction::with(['payments', 'session.extensions', 'station'])->find($this->detailId);

            if ($detail) {
                $session = $detail->session;
                $memberId = $detail->member_id ?? $session?->member_id;
                $member = $memberId ? Member::find($memberId) : null;
                $creator = $detail->created_by ? User::find($detail->created_by) : null;

                if ($session) {
                    $siblings = RentalTransaction::where('rental_session_id', $session->id)
                        ->where('id', '!=', $detail->id)->orderBy('id')->get();
                }
            }
        }

        return view('livewire.admin.rental-transactions.index', [
            'transactions' => $this->paginateRows($list),
            'sort' => [$field, $direction],
            'stats' => $stats,
            'types' => PlaystationType::orderBy('name')->get(['id', 'name']),
            'detail' => $detail,
            'session' => $session,
            'member' => $member,
            'creator' => $creator,
            'siblings' => $siblings,
            'anyFilter' => $this->searchTerm() !== '' || $this->statusFilter !== '' || $this->kindFilter !== ''
                || $this->typeFilter !== '' || $this->methodFilter !== '' || $this->hasDateRange(),
        ]);
    }
}