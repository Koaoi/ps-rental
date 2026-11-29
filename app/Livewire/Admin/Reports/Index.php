<?php

namespace App\Livewire\Admin\Reports;

use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDateRangeFilter;
use App\Models\PlaystationType;
use App\Services\ReportService;
use App\Support\Format;
use App\Support\ReportFilters;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

#[Layout('layouts.admin')]
#[Title('Laporan')]
class Index extends AdminComponent
{
    use WithDateRangeFilter;

    #[Url(as: 'tab', except: 'revenue')]
    public string $tab = 'revenue';

    #[Url(as: 'tipe', except: '')]
    public string $typeFilter = '';

    #[Url(as: 'metode', except: '')]
    public string $methodFilter = '';

    #[Url(as: 'jenis', except: '')]
    public string $kindFilter = '';

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    /** Dibutuhkan oleh WithDateRangeFilter. Halaman ini tidak memakai paginasi. */
    public function resetPage(): void
    {
        //
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'transactions' ? 'transactions' : 'revenue';
    }

    public function resetFilters(): void
    {
        $this->reset('typeFilter', 'methodFilter', 'kindFilter', 'statusFilter', 'dateFrom', 'dateTo');
    }

    public function render(ReportService $reports)
    {
        $revenueTab = $this->tab !== 'transactions';

        $filters = ReportFilters::make(
            $this->dateFrom,
            $this->dateTo,
            $this->typeFilter,
            $revenueTab ? $this->methodFilter : '',
            $this->kindFilter,
            $revenueTab ? '' : $this->statusFilter,
        );

        $data = ['f' => $filters, 'revenueTab' => $revenueTab];

        if ($revenueTab) {
            $series = $reports->series($filters);

            $data += [
                'totals' => $reports->totals($filters),
                'series' => $series,
                'chartRows' => collect($series['rows'])->map(fn ($r) => [
                    'label' => $r['short'],
                    'total' => $r['total'],
                    'tooltip' => $r['label'].': '.Format::rupiah($r['total'])
                        .' (Rental '.Format::rupiah($r['rental']).', F&B '.Format::rupiah($r['food']).')',
                ])->all(),
                'byType' => $reports->byType($filters),
                'byStation' => $reports->byStation($filters, 10),
                'exportQuery' => $filters->exportQuery(),
            ];
        } else {
            $data['summary'] = $reports->transactionSummary($filters);
        }

        return view('livewire.admin.reports.index', $data + [
            'types' => PlaystationType::orderBy('name')->get(['id', 'name']),
            'anyFilter' => $this->typeFilter !== '' || $this->methodFilter !== '' || $this->kindFilter !== ''
                || $this->statusFilter !== '' || $this->hasDateRange(),
        ]);
    }
}