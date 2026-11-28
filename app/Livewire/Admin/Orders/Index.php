<?php

namespace App\Livewire\Admin\Orders;

use Illuminate\Support\Facades\Auth;

use App\Enums\FoodOrderStatus;
use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDataTable;
use App\Models\FoodOrder;
use App\Models\Payment;
use App\Models\Station;
use App\Services\FoodOrderService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Layout('layouts.admin')]
#[Title('Pesanan')]
class Index extends AdminComponent
{
    use WithDataTable;

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(as: 'tanggal', except: '')]
    public string $dateFilter = '';

    #[Url(as: 'station', except: '')]
    public string $stationFilter = '';

    #[Locked]
    public ?int $detailId = null;

    public bool $showCancel = false;
    public string $cancelNote = '';

    protected function sortableFields(): array
    {
        return ['created_at', 'paid_at', 'total_amount', 'station_name'];
    }

    protected function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDateFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStationFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'statusFilter', 'dateFilter', 'stationFilter');
        $this->resetPage();
    }

    // ------------------------------------------------------------ detail

    public function openDetail(int $id): void
    {
        $this->detailId = FoodOrder::findOrFail($id)->id;
        $this->showCancel = false;
        $this->cancelNote = '';
        $this->resetErrorBag();
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
        $this->showCancel = false;
        $this->cancelNote = '';
        $this->resetErrorBag();
    }

    public function changeStatus(string $status, FoodOrderService $orders): void
    {
        if (! $this->detailId || ! in_array($status, ['processing', 'ready', 'completed'], true)) {
            return;
        }

        $order = FoodOrder::find($this->detailId);

        if (! $order) {
            $this->dispatch('toast', type: 'error', message: 'Pesanan tidak ditemukan.');

            return;
        }

        $target = FoodOrderStatus::from($status);

        try {
            $orders->updateStatus($order, $target, null, Auth::user());
        } catch (HttpException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage() ?: 'Perubahan status ditolak.');

            return;
        }

        $this->dispatch('toast', type: 'success', message: "Pesanan {$order->shortCode()} ditandai {$target->label()}.");
    }

    public function openCancel(): void
    {
        $this->showCancel = true;
        $this->cancelNote = '';
        $this->resetErrorBag();
    }

    public function closeCancel(): void
    {
        $this->showCancel = false;
        $this->cancelNote = '';
        $this->resetErrorBag();
    }

    public function confirmCancel(FoodOrderService $orders): void
    {
        $this->cancelNote = trim($this->cancelNote);

        $this->validate([
            'cancelNote' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'cancelNote.required' => 'Alasan pembatalan wajib diisi.',
            'cancelNote.min' => 'Alasan minimal 3 karakter.',
            'cancelNote.max' => 'Alasan maksimal 255 karakter.',
        ]);

        $order = $this->detailId ? FoodOrder::find($this->detailId) : null;

        if (! $order) {
            $this->dispatch('toast', type: 'error', message: 'Pesanan tidak ditemukan.');

            return;
        }

        try {
            $orders->updateStatus($order, FoodOrderStatus::Cancelled, $this->cancelNote, Auth::user());
        } catch (HttpException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage() ?: 'Pembatalan ditolak.');

            return;
        } catch (ValidationException $e) {
            $this->addError('cancelNote', (string) collect($e->errors())->flatten()->first());

            return;
        }

        $this->closeCancel();
        $this->dispatch('toast', type: 'success',
            message: "Pesanan {$order->shortCode()} dibatalkan. Pembayarannya ditandai untuk refund manual.");
    }

    // ------------------------------------------------------------ render

    public function render()
    {
        [$field, $direction] = $this->sortState();
        $statusValues = array_map(fn (FoodOrderStatus $s) => $s->value, FoodOrderStatus::cases());

        $query = FoodOrder::query()
            ->with('payments')
            ->when($this->searchTerm() !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('code', 'like', $this->likeTerm())->orWhere('station_name', 'like', $this->likeTerm())
            ))
            ->when(in_array($this->statusFilter, $statusValues, true), fn ($q) => $q->where('status', $this->statusFilter))
            ->when(ctype_digit($this->stationFilter), fn ($q) => $q->where('station_id', (int) $this->stationFilter))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->dateFilter) === 1,
                fn ($q) => $q->whereDate('created_at', $this->dateFilter));

        // $field berasal dari daftar putih sortableFields().
        $query->orderBy($field, $direction)->orderByDesc('id');

        $start = now()->startOfDay();
        $end = now()->endOfDay();

        $detail = $this->detailId
            ? FoodOrder::with(['items', 'payments', 'handler', 'histories.user'])->find($this->detailId)
            : null;

        return view('livewire.admin.orders.index', [
            'orders' => $this->paginateRows($query),
            'sort' => [$field, $direction],
            'detail' => $detail,
            'stations' => Station::withTrashed()->orderBy('name')->get(['id', 'name', 'deleted_at']),
            'stats' => [
                'queue' => FoodOrder::whereIn('status', ['paid', 'processing', 'ready'])->count(),
                'awaiting' => FoodOrder::where('status', 'awaiting_payment')->where('expires_at', '>', now())->count(),
                'completed_today' => FoodOrder::where('status', 'completed')->whereBetween('completed_at', [$start, $end])->count(),
                'needs_review' => Payment::where('needs_review', true)
                    ->where('payable_type', (new FoodOrder)->getMorphClass())->count(),
            ],
        ]);
    }
}