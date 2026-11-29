<?php

namespace App\Livewire\Concerns;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/** Filter rentang tanggal untuk tabel admin. Dipakai bersama WithDataTable (butuh resetPage()). */
trait WithDateRangeFilter
{
    #[Url(as: 'dari', except: '')]
    public string $dateFrom = '';

    #[Url(as: 'sampai', except: '')]
    public string $dateTo = '';

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function setRange(string $preset): void
    {
        $today = now();

        [$from, $to] = match ($preset) {
            'today' => [$today->copy(), $today->copy()],
            'week' => [$today->copy()->subDays(6), $today->copy()],
            'month' => [$today->copy()->startOfMonth(), $today->copy()],
            default => [null, null],
        };

        $this->dateFrom = $from?->toDateString() ?? '';
        $this->dateTo = $to?->toDateString() ?? '';
        $this->resetPage();
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} awal hari dan akhir hari, sudah diurutkan */
    protected function dateBounds(): array
    {
        $from = $this->parseDate($this->dateFrom);
        $to = $this->parseDate($this->dateTo);

        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from?->startOfDay(), $to?->endOfDay()];
    }

    protected function applyDateRange(Builder $query, string $column): void
    {
        [$start, $end] = $this->dateBounds();

        if ($start) {
            $query->where($column, '>=', $start);
        }

        if ($end) {
            $query->where($column, '<=', $end);
        }
    }

    protected function hasDateRange(): bool
    {
        return $this->dateFrom !== '' || $this->dateTo !== '';
    }

    private function parseDate(string $value): ?Carbon
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ? Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])
            : null;
    }
}