@use('App\Support\Format')

<div>
    <div class="page-head">
        <div>
            <h1>Reward</h1>
            <p class="muted">Hadiah yang bisa ditukar member dengan poin. Reward tidak dihapus, cukup dinonaktifkan.</p>
        </div>
        <button type="button" class="btn btn-primary" wire:click="openCreate">Tambah reward</button>
    </div>

    <section class="card">
        <div class="toolbar">
            <input type="search" class="input toolbar-search" placeholder="Cari nama reward"
                   wire:model.live.debounce.300ms="search" aria-label="Cari reward">

            <select class="select" wire:model.live="statusFilter" aria-label="Filter status">
                <option value="">Semua status</option>
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
            </select>

            <select class="select" wire:model.live="typeFilter" aria-label="Filter tipe">
                <option value="">Semua tipe berlaku</option>
                <option value="all">Berlaku untuk semua tipe</option>
                @foreach ($types as $type)
                    <option value="{{ $type->id }}">{{ $type->name }}</option>
                @endforeach
            </select>

            @if ($search !== '' || $statusFilter !== '' || $typeFilter !== '')
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton :rows="5" wire:loading.delay wire:target="search,statusFilter,typeFilter,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <x-admin.sort-th field="name" label="Reward" :sort="$sort" />
                        <x-admin.sort-th field="points_required" label="Poin dibutuhkan" :sort="$sort" align="right" />
                        <x-admin.sort-th field="duration_minutes" label="Durasi" :sort="$sort" align="right" />
                        <th>Berlaku untuk</th>
                        <th>Status</th>
                        <x-admin.sort-th field="redemptions_count" label="Ditukar" :sort="$sort" align="right" />
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($rewards as $reward)
                        <tr wire:key="reward-{{ $reward->id }}">
                            <td><strong>{{ $reward->name }}</strong></td>
                            <td class="num">{{ Format::number($reward->points_required) }}</td>
                            <td class="num">{{ $reward->duration_minutes }} menit</td>
                            <td class="muted">{{ $reward->type?->name ?? 'Semua tipe' }}</td>
                            <td>
                                @if ($reward->is_active)
                                    <x-admin.badge tone="ok">Aktif</x-admin.badge>
                                @else
                                    <x-admin.badge>Nonaktif</x-admin.badge>
                                @endif
                            </td>
                            <td class="num">{{ Format::number($reward->redemptions_count) }}</td>
                            <td class="num">
                                <div class="row-actions">
                                    <button type="button" class="btn btn-quiet btn-sm" wire:click="openEdit({{ $reward->id }})">Ubah</button>
                                    <button type="button" class="btn btn-quiet btn-sm {{ $reward->is_active ? 'text-bad' : '' }}"
                                            x-on:click="$store.confirm.ask({
                                                title: @js($reward->is_active ? 'Nonaktifkan reward' : 'Aktifkan reward'),
                                                message: @js($reward->is_active
                                                    ? $reward->name.' tidak akan muncul lagi di aplikasi kasir. Riwayat penukaran tetap tersimpan.'
                                                    : $reward->name.' akan muncul kembali di aplikasi kasir.'),
                                                confirmLabel: @js($reward->is_active ? 'Nonaktifkan' : 'Aktifkan'),
                                                danger: {{ $reward->is_active ? 'true' : 'false' }},
                                                onConfirm: () => $wire.toggleActive({{ $reward->id }})
                                            })">{{ $reward->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty">
                                    {{ ($search !== '' || $statusFilter !== '' || $typeFilter !== '') ? 'Tidak ada reward yang cocok dengan filter.' : 'Belum ada reward.' }}
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$rewards" />
    </section>

    @if ($showForm)
        <x-admin.modal :title="$editingId ? 'Ubah reward' : 'Tambah reward'">
            <form wire:submit="save" class="form" novalidate>
                @if ($editingId && $editingRedemptions > 0)
                    <div class="alert alert-info">
                        Reward ini sudah ditukar {{ $editingRedemptions }} kali. Perubahan hanya berlaku untuk penukaran berikutnya.
                    </div>
                @endif

                <div class="field">
                    <label for="rw-name">Nama reward</label>
                    <input id="rw-name" type="text" class="input @error('name') is-invalid @enderror" wire:model="name"
                           maxlength="100" placeholder="Contoh: Gratis 1 jam PS4" autocomplete="off">
                    @error('name')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="rw-points">Poin yang dibutuhkan</label>
                    <input id="rw-points" type="number" inputmode="numeric" min="1" step="1"
                           class="input @error('pointsRequired') is-invalid @enderror" wire:model="pointsRequired">
                    @error('pointsRequired')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="rw-duration">Durasi bermain gratis (menit)</label>
                    <input id="rw-duration" type="number" inputmode="numeric" min="1" max="720" step="1"
                           class="input @error('durationMinutes') is-invalid @enderror" wire:model="durationMinutes">
                    @error('durationMinutes')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="rw-type">Berlaku untuk</label>
                    <select id="rw-type" class="select @error('typeId') is-invalid @enderror" wire:model="typeId">
                        <option value="">Semua tipe PlayStation</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->id }}">{{ $type->name }} saja</option>
                        @endforeach
                    </select>
                    @error('typeId')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <label class="check">
                    <input type="checkbox" wire:model="isActive"> Reward aktif
                </label>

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