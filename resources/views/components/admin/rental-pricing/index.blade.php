@use('App\Support\Format')

<div>
    <div class="page-head">
        <div>
            <h1>Harga Rental</h1>
            <p class="muted">Harga per jam untuk setiap tipe PlayStation. Perubahan tidak mengubah transaksi dan sesi yang sudah berjalan.</p>
        </div>
        <button type="button" class="btn btn-primary" wire:click="openForm">Atur harga baru</button>
    </div>

    <div class="grid-cards">
        @foreach ($summaries as $s)
            <div class="card" wire:key="sum-{{ $s['type']->id }}">
                <div class="card-head">
                    <h2>{{ $s['type']->name }}</h2>
                    @unless ($s['type']->is_active)
                        <x-admin.badge>Nonaktif</x-admin.badge>
                    @endunless
                </div>

                @if ($s['current'])
                    <p class="price-big">{{ Format::rupiah($s['current']->price_per_hour) }}<span class="muted small"> / jam</span></p>
                    <p class="muted small">Berlaku sejak {{ $s['current']->effective_from->translatedFormat('j M Y, H:i') }}</p>
                @else
                    <p class="price-big muted">Belum diatur</p>
                    <p class="muted small">Station tipe ini belum bisa disewa sebelum harga diatur.</p>
                @endif

                @if ($s['next'])
                    <p class="small next-price">
                        Berikutnya {{ Format::rupiah($s['next']->price_per_hour) }}
                        mulai {{ $s['next']->effective_from->translatedFormat('j M Y, H:i') }}
                    </p>
                @endif

                <button type="button" class="btn btn-sm" wire:click="openForm({{ $s['type']->id }})">Atur harga</button>
            </div>
        @endforeach
    </div>

    <section class="card section-gap">
        <div class="card-head">
            <h2>Riwayat harga</h2>
        </div>

        <div class="toolbar">
            <select class="select" wire:model.live="typeFilter" aria-label="Filter tipe">
                <option value="">Semua tipe</option>
                @foreach ($summaries as $s)
                    <option value="{{ $s['type']->id }}">{{ $s['type']->name }}</option>
                @endforeach
            </select>
            @if ($typeFilter !== '')
                <button type="button" class="btn btn-quiet" wire:click="resetFilters">Hapus filter</button>
            @endif
        </div>

        <div class="table-area">
            <x-admin.table-skeleton :rows="5" wire:loading.delay wire:target="typeFilter,perPage,sortBy,gotoPage,nextPage,previousPage,resetFilters" />

            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <x-admin.sort-th field="type" label="Tipe" :sort="$sort" />
                        <x-admin.sort-th field="price_per_hour" label="Harga per jam" :sort="$sort" align="right" />
                        <x-admin.sort-th field="effective_from" label="Berlaku sejak" :sort="$sort" />
                        <th>Status</th>
                        <th>Dibuat oleh</th>
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($prices as $price)
                        <tr wire:key="price-{{ $price->id }}">
                            <td><strong>{{ $price->type_name }}</strong></td>
                            <td class="num">{{ Format::rupiah($price->price_per_hour) }}</td>
                            <td>{{ $price->effective_from->translatedFormat('j M Y, H:i') }}</td>
                            <td>
                                @if (in_array($price->id, $currentIds, true))
                                    <x-admin.badge tone="ok">Berlaku</x-admin.badge>
                                @elseif ($price->effective_from->isFuture())
                                    <x-admin.badge tone="info">Terjadwal</x-admin.badge>
                                @else
                                    <x-admin.badge>Riwayat</x-admin.badge>
                                @endif
                            </td>
                            <td class="muted">{{ $price->creator_name ?? 'Sistem' }}</td>
                            <td class="num">
                                @if ($price->effective_from->isFuture())
                                    <button type="button" class="btn btn-quiet btn-sm text-bad"
                                            x-on:click="$store.confirm.ask({
                                                title: 'Batalkan harga terjadwal',
                                                message: @js('Harga '.Format::rupiah($price->price_per_hour).' untuk '.$price->type_name.' tidak akan diberlakukan.'),
                                                confirmLabel: 'Batalkan harga',
                                                danger: true,
                                                onConfirm: () => $wire.deleteScheduled({{ $price->id }})
                                            })">Batalkan</button>
                                @else
                                    <span class="muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty">Belum ada riwayat harga.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <x-admin.table-footer :rows="$prices" />
    </section>

    <section class="card section-gap">
        <div class="card-head">
            <h2>Station dengan harga khusus</h2>
            <a class="btn btn-quiet btn-sm" href="{{ route('admin.stations') }}" wire:navigate>Kelola di menu Station</a>
        </div>

        @forelse ($overrides as $st)
            <div class="activity-item" wire:key="ovr-{{ $st->id }}">
                <p class="activity-title">{{ $st->name }}
                    <span class="muted small">({{ $st->type->name }})</span>
                </p>
                <p class="activity-detail">{{ Format::rupiah($st->hourly_price_override) }} / jam, menggantikan harga tipe</p>
            </div>
        @empty
            <div class="empty">Semua station memakai harga tipe PlayStation-nya.</div>
        @endforelse
    </section>

    @if ($showForm)
        <x-admin.modal title="Atur harga rental">
            <form wire:submit="save" class="form" novalidate>
                <div class="field">
                    <label for="p-type">Tipe PlayStation</label>
                    <select id="p-type" class="select @error('formTypeId') is-invalid @enderror" wire:model="formTypeId">
                        <option value="">Pilih tipe</option>
                        @foreach ($summaries as $s)
                            <option value="{{ $s['type']->id }}">{{ $s['type']->name }}</option>
                        @endforeach
                    </select>
                    @error('formTypeId')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="p-price">Harga per jam (rupiah)</label>
                    <input id="p-price" type="number" inputmode="numeric" min="1" step="1"
                           class="input @error('formPrice') is-invalid @enderror" wire:model="formPrice" placeholder="Contoh: 12000">
                    @error('formPrice')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label>Mulai berlaku</label>
                    <div class="radio-row">
                        <label class="check"><input type="radio" value="now" wire:model.live="formMode"> Sekarang</label>
                        <label class="check"><input type="radio" value="schedule" wire:model.live="formMode"> Jadwalkan</label>
                    </div>
                </div>

                @if ($formMode === 'schedule')
                    <div class="field">
                        <label for="p-when">Tanggal dan jam berlaku</label>
                        <input id="p-when" type="datetime-local" min="{{ $minEffective }}"
                               class="input @error('formEffective') is-invalid @enderror" wire:model="formEffective">
                        @error('formEffective')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endif

                <p class="field-hint">Harga baru hanya berlaku untuk transaksi berikutnya. Station yang punya harga khusus tetap memakai harga khususnya.</p>

                <div class="dialog-actions">
                    <button type="button" class="btn" wire:click="closeForm">Batal</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">
                        <span wire:loading.remove wire:target="save">Simpan harga</span>
                        <span wire:loading wire:target="save">Menyimpan...</span>
                    </button>
                </div>
            </form>
        </x-admin.modal>
    @endif
</div>