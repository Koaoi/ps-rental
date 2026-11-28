@use('App\Support\Format')

<div>
    <div class="page-head">
        <div>
            <p class="small"><a href="{{ route('admin.members') }}" wire:navigate>Kembali ke daftar member</a></p>
            <h1>{{ $member->name }}</h1>
            <p class="muted mono">{{ $member->member_code }}</p>
        </div>
        <div class="row-actions">
            <button type="button" class="btn" wire:click="openEdit({{ $member->id }})">Ubah data</button>
            <button type="button" class="btn btn-primary" wire:click="openAdjust">Sesuaikan poin</button>
        </div>
    </div>

    @if ((int) $ledger->net !== $member->total_points)
        <div class="alert alert-bad section-gap">
            Saldo tersimpan ({{ Format::number($member->total_points) }}) tidak sama dengan jumlah riwayat poin
            ({{ Format::number($ledger->net) }}). Selisih {{ Format::number($member->total_points - $ledger->net) }}.
            Jangan menyesuaikan poin sebelum penyebabnya diperiksa.
        </div>
    @endif

    <div class="grid-2">
        <section class="card">
            <div class="detail-head">
                <dl class="kv">
                    <dt>WhatsApp</dt><dd>{{ Format::whatsapp($member->whatsapp) }}</dd>
                    <dt>Email</dt><dd>{{ $member->email ?: '-' }}</dd>
                    <dt>Tanggal lahir</dt><dd>{{ $member->birth_date?->translatedFormat('j F Y') ?? '-' }}</dd>
                    <dt>Sumber</dt><dd>{{ ['cashier' => 'Kasir', 'guest' => 'Web QR', 'admin' => 'Admin'][$member->source] ?? $member->source }}</dd>
                    <dt>Terdaftar</dt><dd>{{ $member->created_at->translatedFormat('j F Y, H:i') }}</dd>
                    <dt>Status</dt>
                    <dd>
                        @if ($member->is_active)
                            <x-admin.badge tone="ok">Aktif</x-admin.badge>
                        @else
                            <x-admin.badge>Nonaktif</x-admin.badge>
                        @endif
                    </dd>
                </dl>
            </div>

            <div class="section-gap">
                <button type="button" class="btn btn-sm {{ $member->is_active ? 'text-bad' : '' }}"
                        x-on:click="$store.confirm.ask({
                            title: @js($member->is_active ? 'Nonaktifkan member' : 'Aktifkan member'),
                            message: @js($member->is_active
                                ? $member->name.' tidak akan bisa dipilih untuk rental baru atau penukaran poin. Saldo dan riwayat tetap tersimpan.'
                                : $member->name.' akan dapat dipakai lagi untuk rental dan penukaran poin.'),
                            confirmLabel: @js($member->is_active ? 'Nonaktifkan' : 'Aktifkan'),
                            danger: {{ $member->is_active ? 'true' : 'false' }},
                            onConfirm: () => $wire.toggleActive()
                        })">{{ $member->is_active ? 'Nonaktifkan member' : 'Aktifkan member' }}</button>
            </div>
        </section>

        <section class="card">
            <div class="balance">
                <p class="stat-label">Saldo poin</p>
                <p class="balance-value">{{ Format::number($member->total_points) }}</p>
            </div>
            <dl class="kv section-gap">
                <dt>Total diperoleh</dt><dd class="points-plus">+{{ Format::number($ledger->earned) }}</dd>
                <dt>Total ditukar</dt><dd class="points-minus">-{{ Format::number($ledger->spent) }}</dd>
                <dt>Penyesuaian</dt><dd>{{ ($ledger->adjusted > 0 ? '+' : '').Format::number($ledger->adjusted) }}</dd>
                <dt>Jumlah sesi</dt><dd>{{ Format::number($sessionCount) }}</dd>
            </dl>
        </section>
    </div>

    <section class="card section-gap">
        <div class="card-head"><h2>Riwayat poin</h2></div>

        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Jenis</th>
                    <th class="num">Poin</th>
                    <th class="num">Saldo setelah</th>
                    <th>Catatan</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($history as $row)
                    <tr wire:key="pt-{{ $row->id }}">
                        <td class="muted">{{ $row->created_at?->translatedFormat('j M Y, H:i') }}</td>
                        <td>
                            @switch($row->type->value)
                                @case('earn') <x-admin.badge tone="ok">Perolehan</x-admin.badge> @break
                                @case('redeem') <x-admin.badge tone="info">Penukaran</x-admin.badge> @break
                                @default <x-admin.badge tone="warn">Penyesuaian</x-admin.badge>
                            @endswitch
                        </td>
                        <td class="num {{ $row->points > 0 ? 'points-plus' : 'points-minus' }}">
                            {{ $row->points > 0 ? '+' : '' }}{{ Format::number($row->points) }}
                        </td>
                        <td class="num">{{ Format::number($row->balance_after) }}</td>
                        <td class="muted">{{ $row->note ?: '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty">Belum ada riwayat poin.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="table-foot">
            <div class="muted small">
                @if ($history->total() > 0)
                    Menampilkan {{ $history->firstItem() }}-{{ $history->lastItem() }} dari {{ $history->total() }} catatan
                @endif
            </div>
            {{ $history->links() }}
        </div>
    </section>

    <section class="card section-gap">
        <div class="card-head"><h2>Penukaran poin terakhir</h2></div>

        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Reward</th>
                    <th>Station</th>
                    <th class="num">Durasi</th>
                    <th class="num">Poin</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($redemptions as $r)
                    <tr wire:key="rd-{{ $r->id }}">
                        <td class="muted">{{ $r->created_at->translatedFormat('j M Y, H:i') }}</td>
                        <td><strong>{{ $r->reward_name }}</strong></td>
                        <td>{{ $r->station_name }}</td>
                        <td class="num">{{ $r->duration_minutes }} menit</td>
                        <td class="num">{{ Format::number($r->points_spent) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty">Belum pernah menukar poin.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @include('livewire.admin.members.partials.form')

    @if ($showAdjust)
        @php($delta = preg_match('/^-?\d+$/', $adjustPoints) === 1 ? (int) $adjustPoints : null)
        <x-admin.modal title="Sesuaikan poin" close="closeAdjust">
            <form wire:submit="saveAdjust" class="form" novalidate>
                <p class="muted">Saldo {{ $member->name }} saat ini <strong>{{ Format::number($member->total_points) }}</strong> poin.</p>

                <div class="field">
                    <label for="a-points">Jumlah penyesuaian</label>
                    <input id="a-points" type="text" inputmode="numeric" class="input @error('adjustPoints') is-invalid @enderror"
                           wire:model.live.debounce.300ms="adjustPoints" placeholder="Contoh: 50 atau -20" autocomplete="off">
                    <p class="field-hint">Angka positif menambah poin, angka negatif mengurangi.</p>
                    @error('adjustPoints')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                @if ($delta !== null && $delta !== 0)
                    @php($after = $member->total_points + $delta)
                    <div class="alert {{ $after < 0 ? 'alert-bad' : 'alert-info' }}">
                        Saldo setelah penyesuaian: <strong>{{ Format::number($after) }}</strong> poin
                        @if ($after < 0) (tidak diperbolehkan) @endif
                    </div>
                @endif

                <div class="field">
                    <label for="a-note">Catatan (wajib)</label>
                    <input id="a-note" type="text" class="input @error('adjustNote') is-invalid @enderror"
                           wire:model="adjustNote" maxlength="255" placeholder="Alasan penyesuaian" autocomplete="off">
                    @error('adjustNote')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="dialog-actions">
                    <button type="button" class="btn" wire:click="closeAdjust">Batal</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveAdjust">
                        <span wire:loading.remove wire:target="saveAdjust">Simpan penyesuaian</span>
                        <span wire:loading wire:target="saveAdjust">Menyimpan...</span>
                    </button>
                </div>
            </form>
        </x-admin.modal>
    @endif
</div>