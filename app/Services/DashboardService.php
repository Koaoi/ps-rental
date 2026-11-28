<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\FoodOrder;
use App\Models\Member;
use App\Models\Payment;
use App\Models\RentalSession;
use App\Models\RentalTransaction;
use App\Models\Station;
use App\Support\ActivityLabels;
use App\Support\Format;
use Illuminate\Support\Collection;

class DashboardService
{
    public function __construct(private SessionService $sessions) {}

    public function summary(): array
    {
        // Pastikan sesi yang sudah habis tidak masih terhitung aktif.
        $this->sessions->closeExpired();

        $start = now()->startOfDay();
        $end = now()->endOfDay();
        $rentalType = (new RentalTransaction)->getMorphClass();
        $foodType = (new FoodOrder)->getMorphClass();

        $paid = Payment::where('status', PaymentStatus::Paid->value)
            ->whereBetween('paid_at', [$start, $end])
            ->selectRaw('payable_type, COUNT(*) AS c, COALESCE(SUM(amount), 0) AS s')
            ->groupBy('payable_type')
            ->get()
            ->keyBy('payable_type');

        $rentalRevenue = (int) ($paid->get($rentalType)?->s ?? 0);
        $foodRevenue = (int) ($paid->get($foodType)?->s ?? 0);
        $rentalCount = (int) ($paid->get($rentalType)?->c ?? 0);
        $foodCount = (int) ($paid->get($foodType)?->c ?? 0);

        $byStatus = Station::selectRaw('status, COUNT(*) AS c')->groupBy('status')->pluck('c', 'status');
        $stationTotal = (int) $byStatus->sum();

        $active = RentalSession::where('status', 'active')->orderBy('ends_at')->get(['id', 'station_name', 'ends_at']);
        $nextEnding = $active->first();

        return [
            'revenue_total' => $rentalRevenue + $foodRevenue,
            'revenue_rental' => $rentalRevenue,
            'revenue_food' => $foodRevenue,
            'transactions_total' => $rentalCount + $foodCount,
            'transactions_rental' => $rentalCount,
            'transactions_food' => $foodCount,
            'stations_total' => $stationTotal,
            'stations_occupied' => (int) ($byStatus['occupied'] ?? 0),
            'stations_available' => (int) ($byStatus['available'] ?? 0),
            'stations_maintenance' => (int) ($byStatus['maintenance'] ?? 0),
            'sessions_active' => $active->count(),
            'next_ending' => $nextEnding
                ? "{$nextEnding->station_name} pukul ".$nextEnding->ends_at->format('H:i')
                : null,
            'members_total' => Member::count(),
            'members_today' => Member::whereBetween('created_at', [$start, $end])->count(),
            'food_queue' => FoodOrder::whereIn('status', ['paid', 'processing', 'ready'])->count(),
            'food_completed_today' => FoodOrder::where('status', 'completed')->whereBetween('completed_at', [$start, $end])->count(),
            'needs_review' => Payment::where('needs_review', true)->count(),
        ];
    }

    /** Pendapatan harian (rental + F&B) untuk $days hari terakhir, termasuk hari ini. */
    public function revenueSeries(int $days): array
    {
        $from = now()->subDays($days - 1)->startOfDay();
        $rentalType = (new RentalTransaction)->getMorphClass();
        $foodType = (new FoodOrder)->getMorphClass();

        $map = [];

        Payment::where('status', PaymentStatus::Paid->value)
            ->where('paid_at', '>=', $from)
            ->selectRaw('DATE(paid_at) AS d, payable_type, SUM(amount) AS s')
            ->groupBy('d', 'payable_type')
            ->get()
            ->each(function ($row) use (&$map) {
                $map[$row->d][$row->payable_type] = (int) $row->s;
            });

        $series = [];

        for ($i = 0; $i < $days; $i++) {
            $day = $from->copy()->addDays($i);
            $key = $day->toDateString();
            $rental = $map[$key][$rentalType] ?? 0;
            $food = $map[$key][$foodType] ?? 0;
            $total = $rental + $food;

            $series[] = [
                'label' => $day->translatedFormat($days > 14 ? 'j' : 'D j'),
                'total' => $total,
                'tooltip' => $day->translatedFormat('l, j F Y').': '.Format::rupiah($total)
                    .' (Rental '.Format::rupiah($rental).', F&B '.Format::rupiah($food).')',
            ];
        }

        return $series;
    }

    public function stations(): Collection
    {
        return Station::with(['type', 'activeSession', 'liveHold'])->orderBy('name')->get();
    }

    /** @return array<int, array{label: string, detail: string, actor: string, time: string}> */
    public function recentActivity(int $limit = 12): array
    {
        return ActivityLog::query()
            ->leftJoin('users', 'users.id', '=', 'activity_logs.user_id')
            ->select('activity_logs.*', 'users.name as actor_name')
            ->orderByDesc('activity_logs.id')
            ->limit($limit)
            ->get()
            ->map(fn (ActivityLog $log) => [
                'label' => ActivityLabels::label($log->action),
                'detail' => ActivityLabels::detail($log),
                'actor' => $log->actor_name ?? 'Sistem',
                'time' => $log->created_at?->diffForHumans() ?? '',
            ])
            ->all();
    }
}