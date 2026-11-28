@use('App\Support\Format')
@use('App\Enums\FoodOrderStatus')

<div @if (! $detailId) wire:poll.15s.visible @endif>
    <div class="page-head">
        <div>
            <h1>Pesanan</h1>
            <p class="muted">Pesanan makanan dan minuman dari pelanggan. Hanya pesanan yang sudah dibayar yang masuk antrean kasir.</p>
        </div>
    </div>

    <div class="grid-stats">
        <x-admin.stat label="Antrean" :value="Format::number($stats['queue'])" hint="Dibayar, diproses, atau siap" />
        <x-admin.stat label="Menunggu pembayaran" :value="Format::number($stats['awaiting'])" hint="Belum masuk antrean kasir" />
        <x-admin.stat label="Selesai hari ini" :value="Format::number($stats['completed_today'])" />
        <x-admin.stat label="Perlu ditinjau" :value="Format::number($stats['needs_review'])"
            :tone="$stats['needs_review'] > 0 ? 'warn' : null"
            :hint="$stats['needs_review'] > 0 ? 'Pembayaran butuh penanganan manual' : 'Tidak ada pembayaran bermasalah'" />
    </div>

    <section class="card">
        <div class="toolbar">
            <input type="search" class="input toolbar-search" placeholder="Cari kode atau nama station"
                   wire:model.live.debounce.300ms="search" aria-label="Cari pesanan">

            <select class="select" wire:model.live="statusFilter" aria-label="Filter status">
                <option value="">Semua status</option>
                @foreach (FoodOrderStatus::cases() as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </select>

            <select class="select" wire:model.live="stationFilter" aria-label="Filter station">
                <option value="">Semua station</option>
                @foreach ($stations as $station)
                    <option value="{{ $station->id }}">{{ $station->name }}{{ $station->deleted_at ? ' (dihapus)' : '' }}</option>
                @endforeach
            </select>

            <input type="date" class="input toolbar-date" wire:model.live="dateFilter" aria-label="Filter tanggal dibuat">

            @if ($search !== '' || $statusFilter !== '' || $stationFilter !== '' || $dateFilter !== '')
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton wire:loading.delay wire:target="search,statusFilter,stationFilter,dateFilter,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>Kode</th>
                        <x-admin.sort-th field="station_name" label="Station" :sort="$sort" />
                        <th class="num">Porsi</th>
                        <x-admin.sort-th field="total_amount" label="Total" :sort="$sort" align="right" />
                        <th>Status</th>
                        <x-admin.sort-th field="created_at" label="Dibuat" :sort="$sort" />
                        <x-admin.sort-th field="paid_at" label="Dibayar" :sort="$sort" />
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($orders as $order)
                        <tr wire:key="order-{{ $order->id }}">
                            <td class="mono">{{ $order->shortCode() }}</td>
                            <td><strong>{{ $order->station_name }}</strong></td>
                            <td class="num">{{ $order->item_count }}</td>
                            <td class="num">{{ Format::rupiah($order->total_amount) }}</td>
                            <td>
                                <x-admin.badge :tone="$order->status->tone()">{{ $order->status->label() }}</x-admin.badge>
                                @if ($order->payments->contains(fn ($p) => $p->needs_review))
                                    <x-admin.badge tone="warn">Perlu ditinjau</x-admin.badge>
                                @endif
                            </td>
                            <td class="muted">{{ $order->created_at->translatedFormat('j M, H:i') }}</td>
                            <td class="muted">{{ $order->paid_at?->translatedFormat('j M, H:i') ?? '-' }}</td>
                            <td class="num">
                                <button type="button" class="btn btn-quiet btn-sm" wire:click="openDetail({{ $order->id }})">Detail</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty">
                                    {{ ($search !== '' || $statusFilter !== '' || $stationFilter !== '' || $dateFilter !== '') ? 'Tidak ada pesanan yang cocok dengan filter.' : 'Belum ada pesanan.' }}
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$orders" />
    </section>

    @if ($detail)
        @php
            $latest = $detail->payments->sortByDesc('id')->first();
            $needsReview = $detail->payments->contains(fn ($p) => $p->needs_review);
            $next = [
                'paid' => ['processing' => 'Tandai diproses', 'ready' => 'Tandai siap', 'completed' => 'Tandai selesai'],
                'processing' => ['ready' => 'Tandai siap', 'completed' => 'Tandai selesai'],
                'ready' => ['completed' => 'Tandai selesai'],
            ][$detail->status->value] ?? [];
            $actionable = $detail->paid_at !== null && $next !== [];
        @endphp

        <x-admin.modal :title="'Pesanan '.$detail->shortCode()" close="closeDetail" wide>
            @if ($needsReview)
                <div class="alert alert-bad section-gap">
                    @foreach ($detail->payments->where('needs_review', true) as $p)
                        <p>{{ $p->review_note }}</p>
                    @endforeach
                </div>
            @endif

            <div class="detail-grid">
                <div>
                    <dl class="kv">
                        <dt>Station</dt><dd>{{ $detail->station_name }}</dd>
                        <dt>Status</dt>
                        <dd><x-admin.badge :tone="$detail->status->tone()">{{ $detail->status->label() }}</x-admin.badge></dd>
                        <dt>Dibuat</dt><dd>{{ $detail->created_at->translatedFormat('j M Y, H:i') }}</dd>
                        <dt>Dibayar</dt><dd>{{ $detail->paid_at?->translatedFormat('j M Y, H:i') ?? '-' }}</dd>
                        @if ($detail->completed_at)
                            <dt>Selesai</dt><dd>{{ $detail->completed_at->translatedFormat('j M Y, H:i') }}</dd>
                        @endif
                        @if ($detail->cancelled_at)
                            <dt>Dibatalkan</dt><dd>{{ $detail->cancelled_at->translatedFormat('j M Y, H:i') }}</dd>
                            <dt>Alasan</dt><dd>{{ $detail->cancel_reason ?? '-' }}</dd>
                        @endif
                        @if ($detail->status === FoodOrderStatus::AwaitingPayment)
                            <dt>Batas bayar</dt><dd>{{ $detail->expires_at->translatedFormat('H:i') }}</dd>
                        @endif
                        <dt>Ditangani</dt><dd>{{ $detail->handler?->name ?? '-' }}</dd>
                        <dt>Catatan</dt><dd>{{ $detail->note ?: '-' }}</dd>
                    </dl>

                    <div class="table-wrap section-gap">
                        <table class="table items-table">
                            <thead>
                            <tr>
                                <th>Item</th>
                                <th class="num">Harga</th>
                                <th class="num">Jumlah</th>
                                <th class="num">Subtotal</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($detail->items as $item)
                                <tr wire:key="item-{{ $item->id }}">
                                    <td>{{ $item->product_name }}</td>
                                    <td class="num">{{ Format::rupiah($item->unit_price) }}</td>
                                    <td class="num">{{ $item->quantity }}</td>
                                    <td class="num">{{ Format::rupiah($item->subtotal) }}</td>
                                </tr>
                            @endforeach
                            <tr class="total-row">
                                <td colspan="3">Total</td>
                                <td class="num">{{ Format::rupiah($detail->total_amount) }}</td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div>
                    <h3>Pembayaran</h3>
                    @forelse ($detail->payments->sortByDesc('id') as $p)
                        <div class="activity-item" wire:key="pay-{{ $p->id }}">
                            <p class="activity-title">
                                {{ $p->method->value === 'cash' ? 'Tunai' : 'QRIS' }} | {{ Format::rupiah($p->amount) }}
                                <x-admin.badge :tone="$p->status->tone()">{{ $p->status->label() }}</x-admin.badge>
                            </p>
                            <p class="activity-meta mono">{{ $p->order_id }}</p>
                            @if ($p->paid_at)
                                <p class="activity-meta">Dibayar {{ $p->paid_at->translatedFormat('j M Y, H:i') }}</p>
                            @endif
                        </div>
                    @empty
                        <div class="empty">Belum ada pembayaran.</div>
                    @endforelse

                    <h3 class="section-gap">Riwayat status</h3>
                    <ul class="timeline">
                        @foreach ($detail->histories as $h)
                            <li wire:key="hist-{{ $h->id }}">
                                <p class="tl-title">{{ $h->to_status->label() }}</p>
                                <p class="tl-meta">
                                    {{ $h->created_at?->translatedFormat('j M, H:i') }} | {{ $h->user?->name ?? 'Sistem' }}
                                    @if ($h->note) | {{ $h->note }} @endif
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="section-gap">
                @if ($actionable && $showCancel)
                    <div class="alert alert-warn">
                        Pesanan ini sudah dibayar. Pembatalan akan menandai pembayarannya untuk refund manual.
                    </div>
                    <div class="field section-gap">
                        <label for="o-cancel">Alasan pembatalan (wajib)</label>
                        <textarea id="o-cancel" class="textarea @error('cancelNote') is-invalid @enderror" rows="2"
                                  wire:model="cancelNote" maxlength="255" placeholder="Contoh: Bahan habis"></textarea>
                        @error('cancelNote')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="dialog-actions">
                        <button type="button" class="btn" wire:click="closeCancel">Kembali</button>
                        <button type="button" class="btn btn-danger"
                                x-on:click="$store.confirm.ask({
                                    title: 'Batalkan pesanan',
                                    message: @js('Pesanan '.$detail->shortCode().' dari '.$detail->station_name.' akan dibatalkan dan pembayarannya ditandai untuk refund manual.'),
                                    confirmLabel: 'Batalkan pesanan',
                                    danger: true,
                                    onConfirm: () => $wire.confirmCancel()
                                })">Batalkan pesanan</button>
                    </div>
                @elseif ($actionable)
                    <div class="action-bar">
                        @foreach ($next as $target => $label)
                            <button type="button" class="btn {{ $loop->first ? 'btn-primary' : '' }}"
                                    wire:click="changeStatus('{{ $target }}')" wire:loading.attr="disabled" wire:target="changeStatus">{{ $label }}</button>
                        @endforeach
                        <button type="button" class="btn text-bad" wire:click="openCancel">Batalkan pesanan</button>
                    </div>
                @elseif ($detail->status === FoodOrderStatus::AwaitingPayment)
                    <p class="muted">Menunggu pembayaran pelanggan. Pesanan akan kedaluwarsa otomatis bila tidak dibayar sampai {{ $detail->expires_at->translatedFormat('H:i') }}.</p>
                @else
                    <p class="muted">Pesanan berstatus {{ $detail->status->label() }} dan tidak dapat diubah lagi.</p>
                @endif
            </div>
        </x-admin.modal>
    @endif
</div>