@use('App\Support\Format')
@use('App\Enums\StationStatus')

<div wire:poll.10s.visible>
    <div class="page-head">
        <div>
            <h1>Dashboard</h1>
            <p class="muted">{{ now()->translatedFormat('l, j F Y') }}</p>
        </div>
        <button type="button" class="btn" wire:click="refreshNow" wire:loading.attr="disabled" wire:target="refreshNow">
            Muat ulang
        </button>
    </div>

    <div class="grid-stats">
        <x-admin.stat label="Pendapatan hari ini" :value="Format::rupiah($summary['revenue_total'])"
            :hint="'Rental '.Format::rupiah($summary['revenue_rental']).' | F&B '.Format::rupiah($summary['revenue_food'])" />

        <x-admin.stat label="Transaksi hari ini" :value="Format::number($summary['transactions_total'])"
            :hint="$summary['transactions_rental'].' rental | '.$summary['transactions_food'].' F&B'" />

        <x-admin.stat label="Station dipakai" :value="Format::number($summary['stations_occupied'])"
            :hint="'dari '.$summary['stations_total'].' station'" />

        <x-admin.stat label="Station tersedia" :value="Format::number($summary['stations_available'])"
            :hint="$summary['stations_maintenance'].' dalam perawatan'" />

        <x-admin.stat label="Sesi aktif" :value="Format::number($summary['sessions_active'])"
            :hint="$summary['next_ending'] ? 'Berikutnya selesai: '.$summary['next_ending'] : 'Tidak ada sesi berjalan'" />

        <x-admin.stat label="Total member" :value="Format::number($summary['members_total'])"
            :hint="$summary['members_today'].' baru hari ini'" />

        <x-admin.stat label="Antrean pesanan" :value="Format::number($summary['food_queue'])"
            :hint="$summary['food_completed_today'].' selesai hari ini'" />

        <x-admin.stat label="Perlu ditinjau" :value="Format::number($summary['needs_review'])"
            :tone="$summary['needs_review'] > 0 ? 'warn' : null"
            :hint="$summary['needs_review'] > 0 ? 'Pembayaran butuh penanganan manual' : 'Tidak ada pembayaran bermasalah'" />
    </div>

    <div class="grid-main">
        <div class="stack">
            <section class="card">
                <div class="card-head">
                    <h2>Pendapatan</h2>
                    <div class="segmented" role="group" aria-label="Rentang">
                        @foreach ([7, 14, 30] as $option)
                            <button type="button" wire:click="setDays({{ $option }})"
                                    class="{{ $days === $option ? 'is-active' : '' }}">{{ $option }} hari</button>
                        @endforeach
                    </div>
                </div>

                <div wire:loading.class="is-loading" wire:target="setDays">
                    @if (collect($chart)->sum('total') === 0)
                        <div class="empty">Belum ada pendapatan pada rentang ini.</div>
                    @else
                        <x-admin.bar-chart :rows="$chart" wire:key="chart-{{ $days }}" />
                    @endif
                </div>
            </section>

            <section class="card">
                <div class="card-head">
                    <h2>Monitor station</h2>
                    <span class="muted small">Diperbarui otomatis</span>
                </div>

                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>Station</th>
                            <th>Tipe</th>
                            <th>Status</th>
                            <th class="num">Sisa waktu</th>
                            <th class="num">Selesai</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($stations as $st)
                            @php
                                $session = $st->activeSession;
                                $endTs = $session?->ends_at->getTimestamp() ?? 0;
                            @endphp
                            <tr wire:key="st-{{ $st->id }}-{{ $st->status->value }}-{{ $endTs }}">
                                <td><strong>{{ $st->name }}</strong></td>
                                <td class="muted">{{ $st->type->name }}</td>
                                <td>
                                    @if ($session)
                                        <x-admin.badge tone="info">Dipakai</x-admin.badge>
                                    @elseif ($st->liveHold)
                                        <x-admin.badge tone="warn">Menunggu pembayaran</x-admin.badge>
                                    @elseif ($st->status === StationStatus::Maintenance)
                                        <x-admin.badge>Perawatan</x-admin.badge>
                                    @else
                                        <x-admin.badge tone="ok">Tersedia</x-admin.badge>
                                    @endif
                                </td>
                                <td class="num">
                                    @if ($session)
                                        <span class="timer" x-data="countdown({{ $endTs * 1000 }}, {{ $serverMs }})"
                                              x-text="label" :class="{ 'is-urgent': left <= 300 }"></span>
                                    @else
                                        <span class="muted">-</span>
                                    @endif
                                </td>
                                <td class="num muted">{{ $session ? $session->ends_at->format('H:i') : '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty">Belum ada station.</div></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <section class="card">
            <div class="card-head">
                <h2>Aktivitas terbaru</h2>
            </div>

            @forelse ($activities as $activity)
                <div class="activity-item">
                    <p class="activity-title">{{ $activity['label'] }}</p>
                    @if ($activity['detail'] !== '')
                        <p class="activity-detail">{{ $activity['detail'] }}</p>
                    @endif
                    <p class="activity-meta">{{ $activity['actor'] }} | {{ $activity['time'] }}</p>
                </div>
            @empty
                <div class="empty">Belum ada aktivitas.</div>
            @endforelse
        </section>
    </div>
</div>