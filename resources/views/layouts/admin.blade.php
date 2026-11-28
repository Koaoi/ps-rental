<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Admin' }} | {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}" data-navigate-track>
    @livewireStyles
</head>
<body x-data="{ nav: false }" x-on:keydown.escape.window="nav = false">

<div class="app">
    <aside class="sidebar" :class="{ 'is-open': nav }">
        <div class="brand">
            <span>{{ config('app.name') }}</span>
            <small>Admin</small>
        </div>

        <nav aria-label="Menu utama">
            @foreach (\App\Support\AdminNav::groups() as $group)
                <p class="nav-group">{{ $group['label'] }}</p>
                @foreach ($group['items'] as $item)
                    <a href="{{ route($item['route']) }}" wire:navigate x-on:click="nav = false"
                       class="nav-link {{ request()->routeIs($item['route'], $item['route'].'.*') ? 'is-active' : '' }}">
                        {{ $item['label'] }}
                    </a>
                @endforeach
            @endforeach
        </nav>

        <div class="sidebar-foot">
            <p class="user-name">{{ auth()->user()->name }}</p>
            <p class="muted small">{{ auth()->user()->email }}</p>
            <button type="button" class="btn btn-quiet btn-block"
                    x-on:click="$store.confirm.ask({
                        title: 'Keluar dari dashboard',
                        message: 'Sesi admin Anda akan diakhiri di perangkat ini.',
                        confirmLabel: 'Keluar',
                        onConfirm: () => $refs.logoutForm.submit()
                    })">Keluar</button>
            <form x-ref="logoutForm" method="POST" action="{{ route('admin.logout') }}">@csrf</form>
        </div>
    </aside>

    <div class="scrim" x-show="nav" x-cloak x-on:click="nav = false"></div>

    <div class="main">
        <header class="topbar">
            <button type="button" class="btn btn-quiet menu-btn" x-on:click="nav = !nav">Menu</button>
            <span class="topbar-title">{{ $title ?? 'Admin' }}</span>
        </header>

        <main class="content">
            {{ $slot }}
        </main>
    </div>
</div>

{{-- Toast --}}
<div class="toasts" aria-live="polite">
    <template x-for="t in $store.toasts.items" :key="t.id">
        <div class="toast" :class="'toast-' + t.type" x-transition>
            <span x-text="t.message"></span>
            <button type="button" class="toast-close" x-on:click="$store.toasts.remove(t.id)">Tutup</button>
        </div>
    </template>
</div>

{{-- Dialog konfirmasi --}}
<div class="overlay" x-show="$store.confirm.open" x-cloak x-transition.opacity
     x-on:keydown.escape.window="$store.confirm.cancel()">
    <div class="dialog" role="alertdialog" aria-modal="true" x-on:click.outside="$store.confirm.cancel()">
        <h3 x-text="$store.confirm.title"></h3>
        <p class="muted" x-text="$store.confirm.message"></p>
        <div class="dialog-actions">
            <button type="button" class="btn" x-on:click="$store.confirm.cancel()">Batal</button>
            <button type="button" class="btn" :class="$store.confirm.danger ? 'btn-danger' : 'btn-primary'"
                    x-text="$store.confirm.confirmLabel" x-on:click="$store.confirm.accept()"></button>
        </div>
    </div>
</div>

<script data-navigate-once>
    document.addEventListener('alpine:init', () => {
        Alpine.store('toasts', {
            items: [], seq: 0,
            push(type, message) {
                const id = ++this.seq;
                this.items.push({ id, type, message });
                setTimeout(() => this.remove(id), 4000);
            },
            remove(id) { this.items = this.items.filter(t => t.id !== id); },
        });

        Alpine.store('confirm', {
            open: false, title: '', message: '', confirmLabel: 'Ya', danger: false, action: null,
            ask(o) {
                this.title = o.title ?? 'Konfirmasi';
                this.message = o.message ?? '';
                this.confirmLabel = o.confirmLabel ?? 'Ya';
                this.danger = !!o.danger;
                this.action = o.onConfirm ?? null;
                this.open = true;
            },
            accept() { const fn = this.action; this.open = false; this.action = null; if (fn) fn(); },
            cancel() { this.open = false; this.action = null; },
        });

        // Hitung mundur dari waktu server: offset dihitung sekali saat komponen dibuat.
        Alpine.data('countdown', (endMs, serverMs) => {
            const offset = serverMs - Date.now();
            return {
                left: 0, timer: null,
                init() { this.tick(); this.timer = setInterval(() => this.tick(), 1000); },
                tick() { this.left = Math.max(0, Math.floor((endMs - (Date.now() + offset)) / 1000)); },
                destroy() { clearInterval(this.timer); },
                get label() {
                    const h = Math.floor(this.left / 3600), m = Math.floor((this.left % 3600) / 60), s = this.left % 60;
                    return [h, m, s].map(n => String(n).padStart(2, '0')).join(':');
                },
            };
        });
    });

    document.addEventListener('livewire:init', () => {
        Livewire.on('toast', (e) => {
            const d = Array.isArray(e) ? e[0] : e;
            Alpine.store('toasts').push(d.type ?? 'info', d.message ?? '');
        });
    });
</script>

@livewireScripts
</body>
</html>