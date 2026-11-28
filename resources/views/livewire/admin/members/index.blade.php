@use('App\Support\Format')

<div>
    <div class="page-head">
        <div>
            <h1>Member</h1>
            <p class="muted">Data pelanggan terdaftar dan saldo poin loyalty.</p>
        </div>
        <button type="button" class="btn btn-primary" wire:click="openCreate">Tambah member</button>
    </div>

    <section class="card">
        <div class="toolbar">
            <input type="search" class="input toolbar-search" placeholder="Cari nama, kode, atau nomor WhatsApp"
                   wire:model.live.debounce.300ms="search" aria-label="Cari member">

            <select class="select" wire:model.live="statusFilter" aria-label="Filter status">
                <option value="">Semua status</option>
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
            </select>

            <select class="select" wire:model.live="sourceFilter" aria-label="Filter sumber">
                <option value="">Semua sumber</option>
                <option value="cashier">Kasir</option>
                <option value="guest">Web QR</option>
                <option value="admin">Admin</option>
            </select>

            @if ($search !== '' || $statusFilter !== '' || $sourceFilter !== '')
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton wire:loading.delay wire:target="search,statusFilter,sourceFilter,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <x-admin.sort-th field="member_code" label="Kode" :sort="$sort" />
                        <x-admin.sort-th field="name" label="Nama" :sort="$sort" />
                        <th>WhatsApp</th>
                        <x-admin.sort-th field="total_points" label="Poin" :sort="$sort" align="right" />
                        <th>Status</th>
                        <th>Sumber</th>
                        <x-admin.sort-th field="created_at" label="Terdaftar" :sort="$sort" />
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($members as $member)
                        <tr wire:key="member-{{ $member->id }}">
                            <td class="mono">{{ $member->member_code }}</td>
                            <td><strong>{{ $member->name }}</strong></td>
                            <td class="muted">{{ Format::whatsapp($member->whatsapp) }}</td>
                            <td class="num"><strong>{{ Format::number($member->total_points) }}</strong></td>
                            <td>
                                @if ($member->is_active)
                                    <x-admin.badge tone="ok">Aktif</x-admin.badge>
                                @else
                                    <x-admin.badge>Nonaktif</x-admin.badge>
                                @endif
                            </td>
                            <td class="muted">{{ ['cashier' => 'Kasir', 'guest' => 'Web QR', 'admin' => 'Admin'][$member->source] ?? $member->source }}</td>
                            <td class="muted">{{ $member->created_at->translatedFormat('j M Y') }}</td>
                            <td class="num">
                                <div class="row-actions">
                                    <a class="btn btn-quiet btn-sm" href="{{ route('admin.members.show', $member) }}" wire:navigate>Detail</a>
                                    <button type="button" class="btn btn-quiet btn-sm" wire:click="openEdit({{ $member->id }})">Ubah</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty">
                                    @if ($search !== '' || $statusFilter !== '' || $sourceFilter !== '')
                                        Tidak ada member yang cocok dengan filter.
                                    @else
                                        Belum ada member. Member bisa mendaftar lewat QR station atau lewat tombol "Tambah member".
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$members" />
    </section>

    @include('livewire.admin.members.partials.form')
</div>