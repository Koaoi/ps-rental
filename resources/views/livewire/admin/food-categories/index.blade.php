@use('App\Support\Format')

<div>
    <div class="page-head">
        <div>
            <h1>Kategori Makanan</h1>
            <p class="muted">Pengelompokan menu yang tampil di halaman pelanggan, diurutkan menurut nomor urut.</p>
        </div>
        <button type="button" class="btn btn-primary" wire:click="openCreate">Tambah kategori</button>
    </div>

    <section class="card">
        <div class="toolbar">
            <input type="search" class="input toolbar-search" placeholder="Cari nama kategori"
                   wire:model.live.debounce.300ms="search" aria-label="Cari kategori">

            <select class="select" wire:model.live="statusFilter" aria-label="Filter status">
                <option value="">Semua status</option>
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
            </select>

            @if ($search !== '' || $statusFilter !== '')
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton :rows="4" wire:loading.delay wire:target="search,statusFilter,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <x-admin.sort-th field="sort_order" label="Urutan" :sort="$sort" align="right" />
                        <x-admin.sort-th field="name" label="Kategori" :sort="$sort" />
                        <th>Status</th>
                        <x-admin.sort-th field="products_count" label="Produk" :sort="$sort" align="right" />
                        <x-admin.sort-th field="created_at" label="Dibuat" :sort="$sort" />
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($categories as $category)
                        <tr wire:key="cat-{{ $category->id }}">
                            <td class="num muted">{{ $category->sort_order }}</td>
                            <td><strong>{{ $category->name }}</strong></td>
                            <td>
                                @if ($category->is_active)
                                    <x-admin.badge tone="ok">Aktif</x-admin.badge>
                                @else
                                    <x-admin.badge>Nonaktif</x-admin.badge>
                                @endif
                            </td>
                            <td class="num">{{ Format::number($category->products_count) }}</td>
                            <td class="muted">{{ $category->created_at->translatedFormat('j M Y') }}</td>
                            <td class="num">
                                <div class="row-actions">
                                    <button type="button" class="btn btn-quiet btn-sm" wire:click="openEdit({{ $category->id }})">Ubah</button>
                                    <button type="button" class="btn btn-quiet btn-sm {{ $category->is_active ? 'text-bad' : '' }}"
                                            x-on:click="$store.confirm.ask({
                                                title: @js($category->is_active ? 'Nonaktifkan kategori' : 'Aktifkan kategori'),
                                                message: @js($category->is_active
                                                    ? 'Seluruh produk di kategori '.$category->name.' tidak akan tampil di menu pelanggan dan tidak bisa dipesan.'
                                                    : 'Produk di kategori '.$category->name.' akan tampil kembali di menu pelanggan.'),
                                                confirmLabel: @js($category->is_active ? 'Nonaktifkan' : 'Aktifkan'),
                                                danger: {{ $category->is_active ? 'true' : 'false' }},
                                                onConfirm: () => $wire.toggleActive({{ $category->id }})
                                            })">{{ $category->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    @if ($category->products_count === 0)
                                        <button type="button" class="btn btn-quiet btn-sm text-bad"
                                                x-on:click="$store.confirm.ask({
                                                    title: 'Hapus kategori',
                                                    message: @js('Kategori '.$category->name.' akan dihapus permanen.'),
                                                    confirmLabel: 'Hapus',
                                                    danger: true,
                                                    onConfirm: () => $wire.delete({{ $category->id }})
                                                })">Hapus</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty">
                                    {{ ($search !== '' || $statusFilter !== '') ? 'Tidak ada kategori yang cocok dengan filter.' : 'Belum ada kategori. Klik "Tambah kategori" untuk memulai.' }}
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$categories" />
    </section>

    @if ($showForm)
        <x-admin.modal :title="$editingId ? 'Ubah kategori' : 'Tambah kategori'">
            <form wire:submit="save" class="form" novalidate>
                <div class="field">
                    <label for="c-name">Nama kategori</label>
                    <input id="c-name" type="text" class="input @error('name') is-invalid @enderror" wire:model="name"
                           maxlength="80" placeholder="Contoh: Minuman" autocomplete="off">
                    @error('name')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="c-order">Nomor urut</label>
                    <input id="c-order" type="number" inputmode="numeric" min="0" max="9999" step="1"
                           class="input @error('sortOrder') is-invalid @enderror" wire:model="sortOrder">
                    <p class="field-hint">Angka lebih kecil tampil lebih dulu di menu pelanggan.</p>
                    @error('sortOrder')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <label class="check">
                    <input type="checkbox" wire:model.live="isActive"> Kategori aktif
                </label>

                @if ($editingId && ! $isActive && $editingProducts > 0)
                    <div class="alert alert-warn">
                        {{ $editingProducts }} produk di kategori ini tidak akan tampil di menu pelanggan dan tidak bisa dipesan selama kategori nonaktif.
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