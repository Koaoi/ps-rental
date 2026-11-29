@use('App\Support\Format')
@use('App\Enums\PaymentStatus')
@use('App\Models\FoodOrder')
@use('App\Models\RentalTransaction')

<div @if (! $detailId) wire:poll.15s.visible @endif>
    <div class="page-head">
        <div>
            <h1>Pembayaran</h1>
            <p class="muted">Seluruh pembayaran rental dan pesanan makanan. Tanggal yang dipakai adalah tanggal pembayaran dibuat.</p>
        </div>
    </div>

    <div class="grid-stats">
        <x-admin.stat label="Total lunas" :value="Format::rupiah($stats['paid_sum'])"
            :hint="Format::number($stats['paid_count']).' pembayaran'" />
        <x-admin.stat label="Tunai" :value="Format::rupiah($stats['cash'])" hint="Pembayaran lunas sesuai filter" />
        <x-admin.stat label="QRIS" :value="Format::rupiah($stats['qris'])" hint="Pembayaran lunas sesuai filter" />
        <x-admin.stat label="Perlu ditinjau" :value="Format::number($stats['needs_review'])"
            :tone="$stats['needs_review'] > 0 ? 'warn' : null"
            :hint="$stats['needs_review'] > 0 ? 'Semua pembayaran, tidak terpengaruh filter' : 'Tidak ada pembayaran bermasalah'" />
    </div>

    <section class="card">
        <div class="toolbar">
            <input type="search" class="input toolbar-search" placeholder="Cari order ID atau kode transaksi"
                   wire:model.live.debounce.300ms="search" aria-label="Cari pembayaran">

            <select class="select" wire:model.live="statusFilter" aria-label="Filter status">
                <option value="">Semua status</option>
                @foreach (PaymentStatus::cases() as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </select>

            <select class="select" wire:model.live="methodFilter" aria-label="Filter metode">
                <option value="">Semua metode</option>
                <option value="cash">Tunai</option>
                <option value="qris">QRIS</option>
            </select>

            <select class="select" wire:model.live="kindFilter" aria-label="Filter jenis">
                <option value="">Rental dan F&amp;B</option>
                <option value="rental">Rental</option>
                <option value="food">Pesanan F&amp;B</option>
            </select>

            <select class="select" wire:model.live="reviewFilter" aria-label="Filter peninjauan">
                <option value="">Semua peninjauan</option>
                <option value="review">Perlu ditinjau</option>
                <option value="resolved">Sudah ditinjau</option>
            </select>
        </div>

        <div class="toolbar">
            <x-admin.date-range />

            @if ($anyFilter)
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton wire:loading.delay wire:target="search,statusFilter,methodFilter,kindFilter,reviewFilter,dateFrom,dateTo,setRange,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Untuk</th>
                        <th>Metode</th>
                        <x-admin.sort-th field="amount" label="Jumlah" :sort="$sort" align="right" />
                        <x-admin.sort-th field="status" label="Status" :sort="$sort" />
                        <x-admin.sort-th field="created_at" label="Dibuat" :sort="$sort" />
                        <x-admin.sort-th field="paid_at" label="Dibayar" :sort="$sort" />
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($payments as $p)
                        @php($target = $p->payable)
                        <tr wire:key="pay-{{ $p->id }}">
                            <td class="mono" title="{{ $p->order_id }}">{{ \Illuminate\Support\Str::substr($p->order_id, -10) }}</td>
                            <td>
                                @if ($target instanceof RentalTransaction)
                                    <x-admin.badge>Rental</x-admin.badge>
                                @elseif ($target instanceof FoodOrder)
                                    <x-admin.badge tone="info">F&amp;B</x-admin.badge>
                                @endif
                                <strong>{{ $target?->station_name ?? '-' }}</strong>
                            </td>
                            <td class="muted">{{ $p->method->label() }}</td>
                            <td class="num">{{ Format::rupiah($p->amount) }}</td>
                            <td>
                                <x-admin.badge :tone="$p->status->tone()">{{ $p->status->label() }}</x-admin.badge>
                                @if ($p->needs_review)
                                    <x-admin.badge tone="bad">Perlu ditinjau</x-admin.badge>
                                @elseif ($p->reviewed_at)
                                    <x-admin.badge tone="info">Ditinjau</x-admin.badge>
                                @endif
                            </td>
                            <td class="muted">{{ $p->created_at->translatedFormat('j M, H:i') }}</td>
                            <td class="muted">{{ $p->paid_at?->translatedFormat('j M, H:i') ?? '-' }}</td>
                            <td class="num">
                                <button type="button" class="btn btn-quiet btn-sm" wire:click="openDetail({{ $p->id }})">Detail</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty">
                                    {{ $anyFilter ? 'Tidak ada pembayaran yang cocok dengan filter.' : 'Belum ada pembayaran.' }}
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$payments" />
    </section>

    @if ($detail)
        @php($target = $detail->payable)
        <x-admin.modal title="Detail pembayaran" close="closeDetail" wide>
            @if ($detail->needs_review)
                <div class="alert alert-bad">{{ $detail->review_note }}</div>
            @endif

            <div class="detail-grid section-gap">
                <div>
                    <dl class="kv">
                        <dt>Order ID</dt><dd class="mono">{{ $detail->order_id }}</dd>
                        <dt>Metode</dt><dd>{{ $detail->method->label() }}</dd>
                        <dt>Status</dt>
                        <dd><x-admin.badge :tone="$detail->status->tone()">{{ $detail->status->label() }}</x-admin.badge></dd>
                        <dt>Jumlah</dt><dd><strong>{{ Format::rupiah($detail->amount) }}</strong></dd>
                        @if ($detail->cash_received !== null)
                            <dt>Uang diterima</dt><dd>{{ Format::rupiah($detail->cash_received) }}</dd>
                            <dt>Kembalian</dt><dd>{{ Format::rupiah($detail->cash_change) }}</dd>
                        @endif
                        <dt>Dibuat</dt><dd>{{ Format::dateTime($detail->created_at) }}</dd>
                        <dt>Dibayar</dt><dd>{{ Format::dateTime($detail->paid_at) }}</dd>
                    </dl>

                    @if ($detail->method->value === 'qris')
                        <h3 class="section-title">Data Midtrans</h3>
                        <dl class="kv">
                            <dt>Status Midtrans</dt><dd>{{ $detail->provider_status ?? '-' }}</dd>
                            <dt>ID transaksi</dt><dd class="mono">{{ $detail->provider_transaction_id ?? '-' }}</dd>
                            <dt>Batas bayar</dt><dd>{{ Format::dateTime($detail->expires_at) }}</dd>
                            <dt>Terakhir dicek</dt><dd>{{ Format::dateTime($detail->last_checked_at) }}</dd>
                        </dl>

                        @if ($detail->status === PaymentStatus::Pending)
                            <div class="section-gap">
                                <button type="button" class="btn btn-sm" wire:click="checkProvider"
                                        wire:loading.attr="disabled" wire:target="checkProvider">
                                    <span wire:loading.remove wire:target="checkProvider">Cek status ke Midtrans</span>
                                    <span wire:loading wire:target="checkProvider">Memeriksa...</span>
                                </button>
                            </div>
                        @endif
                    @endif
                </div>

                <div>
                    <h3>Terkait dengan</h3>
                    @if ($target)
                        <dl class="kv section-gap">
                            <dt>Jenis</dt>
                            <dd>
                                @if ($target instanceof RentalTransaction)
                                    {{ $target->type->label() }} ({{ Format::minutes($target->duration_minutes) }})
                                @else
                                    Pesanan makanan dan minuman
                                @endif
                            </dd>
                            <dt>Station</dt><dd>{{ $target->station_name }}</dd>
                            <dt>Kode</dt>
                            <dd>
                                @if ($target instanceof RentalTransaction)
                                    <a class="mono" href="{{ route('admin.rental-transactions', ['cari' => $target->code]) }}" wire:navigate>{{ $target->code }}</a>
                                @else
                                    <a class="mono" href="{{ route('admin.orders', ['cari' => $target->code]) }}" wire:navigate>{{ $target->code }}</a>
                                @endif
                            </dd>
                            <dt>Status</dt>
                            <dd><x-admin.badge :tone="$target->status->tone()">{{ $target->status->label() }}</x-admin.badge></dd>
                        </dl>
                    @else
                        <div class="empty">Data terkait tidak ditemukan.</div>
                    @endif

                    @if ($detail->reviewed_at)
                        <h3 class="section-title">Hasil peninjauan</h3>
                        <div class="note-box">
                            <p><strong>{{ \App\Enums\PaymentReviewOutcome::tryFrom((string) $detail->review_outcome)?->label() ?? $detail->review_outcome }}</strong></p>
                            <p class="pre-wrap">{{ $detail->review_resolution }}</p>
                            <p class="muted small">{{ $detail->reviewer?->name ?? 'Admin' }} | {{ Format::dateTime($detail->reviewed_at) }}</p>
                        </div>
                    @endif
                </div>
            </div>

            @if ($detail->needs_review)
                <div class="section-gap">
                    @if ($showResolve)
                        <div class="form">
                            <div class="alert alert-warn">
                                Menandai selesai hanya mencatat penanganan. Uang dan status pembayaran tidak berubah, dan refund dilakukan manual di luar sistem.
                            </div>

                            <div class="field">
                                <label for="rv-outcome">Hasil penanganan</label>
                                <select id="rv-outcome" class="select @error('resolveOutcome') is-invalid @enderror" wire:model="resolveOutcome">
                                    @foreach ($outcomes as $outcome)
                                        <option value="{{ $outcome->value }}">{{ $outcome->label() }}</option>
                                    @endforeach
                                </select>
                                @error('resolveOutcome')<p class="field-error">{{ $message }}</p>@enderror
                            </div>

                            <div class="field">
                                <label for="rv-note">Catatan (wajib)</label>
                                <textarea id="rv-note" class="textarea @error('resolveNote') is-invalid @enderror" rows="2"
                                          wire:model="resolveNote" maxlength="255"
                                          placeholder="Contoh: Dikembalikan tunai Rp 30.000 oleh Kasir 1"></textarea>
                                @error('resolveNote')<p class="field-error">{{ $message }}</p>@enderror
                            </div>

                            <div class="dialog-actions">
                                <button type="button" class="btn" wire:click="closeResolve">Kembali</button>
                                <button type="button" class="btn btn-primary"
                                        x-on:click="$store.confirm.ask({
                                            title: 'Selesaikan peninjauan',
                                            message: 'Pembayaran ini akan ditandai sudah ditangani. Pastikan penanganannya benar-benar sudah dilakukan.',
                                            confirmLabel: 'Tandai selesai',
                                            onConfirm: () => $wire.confirmResolve()
                                        })">Tandai selesai</button>
                            </div>
                        </div>
                    @else
                        <button type="button" class="btn btn-primary" wire:click="openResolve">Selesaikan peninjauan</button>
                    @endif
                </div>
            @endif
        </x-admin.modal>
    @endif
</div>