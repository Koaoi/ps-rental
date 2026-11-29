@use('App\Support\Format')
@use('App\Enums\ComplaintStatus')

<div @if (! $detailId) wire:poll.15s.visible @endif>
    <div class="page-head">
        <div>
            <h1>Komplain</h1>
            <p class="muted">Keluhan pelanggan dari QR station. Pelanggan melihat statusnya lewat kode komplain.</p>
        </div>
    </div>

    <div class="grid-stats">
        <x-admin.stat label="Menunggu" :value="Format::number($stats['pending'])"
            :tone="$stats['pending'] > 0 ? 'warn' : null" hint="Belum ditangani" />
        <x-admin.stat label="Diproses" :value="Format::number($stats['processing'])" />
        <x-admin.stat label="Selesai hari ini" :value="Format::number($stats['resolved_today'])" />
        <x-admin.stat label="Rata-rata penyelesaian" :value="$stats['avg_minutes'] !== null ? Format::minutes($stats['avg_minutes']) : '-'"
            hint="Komplain selesai dalam 30 hari terakhir" />
    </div>

    <section class="card">
        <div class="toolbar">
            <input type="search" class="input toolbar-search" placeholder="Cari kode atau nama station"
                   wire:model.live.debounce.300ms="search" aria-label="Cari komplain">

            <select class="select" wire:model.live="statusFilter" aria-label="Filter status">
                <option value="">Semua status</option>
                <option value="open">Belum selesai</option>
                @foreach (ComplaintStatus::cases() as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </select>

            <select class="select" wire:model.live="categoryFilter" aria-label="Filter kategori">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->value }}">{{ $category->label() }}</option>
                @endforeach
            </select>

            <select class="select" wire:model.live="stationFilter" aria-label="Filter station">
                <option value="">Semua station</option>
                @foreach ($stations as $station)
                    <option value="{{ $station->id }}">{{ $station->name }}{{ $station->deleted_at ? ' (dihapus)' : '' }}</option>
                @endforeach
            </select>
        </div>

        <div class="toolbar">
            <x-admin.date-range />

            @if ($anyFilter)
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton wire:loading.delay wire:target="search,statusFilter,categoryFilter,stationFilter,dateFrom,dateTo,setRange,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>Kode</th>
                        <x-admin.sort-th field="station_name" label="Station" :sort="$sort" />
                        <x-admin.sort-th field="category" label="Kategori" :sort="$sort" />
                        <x-admin.sort-th field="status" label="Status" :sort="$sort" />
                        <x-admin.sort-th field="created_at" label="Dibuat" :sort="$sort" />
                        <th>Ditangani</th>
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($complaints as $complaint)
                        <tr wire:key="cmp-{{ $complaint->id }}">
                            <td class="mono">{{ $complaint->code }}</td>
                            <td><strong>{{ $complaint->station_name }}</strong></td>
                            <td>{{ $complaint->category->label() }}</td>
                            <td><x-admin.badge :tone="$complaint->status->tone()">{{ $complaint->status->label() }}</x-admin.badge></td>
                            <td class="muted" title="{{ $complaint->created_at->translatedFormat('j M Y, H:i') }}">
                                {{ $complaint->created_at->diffForHumans() }}
                            </td>
                            <td class="muted">{{ $complaint->handler?->name ?? '-' }}</td>
                            <td class="num">
                                <button type="button" class="btn btn-quiet btn-sm" wire:click="openDetail({{ $complaint->id }})">Detail</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty">
                                    {{ $anyFilter ? 'Tidak ada komplain yang cocok dengan filter.' : 'Belum ada komplain.' }}
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$complaints" />
    </section>

    @if ($detail)
        <x-admin.modal :title="'Komplain '.$detail->code" close="closeDetail" wide>
            <div class="detail-grid">
                <div>
                    <dl class="kv">
                        <dt>Station</dt><dd>{{ $detail->station_name }}</dd>
                        <dt>Kategori</dt><dd>{{ $detail->category->label() }}</dd>
                        <dt>Status</dt>
                        <dd><x-admin.badge :tone="$detail->status->tone()">{{ $detail->status->label() }}</x-admin.badge></dd>
                        <dt>Dibuat</dt><dd>{{ Format::dateTime($detail->created_at) }}</dd>
                        <dt>Diperbarui</dt><dd>{{ Format::dateTime($detail->updated_at) }}</dd>
                        <dt>Selesai</dt><dd>{{ Format::dateTime($detail->resolved_at) }}</dd>
                        <dt>Ditangani oleh</dt><dd>{{ $detail->handler?->name ?? '-' }}</dd>
                        <dt>Saat sesi berjalan</dt><dd>{{ $detail->rental_session_id ? 'Ya' : 'Tidak' }}</dd>
                    </dl>

                    <h3 class="section-title">Deskripsi pelanggan</h3>
                    <div class="note-box">
                        @if ($detail->description)
                            <p class="pre-wrap">{!! nl2br(e($detail->description)) !!}</p>
                        @else
                            <p class="muted">Pelanggan tidak menambahkan deskripsi.</p>
                        @endif
                    </div>
                </div>

                <div>
                    <h3>Riwayat status</h3>
                    <ul class="timeline">
                        @foreach ($detail->histories as $h)
                            <li wire:key="ch-{{ $h->id }}">
                                <p class="tl-title">{{ $h->to_status->label() }}</p>
                                <p class="tl-meta">
                                    {{ $h->created_at?->translatedFormat('j M, H:i') }} | {{ $h->user?->name ?? 'Pelanggan (QR)' }}
                                    @if ($h->note) | {{ $h->note }} @endif
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <div class="section-gap">
                <div class="field">
                    <label for="c-note">Catatan perubahan status (opsional)</label>
                    <input id="c-note" type="text" class="input @error('statusNote') is-invalid @enderror"
                           wire:model="statusNote" maxlength="255" placeholder="Contoh: Baterai stik diganti" autocomplete="off">
                    @error('statusNote')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="action-bar section-gap">
                    @foreach (ComplaintStatus::cases() as $status)
                        @continue($status === $detail->status)
                        <button type="button" class="btn {{ $status === ComplaintStatus::Resolved ? 'btn-primary' : '' }}"
                                wire:click="changeStatus('{{ $status->value }}')"
                                wire:loading.attr="disabled" wire:target="changeStatus">
                            {{ match ($status) {
                                ComplaintStatus::Processing => 'Tandai diproses',
                                ComplaintStatus::Resolved => 'Tandai selesai',
                                ComplaintStatus::Pending => 'Kembalikan ke menunggu',
                            } }}
                        </button>
                    @endforeach
                </div>
            </div>
        </x-admin.modal>
    @endif
</div>