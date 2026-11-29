@use('App\Support\Format')
@use('App\Enums\PaymentStatus')
@use('App\Enums\RentalTransactionStatus')
@use('App\Enums\RentalTransactionType')

<div @if (! $detailId) wire:poll.15s.visible @endif>
    <div class="page-head">
        <div>
            <h1>Transaksi Rental</h1>
            <p class="muted">Seluruh transaksi rental baru dan perpanjangan. Harga yang tercatat adalah harga saat transaksi dibuat.</p>
        </div>
    </div>

    <div class="grid-stats">
        <x-admin.stat label="Transaksi" :value="Format::number($stats['total'])" hint="Sesuai filter yang aktif" />
        <x-admin.stat label="Lunas" :value="Format::number($stats['paid'])" />
        <x-admin.stat label="Nilai lunas" :value="Format::rupiah($stats['paid_amount'])" />
        <x-admin.stat label="Batal atau kedaluwarsa" :value="Format::number($stats['closed'])" />
    </div>

    <section class="card">
        <div class="toolbar">
            <input type="search" class="input toolbar-search" placeholder="Cari kode atau nama station"
                   wire:model.live.debounce.300ms="search" aria-label="Cari transaksi">

            <select class="select" wire:model.live="statusFilter" aria-label="Filter status">
                <option value="">Semua status</option>
                @foreach (RentalTransactionStatus::cases() as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </select>

            <select class="select" wire:model.live="kindFilter" aria-label="Filter jenis">
                <option value="">Semua jenis</option>
                @foreach (RentalTransactionType::cases() as $kind)
                    <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                @endforeach
            </select>

            <select class="select" wire:model.live="typeFilter" aria-label="Filter tipe PlayStation">
                <option value="">Semua tipe PS</option>
                @foreach ($types as $type)
                    <option value="{{ $type->id }}">{{ $type->name }}</option>
                @endforeach
            </select>

            <select class="select" wire:model.live="methodFilter" aria-label="Filter metode pembayaran">
                <option value="">Semua metode</option>
                <option value="cash">Tunai</option>
                <option value="qris">QRIS</option>
            </select>
        </div>

        <div class="toolbar">
            <x-admin.date-range />

            @if ($anyFilter)
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton wire:loading.delay wire:target="search,statusFilter,kindFilter,typeFilter,methodFilter,dateFrom,dateTo,setRange,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>Kode</th>
                        <x-admin.sort-th field="station_name" label="Station" :sort="$sort" />
                        <th>Jenis</th>
                        <x-admin.sort-th field="duration_minutes" label="Durasi" :sort="$sort" align="right" />
                        <x-admin.sort-th field="total_amount" label="Total" :sort="$sort" align="right" />
                        <th>Metode</th>
                        <th>Status</th>
                        <x-admin.sort-th field="created_at" label="Dibuat" :sort="$sort" />
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($transactions as $trx)
                        @php($paidPayment = $trx->payments->first(fn ($p) => $p->status === PaymentStatus::Paid))
                        <tr wire:key="trx-{{ $trx->id }}">
                            <td class="mono" title="{{ $trx->code }}">{{ \Illuminate\Support\Str::substr($trx->code, -8) }}</td>
                            <td>
                                <strong>{{ $trx->station_name }}</strong>
                                <span class="muted small">{{ $trx->ps_type_name }}</span>
                            </td>
                            <td>
                                @if ($trx->type === RentalTransactionType::Extension)
                                    <x-admin.badge tone="info">Perpanjangan</x-admin.badge>
                                @else
                                    <x-admin.badge>Rental baru</x-admin.badge>
                                @endif
                            </td>
                            <td class="num">{{ Format::minutes($trx->duration_minutes) }}</td>
                            <td class="num">{{ Format::rupiah($trx->total_amount) }}</td>
                            <td class="muted">{{ $paidPayment?->method->label() ?? '-' }}</td>
                            <td><x-admin.badge :tone="$trx->status->tone()">{{ $trx->status->label() }}</x-admin.badge></td>
                            <td class="muted">{{ $trx->created_at->translatedFormat('j M, H:i') }}</td>
                            <td class="num">
                                <button type="button" class="btn btn-quiet btn-sm" wire:click="openDetail({{ $trx->id }})">Detail</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="empty">
                                    {{ $anyFilter ? 'Tidak ada transaksi yang cocok dengan filter.' : 'Belum ada transaksi.' }}
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$transactions" />
    </section>

    @if ($detail)
        <x-admin.modal :title="'Transaksi '.\Illuminate\Support\Str::substr($detail->code, -8)" close="closeDetail" wide>
            <div class="detail-grid">
                <div>
                    <dl class="kv">
                        <dt>Kode lengkap</dt><dd class="mono">{{ $detail->code }}</dd>
                        <dt>Jenis</dt><dd>{{ $detail->type->label() }}</dd>
                        <dt>Status</dt>
                        <dd><x-admin.badge :tone="$detail->status->tone()">{{ $detail->status->label() }}</x-admin.badge></dd>
                        <dt>Station</dt>
                        <dd>{{ $detail->station_name }}
                            @if ($detail->station?->trashed()) <x-admin.badge>Station dihapus</x-admin.badge> @endif
                        </dd>
                        <dt>Tipe PlayStation</dt><dd>{{ $detail->ps_type_name }}</dd>
                        <dt>Tarif per jam</dt><dd>{{ Format::rupiah($detail->hourly_price) }}</dd>
                        <dt>Durasi</dt><dd>{{ Format::minutes($detail->duration_minutes) }}</dd>
                        <dt>Total</dt><dd><strong>{{ Format::rupiah($detail->total_amount) }}</strong></dd>
                        <dt>Member</dt>
                        <dd>
                            @if ($member)
                                <a href="{{ route('admin.members.show', $member) }}" wire:navigate>{{ $member->name }}</a>
                                <span class="muted small">{{ $member->member_code }}</span>
                            @else
                                -
                            @endif
                        </dd>
                        <dt>Dibuat oleh</dt><dd>{{ $creator?->name ?? '-' }}</dd>
                        <dt>Dibuat</dt><dd>{{ Format::dateTime($detail->created_at) }}</dd>
                        @if ($detail->status === RentalTransactionStatus::Pending)
                            <dt>Ditahan sampai</dt><dd>{{ Format::dateTime($detail->hold_expires_at) }}</dd>
                        @endif
                        <dt>Dibayar</dt><dd>{{ Format::dateTime($detail->paid_at) }}</dd>
                    </dl>

                    <h3 class="section-title">Pembayaran</h3>
                    @forelse ($detail->payments->sortByDesc('id') as $p)
                        <div class="activity-item" wire:key="tp-{{ $p->id }}">
                            <p class="activity-title">
                                {{ $p->method->label() }} | {{ Format::rupiah($p->amount) }}
                                <x-admin.badge :tone="$p->status->tone()">{{ $p->status->label() }}</x-admin.badge>
                                @if ($p->needs_review) <x-admin.badge tone="bad">Perlu ditinjau</x-admin.badge> @endif
                            </p>
                            @if ($p->cash_received !== null)
                                <p class="activity-detail">Diterima {{ Format::rupiah($p->cash_received) }}, kembalian {{ Format::rupiah($p->cash_change) }}</p>
                            @endif
                            <p class="activity-meta">
                                <a class="mono" href="{{ route('admin.payments', ['cari' => $p->order_id]) }}" wire:navigate>{{ $p->order_id }}</a>
                                @if ($p->paid_at) | Dibayar {{ Format::dateTime($p->paid_at) }} @endif
                            </p>
                        </div>
                    @empty
                        <div class="empty">Belum ada pembayaran untuk transaksi ini.</div>
                    @endforelse
                </div>

                <div>
                    <h3>Sesi bermain</h3>
                    @if ($session)
                        <dl class="kv section-gap">
                            <dt>Status</dt>
                            <dd><x-admin.badge :tone="$session->status->tone()">{{ $session->status->label() }}</x-admin.badge>
                                @if ($session->is_reward) <x-admin.badge tone="info">Reward</x-admin.badge> @endif
                            </dd>
                            <dt>Mulai</dt><dd>{{ Format::dateTime($session->started_at) }}</dd>
                            <dt>Jadwal selesai</dt><dd>{{ Format::dateTime($session->ends_at) }}</dd>
                            <dt>Selesai aktual</dt><dd>{{ Format::dateTime($session->ended_at) }}</dd>
                            <dt>Alasan selesai</dt><dd>{{ $session->end_reason?->label() ?? '-' }}</dd>
                            <dt>Total durasi</dt><dd>{{ Format::minutes($session->total_minutes) }}</dd>
                        </dl>

                        @if ($session->extensions->isNotEmpty())
                            <h3 class="section-title">Riwayat perpanjangan</h3>
                            <ul class="timeline">
                                @foreach ($session->extensions as $ext)
                                    <li wire:key="ext-{{ $ext->id }}">
                                        <p class="tl-title">+{{ Format::minutes($ext->minutes_added) }}</p>
                                        <p class="tl-meta">
                                            {{ $ext->previous_ends_at->translatedFormat('H:i') }} menjadi {{ $ext->new_ends_at->translatedFormat('H:i') }}
                                            | {{ $ext->created_at->translatedFormat('j M, H:i') }}
                                        </p>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @if ($siblings->isNotEmpty())
                            <h3 class="section-title">Transaksi lain pada sesi ini</h3>
                            @foreach ($siblings as $s)
                                <div class="activity-item" wire:key="sib-{{ $s->id }}">
                                    <p class="activity-title">{{ $s->type->label() }} | {{ Format::minutes($s->duration_minutes) }} | {{ Format::rupiah($s->total_amount) }}</p>
                                    <p class="activity-meta">
                                        <x-admin.badge :tone="$s->status->tone()">{{ $s->status->label() }}</x-admin.badge>
                                        <a class="mono" href="{{ route('admin.rental-transactions', ['cari' => $s->code]) }}" wire:navigate>{{ \Illuminate\Support\Str::substr($s->code, -8) }}</a>
                                    </p>
                                </div>
                            @endforeach
                        @endif
                    @else
                        <div class="empty">
                            {{ $detail->status === RentalTransactionStatus::Paid ? 'Pembayaran diterima tetapi sesi tidak berjalan. Periksa di halaman Pembayaran.' : 'Belum ada sesi karena transaksi belum lunas.' }}
                        </div>
                    @endif
                </div>
            </div>
        </x-admin.modal>
    @endif
</div>