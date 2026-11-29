@use('App\Support\Format')

@php
    $groupLabels = [
        'paid' => 'Lunas (sudah dibayar)',
        'waiting' => 'Menunggu pembayaran',
        'cancelled' => 'Dibatalkan',
        'expired' => 'Kedaluwarsa',
    ];
    $groupTones = ['paid' => 'ok', 'waiting' => 'warn', 'cancelled' => 'bad', 'expired' => 'neutral'];
    $rentalStatus = ['paid' => 'paid', 'waiting' => 'pending', 'cancelled' => 'cancelled', 'expired' => 'expired'];
    $foodStatus = ['waiting' => 'awaiting_payment', 'cancelled' => 'cancelled', 'expired' => 'expired'];
@endphp

<div>
    <div class="page-head">
        <div>
            <h1>Laporan</h1>
            <p class="muted">
                Periode {{ $f->start->translatedFormat('j M Y') }} sampai {{ $f->end->translatedFormat('j M Y') }}
                ({{ $f->dayCount() }} hari)
            </p>
        </div>
        <div class="segmented" role="group" aria-label="Jenis laporan">
            <button type="button" wire:click="setTab('revenue')" class="{{ $revenueTab ? 'is-active' : '' }}">Pendapatan</button>
            <button type="button" wire:click="setTab('transactions')" class="{{ ! $revenueTab ? 'is-active' : '' }}">Status transaksi</button>
        </div>
    </div>

    @if ($f->clamped)
        <div class="alert alert-warn section-gap">Rentang dibatasi maksimal {{ \App\Support\ReportFilters::MAX_DAYS }} hari. Tanggal awal disesuaikan otomatis.</div>
    @endif

    <section class="card section-gap">
        <div class="toolbar">
            <select class="select" wire:model.live="typeFilter" aria-label="Filter tipe PlayStation">
                <option value="">Semua tipe PlayStation</option>
                @foreach ($types as $type)
                    <option value="{{ $type->id }}">{{ $type->name }}</option>
                @endforeach
            </select>

            @if ($revenueTab)
                <select class="select" wire:model.live="methodFilter" aria-label="Filter metode pembayaran">
                    <option value="">Semua metode</option>
                    <option value="cash">Tunai</option>
                    <option value="qris">QRIS</option>
                </select>
            @else
                <select class="select" wire:model.live="statusFilter" aria-label="Filter status transaksi">
                    <option value="">Semua status</option>
                    @foreach ($groupLabels as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            @endif

            <select class="select" wire:model.live="kindFilter" aria-label="Filter jenis">
                <option value="">Rental dan F&amp;B</option>
                <option value="rental">Rental saja</option>
                <option value="food">F&amp;B saja</option>
            </select>
        </div>

        <div class="toolbar">
            <x-admin.date-range />
            @if ($anyFilter)
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <p class="muted small">
            @if ($revenueTab)
                Pendapatan dihitung dari pembayaran yang lunas, menurut tanggal pembayaran. Tanpa tanggal, laporan memakai bulan berjalan.
            @else
                Jumlah dan nilai transaksi menurut tanggal dibuat. Hanya transaksi lunas yang menjadi pendapatan.
            @endif
        </p>
    </section>

    <div wire:loading.class="is-loading" wire:target="typeFilter,methodFilter,kindFilter,statusFilter,dateFrom,dateTo,setRange,setTab,resetFilters">
        @if ($revenueTab)
            <div class="grid-stats section-gap">
                <x-admin.stat label="Total pendapatan" :value="Format::rupiah($totals['total'])"
                    :hint="Format::number($totals['count']).' pembayaran'" />
                <x-admin.stat label="Rental" :value="Format::rupiah($totals['rental'])"
                    :hint="Format::number($totals['rental_count']).' pembayaran'" />
                <x-admin.stat label="Makanan dan minuman" :value="Format::rupiah($totals['food'])"
                    :hint="Format::number($totals['food_count']).' pembayaran'" />
                <x-admin.stat label="Rata-rata per pembayaran"
                    :value="Format::rupiah($totals['count'] > 0 ? intdiv($totals['total'], $totals['count']) : 0)" />
            </div>

            <section class="card section-gap">
                <div class="card-head">
                    <h2>Pendapatan per {{ $series['monthly'] ? 'bulan' : 'hari' }}</h2>
                    <div class="row-actions">
                        <a class="btn btn-sm" href="{{ route('admin.reports.export', ['kind' => 'pendapatan'] + $exportQuery) }}">Unduh detail (CSV)</a>
                        <a class="btn btn-sm" href="{{ route('admin.reports.export', ['kind' => 'periode'] + $exportQuery) }}">Unduh rekap (CSV)</a>
                    </div>
                </div>

                @if ($totals['total'] === 0)
                    <div class="empty">Tidak ada pendapatan pada filter ini.</div>
                @else
                    <x-admin.bar-chart :rows="$chartRows"
                        wire:key="chart-{{ $f->start->timestamp }}-{{ $f->end->timestamp }}-{{ $f->typeId }}-{{ $f->method }}-{{ $f->kind }}" />
                @endif
            </section>

            <section class="card section-gap">
                <div class="card-head"><h2>Rincian per periode</h2></div>
                <div class="table-wrap scroll-y">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Periode</th>
                            <th class="num">Rental</th>
                            <th class="num">F&amp;B</th>
                            <th class="num">Total</th>
                            <th class="num">Pembayaran</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($series['rows'] as $row)
                            <tr wire:key="row-{{ $row['key'] }}" class="{{ $row['total'] === 0 ? 'row-zero' : '' }}">
                                <td>{{ $row['label'] }}</td>
                                <td class="num">{{ Format::rupiah($row['rental']) }}</td>
                                <td class="num">{{ Format::rupiah($row['food']) }}</td>
                                <td class="num"><strong>{{ Format::rupiah($row['total']) }}</strong></td>
                                <td class="num">{{ Format::number($row['count']) }}</td>
                            </tr>
                        @endforeach
                        <tr class="total-row">
                            <td>Total</td>
                            <td class="num">{{ Format::rupiah($totals['rental']) }}</td>
                            <td class="num">{{ Format::rupiah($totals['food']) }}</td>
                            <td class="num">{{ Format::rupiah($totals['total']) }}</td>
                            <td class="num">{{ Format::number($totals['count']) }}</td>
                        </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="grid-3 section-gap">
                <section class="card">
                    <div class="card-head"><h2>Per metode</h2></div>
                    <table class="table">
                        <tbody>
                        <tr><td>Tunai</td><td class="num">{{ Format::rupiah($totals['cash']) }}</td></tr>
                        <tr><td>QRIS</td><td class="num">{{ Format::rupiah($totals['qris']) }}</td></tr>
                        </tbody>
                    </table>
                </section>

                <section class="card">
                    <div class="card-head"><h2>Per tipe PlayStation</h2></div>
                    @forelse ($byType as $row)
                        <div class="rank-row" wire:key="bt-{{ $loop->index }}">
                            <span>{{ $row['name'] }}</span>
                            <span class="num">{{ Format::rupiah($row['amount']) }}</span>
                        </div>
                    @empty
                        <div class="empty">Tidak ada data.</div>
                    @endforelse
                </section>

                <section class="card">
                    <div class="card-head"><h2>Station teratas</h2></div>
                    @forelse ($byStation as $row)
                        <div class="rank-row" wire:key="bs-{{ $loop->index }}">
                            <span>{{ $row['name'] }}</span>
                            <span class="num">{{ Format::rupiah($row['amount']) }}</span>
                        </div>
                    @empty
                        <div class="empty">Tidak ada data.</div>
                    @endforelse
                </section>
            </div>
        @else
            <section class="card section-gap">
                <div class="card-head"><h2>Transaksi menurut status</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Status</th>
                            <th class="num">Rental</th>
                            <th class="num">Nilai rental</th>
                            <th class="num">F&amp;B</th>
                            <th class="num">Nilai F&amp;B</th>
                            <th class="num">Total transaksi</th>
                            <th class="num">Total nilai</th>
                            <th class="num">Lihat</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($summary as $row)
                            @php
                                $g = $row['group'];
                                $rentalLink = route('admin.rental-transactions', array_filter([
                                    'status' => $rentalStatus[$g],
                                    'dari' => $f->start->toDateString(),
                                    'sampai' => $f->end->toDateString(),
                                    'tipe' => $f->typeId,
                                ], fn ($v) => $v !== null));
                                $foodLink = route('admin.orders', array_filter(['status' => $foodStatus[$g] ?? null], fn ($v) => $v !== null));
                            @endphp
                            <tr wire:key="sum-{{ $g }}">
                                <td><x-admin.badge :tone="$groupTones[$g]">{{ $groupLabels[$g] }}</x-admin.badge></td>
                                <td class="num">{{ Format::number($row['rental_count']) }}</td>
                                <td class="num">{{ Format::rupiah($row['rental_amount']) }}</td>
                                <td class="num">{{ Format::number($row['food_count']) }}</td>
                                <td class="num">{{ Format::rupiah($row['food_amount']) }}</td>
                                <td class="num"><strong>{{ Format::number($row['count']) }}</strong></td>
                                <td class="num"><strong>{{ Format::rupiah($row['amount']) }}</strong></td>
                                <td class="num">
                                    <div class="row-actions">
                                        <a class="btn btn-quiet btn-sm" href="{{ $rentalLink }}" wire:navigate>Rental</a>
                                        <a class="btn btn-quiet btn-sm" href="{{ $foodLink }}" wire:navigate>F&amp;B</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="muted small section-gap">
                    Tautan F&amp;B tidak membawa rentang tanggal, karena halaman Pesanan hanya menyaring satu tanggal. Status F&amp;B Lunas mencakup dibayar, diproses, siap, dan selesai.
                </p>
            </section>
        @endif
    </div>
</div>