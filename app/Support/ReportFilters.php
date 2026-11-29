<?php

namespace App\Support;

use Carbon\Carbon;

/** Filter laporan yang sudah dinormalisasi. Dipakai bersama oleh halaman Laporan dan ekspor CSV. */
final class ReportFilters
{
    public const MAX_DAYS = 366;

    public const STATUS_GROUPS = ['paid', 'waiting', 'cancelled', 'expired'];

    public function __construct(
        public readonly Carbon $start,
        public readonly Carbon $end,
        public readonly ?int $typeId,
        public readonly ?string $method,
        public readonly ?string $kind,
        public readonly ?string $status,
        public readonly bool $clamped = false,
    ) {}

    public static function make(
        string $from = '',
        string $to = '',
        string $type = '',
        string $method = '',
        string $kind = '',
        string $status = '',
    ): self {
        $end = self::parse($to) ?? now();
        $start = self::parse($from) ?? $end->copy()->startOfMonth();

        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        $start = $start->copy()->startOfDay();
        $end = $end->copy()->endOfDay();
        $clamped = false;

        if ((int) round($start->diffInDays($end->copy()->startOfDay())) > self::MAX_DAYS - 1) {
            $start = $end->copy()->subDays(self::MAX_DAYS - 1)->startOfDay();
            $clamped = true;
        }

        return new self(
            $start,
            $end,
            ctype_digit($type) ? (int) $type : null,
            in_array($method, ['cash', 'qris'], true) ? $method : null,
            in_array($kind, ['rental', 'food'], true) ? $kind : null,
            in_array($status, self::STATUS_GROUPS, true) ? $status : null,
            $clamped,
        );
    }

    public function dayCount(): int
    {
        return (int) round($this->start->copy()->startOfDay()->diffInDays($this->end->copy()->startOfDay())) + 1;
    }

    /** Parameter query untuk tautan ekspor. */
    public function exportQuery(): array
    {
        return array_filter([
            'dari' => $this->start->toDateString(),
            'sampai' => $this->end->toDateString(),
            'tipe' => $this->typeId,
            'metode' => $this->method,
            'jenis' => $this->kind,
        ], fn ($v) => $v !== null);
    }

    private static function parse(string $value): ?Carbon
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ? Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay()
            : null;
    }
}