@use('App\Support\Format')

<div>
    <div class="page-head">
        <div>
            <h1>Tipe PlayStation</h1>
            <p class="muted">Jenis konsol yang tersedia. Tipe tidak dihapus agar riwayat tetap utuh, cukup dinonaktifkan.</p>
        </div>
        <button type="button" class="btn btn-primary" wire:click="openCreate">Tambah tipe</button>
    </div>

    <section class="card">
        <div class="toolbar">
            <input type="search" class="input toolbar-search" placeholder="Cari nama tipe"
                   wire:model.live.debounce.300ms="search" aria-label="Cari tipe">
            @if ($search !== '')
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton :rows="4" wire:loading.delay wire:target="search,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <x-admin.sort-th field="name" label="Tipe" :sort="$sort" />
                        <th>Status</th>
                        <x-admin.sort-th field="stations_count" label="Jumlah station" :sort="$sort" align="right" />
                        <th class="num">Harga saat ini</th>
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($types as $type)
                        @php($price = $type->currentPrice())
                        <tr wire:key="type-{{ $type->id }}">
                            <td><strong>{{ $type->name }}</strong></td>
                            <td>
                                @if ($type->is_active)
                                    <x-admin.badge tone="ok">Aktif</x-admin.badge>
                                @else
                                    <x-admin.badge>Nonaktif</x-admin.badge>
                                @endif
                            </td>
                            <td class="num">{{ Format::number($type->stations_count) }}</td>
                            <td class="num">
                                @if ($price !== null)
                                    {{ Format::rupiah($price) }}
                                @else
                                    <span class="muted">Belum diatur</span>
                                @endif
                            </td>
                            <td class="num">
                                <div class="row-actions">
                                    <button type="button" class="btn btn-quiet btn-sm" wire:click="openEdit({{ $type->id }})">Ubah</button>
                                    <a class="btn btn-quiet btn-sm" href="{{ route('admin.rental-pricing', ['tipe' => $type->id]) }}" wire:navigate>Atur harga</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="empty">
                                    {{ $search !== '' ? 'Tidak ada tipe yang cocok.' : 'Belum ada tipe PlayStation.' }}
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$types" />
    </section>

    @if ($showForm)
        <x-admin.modal :title="$editingId ? 'Ubah tipe PlayStation' : 'Tambah tipe PlayStation'">
            <form wire:submit="save" class="form" novalidate>
                <div class="field">
                    <label for="t-name">Nama tipe</label>
                    <input id="t-name" type="text" class="input @error('name') is-invalid @enderror" wire:model="name"
                           maxlength="50" placeholder="Contoh: PS5" autocomplete="off">
                    @error('name')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <label class="check">
                    <input type="checkbox" wire:model.live="isActive"> Tipe aktif
                </label>

                @if ($editingId && ! $isActive)
                    <div class="alert alert-warn">
                        Selama nonaktif, {{ $editingStationCount }} station bertipe ini tidak dapat disewa dan tipe ini tidak muncul saat menambah station.
                        Sesi yang sedang berjalan tidak terpengaruh.
                    </div>
                @endif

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
</div>