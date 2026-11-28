<?php

namespace App\Livewire\Admin;

use App\Livewire\AdminComponent;
use App\Services\DashboardService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

#[Layout('layouts.admin')]
#[Title('Dashboard')]
class Dashboard extends AdminComponent
{
    #[Url(as: 'rentang')]
    public int $days = 7;

    public function setDays(int $days): void
    {
        $this->days = in_array($days, [7, 14, 30], true) ? $days : 7;
    }

    public function refreshNow(): void
    {
        $this->dispatch('toast', type: 'success', message: 'Data diperbarui.');
    }

    public function render(DashboardService $dashboard)
    {
        $days = in_array($this->days, [7, 14, 30], true) ? $this->days : 7;

        return view('livewire.admin.dashboard', [
            'days' => $days,
            'summary' => $dashboard->summary(),
            'chart' => $dashboard->revenueSeries($days),
            'stations' => $dashboard->stations(),
            'activities' => $dashboard->recentActivity(12),
            'serverMs' => (int) round(microtime(true) * 1000),
        ]);
    }
}