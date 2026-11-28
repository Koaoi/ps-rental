<?php

namespace App\Livewire\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Pencarian, urutan, dan paginasi untuk tabel admin.
 * Properti publik Livewire bisa diubah klien, jadi semua nilai divalidasi ulang di sini.
 */
trait WithDataTable
{
    use WithPagination;

    #[Url(as: 'cari', except: '')]
    public string $search = '';

    #[Url(as: 'urut', except: '')]
    public string $sortField = '';

    #[Url(as: 'arah', except: 'asc')]
    public string $sortDirection = 'asc';

    #[Url(as: 'per', except: 10)]
    public int $perPage = 10;

    /** Kolom yang boleh diurutkan (daftar putih). */
    abstract protected function sortableFields(): array;

    /** @return array{0: string, 1: string} [kolom, arah] bila pengguna belum memilih urutan */
    abstract protected function defaultSort(): array;

    public function paginationView(): string
    {
        return 'pagination.admin';
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, $this->sortableFields(), true)) {
            return;
        }

        [$current, $direction] = $this->sortState();

        if ($current === $field) {
            $this->sortDirection = $direction === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortDirection = 'asc';
        }

        $this->sortField = $field;
        $this->resetPage();
    }

    /** @return array{0: string, 1: string} urutan yang berlaku sekarang */
    protected function sortState(): array
    {
        if (in_array($this->sortField, $this->sortableFields(), true)) {
            return [$this->sortField, $this->sortDirection === 'desc' ? 'desc' : 'asc'];
        }

        return $this->defaultSort();
    }

    protected function perPageValue(): int
    {
        return in_array($this->perPage, [10, 25, 50], true) ? $this->perPage : 10;
    }

    protected function searchTerm(): string
    {
        return trim(mb_substr($this->search, 0, 100));
    }

    /** Pola LIKE yang aman dari karakter wildcard buatan pengguna. */
    protected function likeTerm(): string
    {
        return '%'.addcslashes($this->searchTerm(), '%_\\').'%';
    }

    protected function paginateRows(Builder $query): LengthAwarePaginator
    {
        $rows = $query->paginate($this->perPageValue());

        // Setelah menghapus data di halaman terakhir, mundur ke halaman terakhir yang masih ada.
        if ($rows->isEmpty() && $rows->currentPage() > 1) {
            $rows = $query->paginate($this->perPageValue(), ['*'], 'page', $rows->lastPage());
        }

        return $rows;
    }
}