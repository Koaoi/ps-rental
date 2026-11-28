<div>
    <div class="page-head">
        <div>
            <h1>Pegawai</h1>
            <p class="muted">Akun kasir dan admin. Akun tidak dihapus, cukup dinonaktifkan agar riwayat tetap utuh.</p>
        </div>
        <button type="button" class="btn btn-primary" wire:click="openCreate">Tambah pegawai</button>
    </div>

    <section class="card">
        <div class="toolbar">
            <input type="search" class="input toolbar-search" placeholder="Cari nama atau email"
                   wire:model.live.debounce.300ms="search" aria-label="Cari pegawai">

            <select class="select" wire:model.live="roleFilter" aria-label="Filter role">
                <option value="">Semua role</option>
                <option value="cashier">Kasir</option>
                <option value="admin">Admin</option>
            </select>

            <select class="select" wire:model.live="statusFilter" aria-label="Filter status">
                <option value="">Semua status</option>
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
            </select>

            @if ($search !== '' || $roleFilter !== '' || $statusFilter !== '')
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton :rows="5" wire:loading.delay wire:target="search,roleFilter,statusFilter,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <x-admin.sort-th field="name" label="Nama" :sort="$sort" />
                        <x-admin.sort-th field="email" label="Email" :sort="$sort" />
                        <x-admin.sort-th field="role" label="Role" :sort="$sort" />
                        <th>Status</th>
                        <x-admin.sort-th field="created_at" label="Dibuat" :sort="$sort" />
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($users as $user)
                        <tr wire:key="user-{{ $user->id }}">
                            <td>
                                <strong>{{ $user->name }}</strong>
                                @if ($user->id === $meId)
                                    <x-admin.badge tone="info">Anda</x-admin.badge>
                                @endif
                            </td>
                            <td class="muted">{{ $user->email }}</td>
                            <td>
                                @if ($user->role->name === 'admin')
                                    <x-admin.badge tone="info">Admin</x-admin.badge>
                                @else
                                    <x-admin.badge>Kasir</x-admin.badge>
                                @endif
                            </td>
                            <td>
                                @if ($user->is_active)
                                    <x-admin.badge tone="ok">Aktif</x-admin.badge>
                                @else
                                    <x-admin.badge tone="bad">Nonaktif</x-admin.badge>
                                @endif
                            </td>
                            <td class="muted">{{ $user->created_at->translatedFormat('j M Y') }}</td>
                            <td class="num">
                                <div class="row-actions">
                                    <button type="button" class="btn btn-quiet btn-sm" wire:click="openEdit({{ $user->id }})">Ubah</button>
                                    <button type="button" class="btn btn-quiet btn-sm" wire:click="openReset({{ $user->id }})">Reset password</button>
                                    @if ($user->id !== $meId)
                                        <button type="button" class="btn btn-quiet btn-sm {{ $user->is_active ? 'text-bad' : '' }}"
                                                x-on:click="$store.confirm.ask({
                                                    title: @js($user->is_active ? 'Nonaktifkan akun' : 'Aktifkan akun'),
                                                    message: @js($user->is_active
                                                        ? $user->name.' tidak akan bisa masuk lagi dan sesi API yang sedang berjalan langsung diputus.'
                                                        : $user->name.' akan dapat masuk kembali.'),
                                                    confirmLabel: @js($user->is_active ? 'Nonaktifkan' : 'Aktifkan'),
                                                    danger: {{ $user->is_active ? 'true' : 'false' }},
                                                    onConfirm: () => $wire.toggleActive({{ $user->id }})
                                                })">{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty">
                                    {{ ($search !== '' || $roleFilter !== '' || $statusFilter !== '') ? 'Tidak ada pegawai yang cocok dengan filter.' : 'Belum ada pegawai.' }}
                                </div>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$users" />
    </section>

    @if ($showForm)
        @php($isSelf = $editingId !== null && $editingId === $meId)
        <x-admin.modal :title="$editingId ? 'Ubah pegawai' : 'Tambah pegawai'">
            <form wire:submit="save" class="form" novalidate autocomplete="off">
                @error('form')
                    <div class="alert alert-bad">{{ $message }}</div>
                @enderror

                <div class="field">
                    <label for="e-name">Nama</label>
                    <input id="e-name" type="text" class="input @error('name') is-invalid @enderror" wire:model="name" maxlength="100">
                    @error('name')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="e-email">Email (untuk login)</label>
                    <input id="e-email" type="email" class="input @error('email') is-invalid @enderror" wire:model="email" maxlength="120">
                    @error('email')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="e-role">Role</label>
                    <select id="e-role" class="select @error('role') is-invalid @enderror" wire:model="role" @disabled($isSelf)>
                        <option value="cashier">Kasir (aplikasi kasir)</option>
                        <option value="admin">Admin (dashboard dan semua akses)</option>
                    </select>
                    @if ($isSelf)
                        <p class="field-hint">Anda tidak dapat mengubah role akun sendiri.</p>
                    @endif
                    @error('role')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                @unless ($editingId)
                    <div class="field">
                        <label for="e-pass">Password</label>
                        <input id="e-pass" type="password" class="input @error('password') is-invalid @enderror"
                               wire:model="password" autocomplete="new-password">
                        <p class="field-hint">Minimal 8 karakter, mengandung huruf dan angka.</p>
                        @error('password')<p class="field-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label for="e-pass2">Ulangi password</label>
                        <input id="e-pass2" type="password" class="input @error('passwordConfirm') is-invalid @enderror"
                               wire:model="passwordConfirm" autocomplete="new-password">
                        @error('passwordConfirm')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endunless

                <label class="check">
                    <input type="checkbox" wire:model="isActive" @disabled($isSelf)> Akun aktif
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

    @if ($resetUser)
        <x-admin.modal :title="'Reset password '.$resetUser->name" close="closeReset">
            <form wire:submit="saveReset" class="form" novalidate autocomplete="off">
                <div class="alert alert-warn">
                    Semua sesi API akun ini akan dicabut. Pegawai harus masuk ulang dengan password baru.
                </div>

                <div class="field">
                    <label for="r-pass">Password baru</label>
                    <input id="r-pass" type="password" class="input @error('newPassword') is-invalid @enderror"
                           wire:model="newPassword" autocomplete="new-password">
                    <p class="field-hint">Minimal 8 karakter, mengandung huruf dan angka.</p>
                    @error('newPassword')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="r-pass2">Ulangi password baru</label>
                    <input id="r-pass2" type="password" class="input @error('newPasswordConfirm') is-invalid @enderror"
                           wire:model="newPasswordConfirm" autocomplete="new-password">
                    @error('newPasswordConfirm')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="dialog-actions">
                    <button type="button" class="btn" wire:click="closeReset">Batal</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="saveReset">
                        <span wire:loading.remove wire:target="saveReset">Reset password</span>
                        <span wire:loading wire:target="saveReset">Menyimpan...</span>
                    </button>
                </div>
            </form>
        </x-admin.modal>
    @endif
</div>