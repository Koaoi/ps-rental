@use('App\Support\Format')

<div>
    <div class="page-head">
        <div>
            <h1>Produk Makanan</h1>
            <p class="muted">Menu makanan dan minuman yang bisa dipesan pelanggan lewat QR station.</p>
        </div>
        <button type="button" class="btn btn-primary" wire:click="openCreate">Tambah produk</button>
    </div>

    <section class="card">
        <div class="toolbar">
            <input type="search" class="input toolbar-search" placeholder="Cari nama produk"
                   wire:model.live.debounce.300ms="search" aria-label="Cari produk">

            <select class="select" wire:model.live="categoryFilter" aria-label="Filter kategori">
                <option value="">Semua kategori</option>
                @foreach ($allCategories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>

            <select class="select" wire:model.live="availabilityFilter" aria-label="Filter ketersediaan">
                <option value="">Semua ketersediaan</option>
                <option value="available">Tersedia</option>
                <option value="sold_out">Habis</option>
            </select>

            @if ($search !== '' || $categoryFilter !== '' || $availabilityFilter !== '')
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton wire:loading.delay wire:target="search,categoryFilter,availabilityFilter,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>Foto</th>
                        <x-admin.sort-th field="name" label="Produk" :sort="$sort" />
                        <x-admin.sort-th field="category" label="Kategori" :sort="$sort" />
                        <x-admin.sort-th field="price" label="Harga" :sort="$sort" align="right" />
                        <th>Ketersediaan</th>
                        <x-admin.sort-th field="sort_order" label="Urutan" :sort="$sort" align="right" />
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($products as $product)
                        <tr wire:key="product-{{ $product->id }}">
                            <td>
                                @if ($product->photo_path)
                                    <img class="thumb" src="{{ asset('storage/'.$product->photo_path) }}" alt="{{ $product->name }}" loading="lazy">
                                @else
                                    <span class="thumb thumb-empty" aria-hidden="true">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span>
                                @endif
                            </td>
                            <td>
                                <strong>{{ $product->name }}</strong>
                                @if ($product->description)
                                    <p class="muted small">{{ \Illuminate\Support\Str::limit($product->description, 70) }}</p>
                                @endif
                            </td>
                            <td class="muted">
                                {{ $product->category->name }}
                                @unless ($product->category->is_active)
                                    <x-admin.badge>Kategori nonaktif</x-admin.badge>
                                @endunless
                            </td>
                            <td class="num">{{ Format::rupiah($product->price) }}</td>
                            <td>
                                <button type="button" class="badge {{ $product->is_available ? 'badge-ok' : 'badge-bad' }}"
                                        wire:click="toggleAvailable({{ $product->id }})"
                                        title="Klik untuk mengubah ketersediaan">
                                    {{ $product->is_available ? 'Tersedia' : 'Habis' }}
                                </button>
                            </td>
                            <td class="num muted">{{ $product->sort_order }}</td>
                            <td class="num">
                                <div class="row-actions">
                                    <button type="button" class="btn btn-quiet btn-sm" wire:click="openEdit({{ $product->id }})">Ubah</button>
                                    <button type="button" class="btn btn-quiet btn-sm text-bad"
                                            x-on:click="$store.confirm.ask({
                                                title: 'Hapus produk',
                                                message: @js($product->name.' akan dihapus dari menu. Riwayat pesanan yang sudah ada tetap tersimpan.'),
                                                confirmLabel: 'Hapus',
                                                danger: true,
                                                onConfirm: () => $wire.delete({{ $product->id }})
                                            })">Hapus</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty">
                                    {{ ($search !== '' || $categoryFilter !== '' || $availabilityFilter !== '') ? 'Tidak ada produk yang cocok dengan filter.' : 'Belum ada produk. Klik "Tambah produk" untuk memulai.' }}
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$products" />
    </section>

    @if ($showForm)
        <x-admin.modal :title="$editingId ? 'Ubah produk' : 'Tambah produk'">
            <form wire:submit="save" class="form" novalidate>
                <div class="field">
                    <label for="pr-cat">Kategori</label>
                    <select id="pr-cat" class="select @error('categoryId') is-invalid @enderror" wire:model="categoryId">
                        <option value="">Pilih kategori</option>
                        @foreach ($categoryOptions as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}{{ $category->is_active ? '' : ' (nonaktif)' }}</option>
                        @endforeach
                    </select>
                    @error('categoryId')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="pr-name">Nama produk</label>
                    <input id="pr-name" type="text" class="input @error('name') is-invalid @enderror" wire:model="name"
                           maxlength="120" placeholder="Contoh: Nasi Goreng" autocomplete="off">
                    @error('name')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="pr-desc">Deskripsi (opsional)</label>
                    <textarea id="pr-desc" class="textarea @error('description') is-invalid @enderror" wire:model="description"
                              maxlength="500" rows="3"></textarea>
                    @error('description')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="pr-price">Harga (rupiah)</label>
                    <input id="pr-price" type="number" inputmode="numeric" min="1" step="1"
                           class="input @error('price') is-invalid @enderror" wire:model="price" placeholder="Contoh: 15000">
                    @error('price')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="pr-order">Nomor urut dalam kategori</label>
                    <input id="pr-order" type="number" inputmode="numeric" min="0" max="9999" step="1"
                           class="input @error('sortOrder') is-invalid @enderror" wire:model="sortOrder">
                    @error('sortOrder')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="pr-photo">Foto produk (opsional)</label>

                    <div class="photo-box">
                        @if ($photo && ! $errors->has('photo'))
                            <img class="thumb thumb-lg" src="{{ $photo->temporaryUrl() }}" alt="Pratinjau foto baru">
                        @elseif ($currentPhoto && ! $removePhoto)
                            <img class="thumb thumb-lg" src="{{ asset('storage/'.$currentPhoto) }}" alt="Foto saat ini">
                        @else
                            <span class="thumb thumb-lg thumb-empty" aria-hidden="true">Tanpa foto</span>
                        @endif

                        <div>
                            <input id="pr-photo" type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp"
                                   class="input @error('photo') is-invalid @enderror">
                            <p class="field-hint">JPG, PNG, atau WebP, maksimal 2 MB.</p>
                            <p class="field-hint" wire:loading wire:target="photo">Mengunggah...</p>
                        </div>
                    </div>
                    @error('photo')<p class="field-error">{{ $message }}</p>@enderror

                    @if ($editingId && $currentPhoto && ! $photo)
                        <label class="check section-gap">
                            <input type="checkbox" wire:model.live="removePhoto"> Hapus foto saat disimpan
                        </label>
                    @endif
                </div>

                <label class="check">
                    <input type="checkbox" wire:model="isAvailable"> Produk tersedia untuk dipesan
                </label>

                <div class="dialog-actions">
                    <button type="button" class="btn" wire:click="closeForm">Batal</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save,photo">
                        <span wire:loading.remove wire:target="save">Simpan</span>
                        <span wire:loading wire:target="save">Menyimpan...</span>
                    </button>
                </div>
            </form>
        </x-admin.modal>
    @endif
</div>