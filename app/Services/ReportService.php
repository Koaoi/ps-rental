<?php

namespace App\Services;

use App\Models\FoodOrder;
use App\Models\PlaystationType;
use App\Models\RentalTransaction;
use App\Support\ReportFilters;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

class ReportService
{
    private const RENTAL_GROUPS = [
        'paid' => 'paid', 'pending' => 'waiting', 'cancelled' => 'cancelled', 'expired' => 'expired',
    ];

    private const FOOD_GROUPS = [
        'paid' => 'paid', 'processing' => 'paid', 'ready' => 'paid', 'completed' => 'paid',
        'awaiting_payment' => 'waiting', 'cancelled' => 'cancelled', 'expired' => 'expired',
    ];

    /** @return list<string> */
    private function kinds(ReportFilters $f): array
    {
        return $f->kind ? [$f->kind] : ['rental', 'food'];
    }

    /** Pembayaran lunas dalam rentang, digabung ke transaksi dan station. */
    private function paidQuery(ReportFilters $f, string $kind): Builder
    {
        $isRental = $kind === 'rental';
        $table = $isRental ? 'rental_transactions' : 'food_orders';
        $morph = $isRental ? (new RentalTransaction)->getMorphClass() : (new FoodOrder)->getMorphClass();

        return DB::table('payments as p')
            ->join("{$table} as t", 't.id', '=', 'p.payable_id')
            ->join('stations as s', 's.id', '=', 't.station_id')
            ->where('p.payable_type', $morph)
            ->where('p.status', 'paid')
            ->whereBetween('p.paid_at', [$f->start, $f->end])
            ->when($f->typeId !== null, fn ($q) => $q->where('s.playstation_type_id', $f->typeId))
            ->when($f->method !== null, fn ($q) => $q->where('p.method', $f->method));
    }

    public function totals(ReportFilters $f): array
    {
        $out = ['total' => 0, 'count' => 0, 'rental' => 0, 'rental_count' => 0, 'food' => 0, 'food_count' => 0, 'cash' => 0, 'qris' => 0];

        foreach ($this->kinds($f) as $kind) {
            $row = $this->paidQuery($f, $kind)->selectRaw(
                "COUNT(*) AS c,
                 COALESCE(SUM(p.amount), 0) AS s,
                 COALESCE(SUM(CASE WHEN p.method = 'cash' THEN p.amount ELSE 0 END), 0) AS cash,
                 COALESCE(SUM(CASE WHEN p.method = 'qris' THEN p.amount ELSE 0 END), 0) AS qris"
            )->first();

            $out[$kind] = (int) $row->s;
            $out[$kind.'_count'] = (int) $row->c;
            $out['total'] += (int) $row->s;
            $out['count'] += (int) $row->c;
            $out['cash'] += (int) $row->cash;
            $out['qris'] += (int) $row->qris;
        }

        return $out;
    }

    /**
     * Pendapatan per hari, atau per bulan bila rentang lebih dari 62 hari.
     *
     * @return array{monthly: bool, rows: list<array<string, mixed>>}
     */
    public function series(ReportFilters $f): array
    {
        $monthly = $f->dayCount() > 62;
        $expr = $monthly ? "DATE_FORMAT(p.paid_at, '%Y-%m')" : 'DATE(p.paid_at)';

        $map = [];

        foreach ($this->kinds($f) as $kind) {
            $this->paidQuery($f, $kind)
                ->selectRaw("{$expr} AS k, COALESCE(SUM(p.amount), 0) AS s, COUNT(*) AS c")
                ->groupBy('k')
                ->get()
                ->each(function ($row) use (&$map, $kind) {
                    $map[$row->k][$kind] = (int) $row->s;
                    $map[$row->k][$kind.'_count'] = (int) $row->c;
                });
        }

        $rows = [];
        $cursor = $monthly ? $f->start->copy()->startOfMonth() : $f->start->copy()->startOfDay();
        $short = $f->dayCount() <= 14 ? 'D j' : 'j';

        while ($cursor->lte($f->end)) {
            $key = $monthly ? $cursor->format('Y-m') : $cursor->toDateString();
            $rental = $map[$key]['rental'] ?? 0;
            $food = $map[$key]['food'] ?? 0;

            $rows[] = [
                'key' => $key,
                'label' => $monthly ? $cursor->translatedFormat('F Y') : $cursor->translatedFormat('l, j M Y'),
                'short' => $monthly ? $cursor->translatedFormat('M') : $cursor->translatedFormat($short),
                'rental' => $rental,
                'rental_count' => $map[$key]['rental_count'] ?? 0,
                'food' => $food,
                'food_count' => $map[$key]['food_count'] ?? 0,
                'total' => $rental + $food,
                'count' => ($map[$key]['rental_count'] ?? 0) + ($map[$key]['food_count'] ?? 0),
            ];

            $monthly ? $cursor->addMonthNoOverflow() : $cursor->addDay();
        }

        return ['monthly' => $monthly, 'rows' => $rows];
    }

    /** @return list<array{name: string, amount: int, count: int}> */
    public function byType(ReportFilters $f): array
    {
        $acc = [];

        foreach ($this->kinds($f) as $kind) {
            $this->paidQuery($f, $kind)
                ->selectRaw('s.playstation_type_id AS tid, COALESCE(SUM(p.amount), 0) AS s, COUNT(*) AS c')
                ->groupBy('s.playstation_type_id')
                ->get()
                ->each(function ($row) use (&$acc) {
                    $acc[$row->tid]['amount'] = ($acc[$row->tid]['amount'] ?? 0) + (int) $row->s;
                    $acc[$row->tid]['count'] = ($acc[$row->tid]['count'] ?? 0) + (int) $row->c;
                });
        }

        $names = PlaystationType::pluck('name', 'id');

        return collect($acc)
            ->map(fn ($v, $tid) => ['name' => $names[$tid] ?? 'Tidak diketahui', 'amount' => $v['amount'], 'count' => $v['count']])
            ->sortByDesc('amount')->values()->all();
    }

    /** @return list<array{name: string, amount: int, count: int}> */
    public function byStation(ReportFilters $f, int $limit = 10): array
    {
        $acc = [];

        foreach ($this->kinds($f) as $kind) {
            $this->paidQuery($f, $kind)
                ->selectRaw('t.station_id AS sid, MAX(t.station_name) AS name, COALESCE(SUM(p.amount), 0) AS s, COUNT(*) AS c')
                ->groupBy('t.station_id')
                ->get()
                ->each(function ($row) use (&$acc) {
                    $acc[$row->sid]['name'] = $row->name;
                    $acc[$row->sid]['amount'] = ($acc[$row->sid]['amount'] ?? 0) + (int) $row->s;
                    $acc[$row->sid]['count'] = ($acc[$row->sid]['count'] ?? 0) + (int) $row->c;
                });
        }

        return collect($acc)->sortByDesc('amount')->take($limit)->values()->all();
    }

    /**
     * Ringkasan transaksi per kelompok status, menurut tanggal dibuat.
     *
     * @return list<array<string, int|string>>
     */
    public function transactionSummary(ReportFilters $f): array
    {
        $groups = [];

        foreach (ReportFilters::STATUS_GROUPS as $g) {
            $groups[$g] = ['group' => $g, 'rental_count' => 0, 'rental_amount' => 0, 'food_count' => 0, 'food_amount' => 0];
        }

        if ($f->kind === null || $f->kind === 'rental') {
            $this->txBase($f, 'rental_transactions')
                ->selectRaw('t.status AS st, COUNT(*) AS c, COALESCE(SUM(t.total_amount), 0) AS s')
                ->groupBy('t.status')->get()
                ->each(function ($row) use (&$groups) {
                    if ($g = self::RENTAL_GROUPS[$row->st] ?? null) {
                        $groups[$g]['rental_count'] += (int) $row->c;
                        $groups[$g]['rental_amount'] += (int) $row->s;
                    }
                });
        }

        if ($f->kind === null || $f->kind === 'food') {
            $this->txBase($f, 'food_orders')
                ->selectRaw('t.status AS st, COUNT(*) AS c, COALESCE(SUM(t.total_amount), 0) AS s')
                ->groupBy('t.status')->get()
                ->each(function ($row) use (&$groups) {
                    if ($g = self::FOOD_GROUPS[$row->st] ?? null) {
                        $groups[$g]['food_count'] += (int) $row->c;
                        $groups[$g]['food_amount'] += (int) $row->s;
                    }
                });
        }

        return collect($groups)
            ->when($f->status, fn ($c, $status) => $c->only([$status]))
            ->map(fn ($g) => $g + [
                'count' => $g['rental_count'] + $g['food_count'],
                'amount' => $g['rental_amount'] + $g['food_amount'],
            ])
            ->values()->all();
    }

    private function txBase(ReportFilters $f, string $table): Builder
    {
        return DB::table("{$table} as t")
            ->join('stations as s', 's.id', '=', 't.station_id')
            ->whereBetween('t.created_at', [$f->start, $f->end])
            ->when($f->typeId !== null, fn ($q) => $q->where('s.playstation_type_id', $f->typeId));
    }

    /** Detail pembayaran lunas untuk ekspor, urut waktu bayar. Dialirkan lewat cursor. */
    public function paymentRows(ReportFilters $f): LazyCollection
    {
        $queries = [];

        foreach ($this->kinds($f) as $kind) {
            $kindExpr = $kind === 'rental'
                ? "CASE WHEN t.type = 'extension' THEN 'Perpanjangan' ELSE 'Rental' END"
                : "'F&B'";

            $queries[] = $this->paidQuery($f, $kind)
                ->join('playstation_types as ty', 'ty.id', '=', 's.playstation_type_id')
                ->selectRaw(
                    "p.id AS id, p.paid_at AS paid_at, p.order_id AS order_id, {$kindExpr} AS kind,
                     t.code AS code, t.station_name AS station_name, ty.name AS type_name,
                     p.method AS method, p.amount AS amount"
                );
        }

        $union = array_shift($queries);

        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        return DB::query()->fromSub($union, 'u')->orderBy('paid_at')->orderBy('id')->cursor();
    }
}