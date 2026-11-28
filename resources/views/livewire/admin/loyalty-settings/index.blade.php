@use('App\Support\Format')

<div>
    <div class="page-head">
        <div>
            <h1>Pengaturan Poin</h1>
            <p class="muted">Tarif poin yang diperoleh member untuk setiap jam penuh bermain.</p>
        </div>
    </div>

    <div class="grid-stats">
        <x-admin.stat label="Poin beredar" :value="Format::number($circulating)" hint="Total saldo seluruh member" />
        <x-admin.stat label="Member aktif" :value="Format::number($activeMembers)" />
        <x-admin.stat label="Poin diperoleh (30 hari)" :value="Format::number($earned30)" />
        <x-admin.stat label="Poin ditukar (30 hari)" :value="Format::number($spent30)" />
    </div>

    <section class="card">
        <div class="card-head"><h2>Tarif per jam</h2></div>

        <form wire:submit="save" novalidate>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>Tipe</th>
                        <th class="num">Tarif tersimpan</th>
                        <th class="num">Tarif baru (poin per jam)</th>
                        <th class="num">1 jam</th>
                        <th class="num">2 jam</th>
                        <th class="num">1 jam 45 menit</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $row)
                        @php($key = (string) $row['type']->id)
                        @php($rate = $row['valid'] ? (int) $row['input'] : 0)
                        <tr wire:key="rate-{{ $key }}">
                            <td>
                                <strong>{{ $row['type']->name }}</strong>
                                @unless ($row['type']->is_active)
                                    <x-admin.badge>Nonaktif</x-admin.badge>
                                @endunless
                            </td>
                            <td class="num muted">{{ Format::number($row['saved']) }}</td>
                            <td class="num">
                                <input type="text" inputmode="numeric"
                                       class="input num-input @error('rates.'.$key) is-invalid @enderror"
                                       wire:model.live.debounce.300ms="rates.{{ $key }}" aria-label="Tarif poin {{ $row['type']->name }}">
                                @error('rates.'.$key)<p class="field-error">{{ $message }}</p>@enderror
                            </td>
                            <td class="num">{{ Format::number($rate) }}</td>
                            <td class="num">{{ Format::number($rate * 2) }}</td>
                            <td class="num">{{ Format::number($rate) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="dialog-actions">
                <button type="button" class="btn" wire:click="discard" @disabled(! $dirty)>Batalkan perubahan</button>
                <button type="submit" class="btn btn-primary" @disabled(! $dirty) wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">Simpan tarif</span>
                    <span wire:loading wire:target="save">Menyimpan...</span>
                </button>
            </div>
        </form>
    </section>

    <section class="card section-gap">
        <div class="card-head"><h2>Aturan pemberian poin</h2></div>
        <div class="rules">
            <p>Poin dihitung dari <strong>jam penuh</strong> yang benar-benar dimainkan dan sudah dibayar. Sisa menit tidak dihitung (1 jam 45 menit mendapat poin 1 jam).</p>
            <p>Poin diberikan saat sesi <strong>selesai</strong>, memakai tarif yang berlaku pada saat itu. Mengubah tarif tidak mengubah poin yang sudah diberikan.</p>
            <p>Sesi tanpa member dan sesi hasil penukaran poin (reward) tidak menghasilkan poin. Setiap sesi hanya bisa memberi poin satu kali.</p>
            <p>Tipe tanpa tarif (0 poin) tidak menghasilkan poin.</p>
        </div>
    </section>
</div>