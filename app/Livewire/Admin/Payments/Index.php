<?php

namespace App\Livewire\Admin\Payments;

use Illuminate\Support\Facades\Auth;

use App\Enums\PaymentReviewOutcome;
use App\Enums\PaymentStatus;
use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDataTable;
use App\Livewire\Concerns\WithDateRangeFilter;
use App\Models\FoodOrder;
use App\Models\Payment;
use App\Models\RentalTransaction;
use App\Services\PaymentReviewService;
use App\Services\PaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Layout('layouts.admin')]
#[Title('Pembayaran')]
class Index extends AdminComponent
{
    use WithDataTable, WithDateRangeFilter;

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    #[Url(as: 'metode', except: '')]
    public string $methodFilter = '';

    #[Url(as: 'jenis', except: '')]
    public string $kindFilter = '';

    #[Url(as: 'tinjau', except: '')]
    public string $reviewFilter = '';

    #[Locked]
    public ?int $detailId = null;

    public bool $showResolve = false;
    public string $resolveOutcome = 'refunded';
    public string $resolveNote = '';

    protected function sortableFields(): array
    {
        return ['created_at', 'paid_at', 'amount', 'status'];
    }

    protected function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedMethodFilter(): void
    {
        $this->resetPage();
    }

    public function updatedKindFilter(): void
    {
        $this->resetPage();
    }

    public function updatedReviewFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'statusFilter', 'methodFilter', 'kindFilter', 'reviewFilter', 'dateFrom', 'dateTo');
        $this->resetPage();
    }

    // ------------------------------------------------------------ detail

    public function openDetail(int $id): void
    {
        $this->detailId = Payment::findOrFail($id)->id;
        $this->closeResolve();
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
        $this->closeResolve();
    }

    public function checkProvider(PaymentService $payments): void
    {
        $payment = $this->detailId ? Payment::find($this->detailId) : null;

        if (! $payment) {
            $this->dispatch('toast', type: 'error', message: 'Pembayaran tidak ditemukan.');

            return;
        }

        $result = $payments->reconcile($payment);

        [$type, $message] = match ($result) {
            'paid' => ['success', 'Pembayaran terkonfirmasi lunas di Midtrans.'],
            'pending' => ['info', 'Masih menunggu pembayaran di Midtrans.'],
            'provider_error' => ['error', 'Midtrans tidak dapat dihubungi. Periksa Server Key dan koneksi internet.'],
            'not_found' => ['error', 'Order tidak ditemukan di Midtrans.'],
            'skipped' => ['info', 'Status pembayaran sudah final.'],
            default => ['success', 'Status disinkronkan dengan Midtrans (hasil: '.$result.').'],
        };

        $this->dispatch('toast', type: $type, message: $message);
    }

    // ------------------------------------------------------------ selesaikan peninjauan

    public function openResolve(): void
    {
        $this->showResolve = true;
        $this->resolveOutcome = 'refunded';
        $this->resolveNote = '';
        $this->resetErrorBag();
    }

    public function closeResolve(): void
    {
        $this->showResolve = false;
        $this->resolveOutcome = 'refunded';
        $this->resolveNote = '';
        $this->resetErrorBag();
    }

    public function confirmResolve(PaymentReviewService $reviews): void
    {
        $this->resolveNote = trim($this->resolveNote);

        $this->validate([
            'resolveOutcome' => ['required', Rule::in(array_map(fn ($c) => $c->value, PaymentReviewOutcome::cases()))],
            'resolveNote' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'resolveOutcome.required' => 'Pilih hasil penanganan.',
            'resolveOutcome.in' => 'Hasil penanganan tidak valid.',
            'resolveNote.required' => 'Catatan wajib diisi (misalnya nominal dan cara refund).',
            'resolveNote.min' => 'Catatan minimal 3 karakter.',
            'resolveNote.max' => 'Catatan maksimal 255 karakter.',
        ]);

        $payment = $this->detailId ? Payment::find($this->detailId) : null;

        if (! $payment) {
            $this->dispatch('toast', type: 'error', message: 'Pembayaran tidak ditemukan.');

            return;
        }

        try {
            $reviews->resolve($payment, PaymentReviewOutcome::from($this->resolveOutcome), $this->resolveNote, Auth::user());
        } catch (HttpException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }

        $this->closeResolve();
        $this->dispatch('toast', type: 'success', message: 'Peninjauan ditandai selesai dan tercatat.');
    }

    // ------------------------------------------------------------ render

    private function filteredQuery(): Builder
    {
        $statusValues = array_map(fn (PaymentStatus $s) => $s->value, PaymentStatus::cases());
        $rentalType = (new RentalTransaction)->getMorphClass();
        $foodType = (new FoodOrder)->getMorphClass();

        $query = Payment::query()
            ->when($this->searchTerm() !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('order_id', 'like', $this->likeTerm())
                ->orWhereHasMorph('payable', [RentalTransaction::class, FoodOrder::class],
                    fn ($m) => $m->where('code', 'like', $this->likeTerm()))))
            ->when(in_array($this->statusFilter, $statusValues, true), fn ($q) => $q->where('status', $this->statusFilter))
            ->when(in_array($this->methodFilter, ['cash', 'qris'], true), fn ($q) => $q->where('method', $this->methodFilter))
            ->when($this->kindFilter === 'rental', fn ($q) => $q->where('payable_type', $rentalType))
            ->when($this->kindFilter === 'food', fn ($q) => $q->where('payable_type', $foodType))
            ->when($this->reviewFilter === 'review', fn ($q) => $q->where('needs_review', true))
            ->when($this->reviewFilter === 'resolved', fn ($q) => $q->whereNotNull('reviewed_at'));

        $this->applyDateRange($query, 'created_at');

        return $query;
    }

    public function render()
    {
        [$field, $direction] = $this->sortState();

        $base = $this->filteredQuery();

        $agg = (clone $base)->where('status', 'paid')->selectRaw(
            "COUNT(*) AS c,
             COALESCE(SUM(amount), 0) AS s,
             COALESCE(SUM(CASE WHEN method = 'cash' THEN amount ELSE 0 END), 0) AS cash,
             COALESCE(SUM(CASE WHEN method = 'qris' THEN amount ELSE 0 END), 0) AS qris"
        )->first();

        // $field berasal dari daftar putih sortableFields().
        $list = (clone $base)->with('payable')->orderBy($field, $direction)->orderByDesc('id');

        $detail = $this->detailId ? Payment::with(['payable', 'reviewer'])->find($this->detailId) : null;

        return view('livewire.admin.payments.index', [
            'payments' => $this->paginateRows($list),
            'sort' => [$field, $direction],
            'stats' => [
                'paid_count' => (int) ($agg->c ?? 0),
                'paid_sum' => (int) ($agg->s ?? 0),
                'cash' => (int) ($agg->cash ?? 0),
                'qris' => (int) ($agg->qris ?? 0),
                'needs_review' => Payment::where('needs_review', true)->count(),
            ],
            'detail' => $detail,
            'outcomes' => PaymentReviewOutcome::cases(),
            'anyFilter' => $this->searchTerm() !== '' || $this->statusFilter !== '' || $this->methodFilter !== ''
                || $this->kindFilter !== '' || $this->reviewFilter !== '' || $this->hasDateRange(),
        ]);
    }
}