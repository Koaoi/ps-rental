@use('App\Support\Format')

<div>
    <div class="page-head">
        <div>
            <h1>Pengaturan Sistem</h1>
            <p class="muted">Pengaturan operasional. Perubahan hanya berlaku untuk transaksi dan pembayaran yang dibuat setelahnya.</p>
        </div>
        <button type="button" class="btn btn-quiet text-bad"
                x-on:click="$store.confirm.ask({
                    title: 'Pulihkan nilai bawaan',
                    message: 'Seluruh pengaturan di halaman ini akan dikembalikan ke nilai bawaan dari konfigurasi server.',
                    confirmLabel: 'Pulihkan',
                    danger: true,
                    onConfirm: () => $wire.resetDefaults()
                })">Pulihkan nilai bawaan</button>
    </div>

    <form wire:submit="save" novalidate>
        <section class="card">
            <div class="card-head"><h2>Identitas usaha</h2></div>

            <div class="setting">
                <div>
                    <p class="setting-title"><label for="s-name">Nama usaha</label></p>
                    <p class="muted small">Tampil di sidebar, judul halaman, dan halaman login. Bawaan: {{ $defaults['business_name'] }}.</p>
                </div>
                <div>
                    <input id="s-name" type="text" class="input @error('form.business_name') is-invalid @enderror"
                           wire:model.live.debounce.500ms="form.business_name" maxlength="60" autocomplete="off">
                    @error('form.business_name')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="setting">
                <div>
                    <p class="setting-title"><label for="s-address">Alamat</label></p>
                    <p class="muted small">Opsional. Disiapkan untuk struk dan halaman pelanggan.</p>
                </div>
                <div>
                    <input id="s-address" type="text" class="input @error('form.business_address') is-invalid @enderror"
                           wire:model.live.debounce.500ms="form.business_address" maxlength="200" autocomplete="off">
                    @error('form.business_address')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="setting">
                <div>
                    <p class="setting-title"><label for="s-phone">Nomor telepon</label></p>
                    <p class="muted small">Opsional.</p>
                </div>
                <div>
                    <input id="s-phone" type="tel" class="input @error('form.business_phone') is-invalid @enderror"
                           wire:model.live.debounce.500ms="form.business_phone" maxlength="30" autocomplete="off">
                    @error('form.business_phone')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="card section-gap">
            <div class="card-head"><h2>Batas waktu pembayaran</h2></div>

            <div class="setting">
                <div>
                    <p class="setting-title"><label for="s-hold">Masa penahanan station (menit)</label></p>
                    <p class="muted small">Lama station ditahan untuk rental yang belum dibayar. Bawaan: {{ $defaults['hold_minutes'] }} menit.</p>
                </div>
                <div>
                    <input id="s-hold" type="text" inputmode="numeric" class="input num-input @error('form.hold_minutes') is-invalid @enderror"
                           wire:model.live.debounce.500ms="form.hold_minutes">
                    @error('form.hold_minutes')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="setting">
                <div>
                    <p class="setting-title"><label for="s-qris">Masa berlaku QRIS rental (menit)</label></p>
                    <p class="muted small">
                        Batas bayar QR di kasir. Midtrans tidak menjamin kedaluwarsa otomatis untuk durasi di bawah 15 menit,
                        jadi sistem ini mematikan QR sendiri saat batas lewat. Bawaan: {{ $defaults['qris_minutes'] }} menit.
                    </p>
                </div>
                <div>
                    <input id="s-qris" type="text" inputmode="numeric" class="input num-input @error('form.qris_minutes') is-invalid @enderror"
                           wire:model.live.debounce.500ms="form.qris_minutes">
                    @error('form.qris_minutes')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="setting">
                <div>
                    <p class="setting-title"><label for="s-food">Masa berlaku QRIS pesanan makanan (menit)</label></p>
                    <p class="muted small">Batas bayar pesanan dari pelanggan. Bawaan: {{ $defaults['food_qris_minutes'] }} menit.</p>
                </div>
                <div>
                    <input id="s-food" type="text" inputmode="numeric" class="input num-input @error('form.food_qris_minutes') is-invalid @enderror"
                           wire:model.live.debounce.500ms="form.food_qris_minutes">
                    @error('form.food_qris_minutes')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="card section-gap">
            <div class="card-head"><h2>Aturan durasi rental</h2></div>

            <div class="setting">
                <div>
                    <p class="setting-title"><label for="s-step">Kelipatan durasi (menit)</label></p>
                    <p class="muted small">Durasi rental dan perpanjangan harus kelipatan angka ini. Bawaan: {{ $defaults['step_minutes'] }} menit.</p>
                </div>
                <div>
                    <select id="s-step" class="select @error('form.step_minutes') is-invalid @enderror"
                            wire:model.live="form.step_minutes">
                        @foreach ($stepOptions as $step)
                            <option value="{{ $step }}">{{ $step }} menit</option>
                        @endforeach
                    </select>
                    @error('form.step_minutes')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="setting">
                <div>
                    <p class="setting-title"><label for="s-min">Durasi minimum (menit)</label></p>
                    <p class="muted small">Bawaan: {{ $defaults['min_minutes'] }} menit.</p>
                </div>
                <div>
                    <input id="s-min" type="text" inputmode="numeric" class="input num-input @error('form.min_minutes') is-invalid @enderror"
                           wire:model.live.debounce.500ms="form.min_minutes">
                    @error('form.min_minutes')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="setting">
                <div>
                    <p class="setting-title"><label for="s-max">Durasi maksimum (menit)</label></p>
                    <p class="muted small">Bawaan: {{ $defaults['max_minutes'] }} menit.</p>
                </div>
                <div>
                    <input id="s-max" type="text" inputmode="numeric" class="input num-input @error('form.max_minutes') is-invalid @enderror"
                           wire:model.live.debounce.500ms="form.max_minutes">
                    @error('form.max_minutes')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="note-box">
                @if ($options !== [])
                    <p><strong>Pilihan durasi di kasir: {{ count($options) }} pilihan</strong></p>
                    <p class="muted small">
                        {{ collect($options)->take(10)->map(fn ($m) => Format::minutes($m))->implode(', ') }}{{ count($options) > 10 ? ', ... sampai '.Format::minutes(last($options)) : '' }}
                    </p>
                @else
                    <p class="muted">Pratinjau pilihan durasi muncul setelah isian durasi valid.</p>
                @endif
            </div>
        </section>

        <div class="dialog-actions">
            <button type="button" class="btn" wire:click="discard" @disabled(! $dirty)>Batalkan perubahan</button>
            <button type="submit" class="btn btn-primary" @disabled(! $dirty) wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">Simpan pengaturan</span>
                <span wire:loading wire:target="save">Menyimpan...</span>
            </button>
        </div>
    </form>

    <section class="card section-gap" wire:poll.30s.visible="refreshInfo">
        <div class="card-head"><h2>Status sistem</h2></div>

        <div class="setting">
            <div>
                <p class="setting-title">Scheduler</p>
                <p class="muted small">Menutup sesi yang habis, merekonsiliasi QRIS, dan mengirim peringatan sesi. Seharusnya berjalan setiap menit.</p>
            </div>
            <div>
                @if ($beatAt)
                    <x-admin.badge :tone="$beatStale ? 'bad' : 'ok'">{{ $beatStale ? 'Tidak berjalan' : 'Berjalan' }}</x-admin.badge>
                    <p class="muted small">Terakhir {{ $beatAt->diffForHumans() }}</p>
                @else
                    <x-admin.badge tone="bad">Belum pernah berjalan</x-admin.badge>
                @endif
            </div>
        </div>

        @if ($beatStale)
            <div class="alert alert-bad">
                Scheduler tidak terdeteksi. Sesi yang habis tidak ditutup otomatis dan QRIS tidak direkonsiliasi.
                Jalankan <span class="mono">php artisan schedule:work</span> (lokal) atau pasang cron di server.
            </div>
        @endif

        <div class="setting">
            <div>
                <p class="setting-title">Koneksi Midtrans</p>
                <p class="muted small">Memeriksa Server Key dan koneksi ke server Midtrans tanpa membuat transaksi.</p>
            </div>
            <div>
                <button type="button" class="btn btn-sm" wire:click="testMidtrans" wire:loading.attr="disabled" wire:target="testMidtrans">
                    <span wire:loading.remove wire:target="testMidtrans">Tes koneksi</span>
                    <span wire:loading wire:target="testMidtrans">Memeriksa...</span>
                </button>
                @if ($testMessage)
                    <p class="small section-gap"><x-admin.badge :tone="$testTone">{{ $testMessage }}</x-admin.badge></p>
                @endif
            </div>
        </div>

        <dl class="kv section-gap">
            @foreach ($info as $label => $value)
                <dt>{{ $label }}</dt><dd class="{{ in_array($label, ['APP_URL', 'PHP', 'Laravel'], true) ? 'mono' : '' }}">{{ $value }}</dd>
            @endforeach
        </dl>
    </section>
</div>