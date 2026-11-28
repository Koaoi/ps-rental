@props(['title', 'close' => 'closeForm', 'wide' => false])

<div class="overlay overlay-modal" x-data
     x-on:keydown.escape.window="if (!$store.confirm.open) $wire.{{ $close }}()"
     x-on:click.self="$wire.{{ $close }}()">
    <div class="dialog {{ $wide ? 'dialog-wide' : '' }}" role="dialog" aria-modal="true" aria-label="{{ $title }}"
         x-init="$nextTick(() => $el.querySelector('input:not([type=hidden]):not([readonly]), select, textarea')?.focus())">
        <div class="dialog-head">
            <h3>{{ $title }}</h3>
            <button type="button" class="btn btn-quiet btn-sm" wire:click="{{ $close }}">Tutup</button>
        </div>
        <div class="dialog-body">
            {{ $slot }}
        </div>
    </div>
</div>