@use('App\Support\Format')
@use('App\Enums\StationStatus')

<div>
    <div class="page-head">
        <div>
            <h1>Station</h1>
            <p class="muted">Kelola unit PlayStation, harga khusus, dan QR Code pelanggan.</p>
        </div>
        <button type="button" class="btn btn-primary" wire:click="openCreate">Tambah station</button>
    </div>

    <section class="card">
        <div class="toolbar">
            <input type="search" class="input toolbar-search" placeholder="Cari nama station"
                   wire:model.live.debounce.300ms="search" aria-label="Cari station">

            <select class="select" wire:model.live="statusFilter" aria-label="Filter status">
                <option value="">Semua status</option>
                <option value="available">Tersedia</option>
                <option value="occupied">Dipakai</option>
                <option value="maintenance">Perawatan</option>
            </select>

            <select class="select" wire:model.live="typeFilter" aria-label="Filter tipe">
                <option value="">Semua tipe</option>
                @foreach ($allTypes as $type)
                    <option value="{{ $type->id }}">{{ $type->name }}</option>
                @endforeach
            </select>

            @if ($search !== '' || $statusFilter !== '' || $typeFilter !== '')
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton wire:loading.delay wire:target="search,statusFilter,typeFilter,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <x-admin.sort-th field="name" label="Station" :sort="$sort" />
                        <x-admin.sort-th field="type" label="Tipe" :sort="$sort" />
                        <x-admin.sort-th field="status" label="Status" :sort="$sort" />
                        <th class="num">Harga per jam</th>
                        <x-admin.sort-th field="created_at" label="Dibuat" :sort="$sort" />
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($stations as $st)
                        @php($price = $st->hourlyPrice())
                        <tr wire:key="station-{{ $st->id }}">
                            <td><strong>{{ $st->name }}</strong></td>
                            <td class="muted">{{ $st->type->name }}</td>
                            <td>
                                @if ($st->activeSession)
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
                                @if ($price !== null)
                                    {{ Format::rupiah($price) }}
                                    @if ($st->hourly_price_override !== null)
                                        <span class="muted small">(khusus)</span>
                                    @endif
                                @else
                                    <span class="muted">Belum diatur</span>
                                @endif
                            </td>
                            <td class="muted">{{ $st->created_at->translatedFormat('j M Y') }}</td>
                            <td class="num">
                                <div class="row-actions">
                                    <button type="button" class="btn btn-quiet btn-sm" wire:click="openEdit({{ $st->id }})">Ubah</button>
                                    <button type="button" class="btn btn-quiet btn-sm" wire:click="showQr({{ $st->id }})">QR</button>
                                    <button type="button" class="btn btn-quiet btn-sm text-bad"
                                            x-on:click="$store.confirm.ask({
                                                title: 'Hapus station',
                                                message: @js('Station '.$st->name.' akan dihapus dan QR Code-nya dinonaktifkan. Riwayat transaksi tetap tersimpan.'),
                                                confirmLabel: 'Hapus',
                                                danger: true,
                                                onConfirm: () => $wire.delete({{ $st->id }})
                                            })">Hapus</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty">
                                    @if ($search !== '' || $statusFilter !== '' || $typeFilter !== '')
                                        Tidak ada station yang cocok dengan filter.
                                    @else
                                        Belum ada station. Klik "Tambah station" untuk memulai.
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$stations" />
    </section>

    {{-- Modal tambah/ubah --}}
    @if ($showForm)
        <x-admin.modal :title="$editingId ? 'Ubah station' : 'Tambah station'">
            <form wire:submit="save" class="form" novalidate>
                @error('station')
                    <div class="alert alert-bad">{{ $message }}</div>
                @enderror

                @if ($editingLocked)
                    <div class="alert alert-warn">
                        Station sedang dipakai atau ditahan untuk pembayaran. Status dan jenis PlayStation tidak dapat diubah sekarang.
                    </div>
                @endif

                <div class="field">
                    <label for="f-name">Nama station</label>
                    <input id="f-name" type="text" class="input @error('name') is-invalid @enderror" wire:model="name"
                           maxlength="80" placeholder="Contoh: PS5 Station 03" autocomplete="off">
                    @error('name')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="f-type">Jenis PlayStation</label>
                    <select id="f-type" class="select @error('playstationTypeId') is-invalid @enderror"
                            wire:model="playstationTypeId" @disabled($editingLocked)>
                        <option value="">Pilih jenis</option>
                        @foreach ($typeOptions as $type)
                            <option value="{{ $type->id }}">{{ $type->name }}</option>
                        @endforeach
                    </select>
                    @error('playstationTypeId')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="f-price">Harga khusus per jam (opsional)</label>
                    <input id="f-price" type="number" inputmode="numeric" min="1" step="1"
                           class="input @error('priceOverride') is-invalid @enderror" wire:model="priceOverride" placeholder="Kosongkan untuk memakai harga tipe">
                    <p class="field-hint">Jika diisi, harga ini menggantikan harga tipe PlayStation hanya untuk station ini.</p>
                    @error('priceOverride')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="f-status">Status</label>
                    <select id="f-status" class="select" wire:model="formStatus" @disabled($editingLocked)>
                        <option value="available">Tersedia</option>
                        <option value="maintenance">Perawatan</option>
                    </select>
                    <p class="field-hint">Status "Dipakai" diatur otomatis oleh sistem saat ada sesi berjalan.</p>
                </div>

                <div class="dialog-actions">
                    <button type="button" class="btn" wire:click="closeForm">Batal</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">
                        <span wire:loading.remove wire:target="save">Simpan</span>
                        <span wire:loading wire:target="save">Menyimpan...</span>
                    </button>
                </div>
            </form>
        </x-admin.modal>
    @endif

    {{-- Modal QR --}}
    @if ($qr)
        <x-admin.modal :title="'QR Code '.$qr['name']" close="closeQr" wide>
            <div class="qr-layout"
                 x-data="{
                    copied: false,
                    url: @js($qr['url']),
                    file: @js($qr['file']),
                    async copy() {
                        try {
                            await navigator.clipboard.writeText(this.url);
                            this.copied = true;
                            setTimeout(() => this.copied = false, 2000);
                        } catch (e) {
                            this.$refs.url.select();
                        }
                    },
                    download() {
                        const el = this.$root.querySelector('.qr-svg svg');
                        if (!el) return;
                        const blob = new Blob([el.outerHTML], { type: 'image/svg+xml' });
                        const a = document.createElement('a');
                        a.href = URL.createObjectURL(blob);
                        a.download = this.file;
                        a.click();
                        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
                    },
                 }">
                <div class="qr-card print-area">
                    <p class="qr-title">{{ $qr['name'] }}</p>
                    <div class="qr-svg">{!! $qr['svg'] !!}</div>
                    <p class="qr-caption">Pindai untuk melihat sisa waktu, mengirim komplain, atau memesan makanan dan minuman.</p>
                </div>

                <div class="qr-side">
                    <div class="field">
                        <label for="qr-url">Tautan QR</label>
                        <input id="qr-url" x-ref="url" type="text" class="input" readonly value="{{ $qr['url'] }}" x-on:focus="$el.select()">
                        <p class="field-hint">Alamat dasar mengikuti APP_URL ({{ config('app.url') }}). Pastikan alamat ini bisa dibuka dari HP pelanggan sebelum QR dicetak.</p>
                    </div>

                    <div class="qr-buttons">
                        <button type="button" class="btn btn-sm" x-on:click="copy()" x-text="copied ? 'Tersalin' : 'Salin tautan'"></button>
                        <button type="button" class="btn btn-sm" x-on:click="window.print()">Cetak</button>
                        <button type="button" class="btn btn-sm" x-on:click="download()">Unduh SVG</button>
                    </div>

                    <div class="alert alert-warn">
                        Membuat ulang QR membatalkan QR yang sudah dicetak. Pelanggan yang memindai QR lama akan melihat "QR tidak berlaku".
                    </div>

                    <button type="button" class="btn btn-danger btn-sm"
                            x-on:click="$store.confirm.ask({
                                title: 'Buat ulang QR Code',
                                message: @js('QR lama untuk '.$qr['name'].' akan langsung tidak berlaku. Cetak ulang QR baru setelah ini.'),
                                confirmLabel: 'Buat ulang',
                                danger: true,
                                onConfirm: () => $wire.regenerateQr({{ $qr['id'] }})
                            })">Buat ulang QR</button>
                </div>
            </div>
        </x-admin.modal>
    @endif
</div>