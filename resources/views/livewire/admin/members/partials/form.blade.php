@if ($showForm)
    <x-admin.modal :title="$editingId ? 'Ubah data member' : 'Tambah member'">
        <form wire:submit="saveMember" class="form" novalidate>
            <div class="field">
                <label for="m-name">Nama lengkap</label>
                <input id="m-name" type="text" class="input @error('name') is-invalid @enderror" wire:model="name"
                       maxlength="100" autocomplete="off">
                @error('name')<p class="field-error">{{ $message }}</p>@enderror
            </div>

            <div class="field">
                <label for="m-wa">Nomor WhatsApp</label>
                <input id="m-wa" type="tel" inputmode="tel" class="input @error('whatsapp') is-invalid @enderror"
                       wire:model="whatsapp" placeholder="081234567890" autocomplete="off">
                <p class="field-hint">Format 08..., +62..., atau 62... akan disamakan otomatis. Nomor harus unik.</p>
                @error('whatsapp')<p class="field-error">{{ $message }}</p>@enderror
            </div>

            <div class="field">
                <label for="m-email">Email (opsional)</label>
                <input id="m-email" type="email" class="input @error('email') is-invalid @enderror" wire:model="email"
                       maxlength="120" autocomplete="off">
                @error('email')<p class="field-error">{{ $message }}</p>@enderror
            </div>

            <div class="field">
                <label for="m-birth">Tanggal lahir (opsional)</label>
                <input id="m-birth" type="date" class="input @error('birthDate') is-invalid @enderror" wire:model="birthDate"
                       max="{{ now()->subDay()->toDateString() }}">
                @error('birthDate')<p class="field-error">{{ $message }}</p>@enderror
            </div>

            @if ($editingId)
                <label class="check">
                    <input type="checkbox" wire:model="isActive"> Member aktif
                </label>
                <p class="field-hint">Member nonaktif tidak dapat dipilih untuk rental baru atau penukaran poin. Riwayat dan saldo tetap tersimpan.</p>
            @endif

            <div class="dialog-actions">
                <button type="button" class="btn" wire:click="closeForm">Batal</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveMember">
                    <span wire:loading.remove wire:target="saveMember">Simpan</span>
                    <span wire:loading wire:target="saveMember">Menyimpan...</span>
                </button>
            </div>
        </form>
    </x-admin.modal>
@endif