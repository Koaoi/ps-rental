<?php

namespace App\Livewire\Admin\Settings;

use App\Exceptions\MidtransException;
use App\Livewire\AdminComponent;
use App\Services\MidtransClient;
use App\Services\SettingsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

#[Layout('layouts.admin')]
#[Title('Pengaturan Sistem')]
class Index extends AdminComponent
{
    /** @var array<string, string> */
    public array $form = [];

    public ?string $testMessage = null;
    public string $testTone = 'info';

    public function mount(SettingsService $settings): void
    {
        $this->loadForm($settings);
    }

    public function discard(SettingsService $settings): void
    {
        $this->loadForm($settings);
        $this->resetErrorBag();
    }

    public function save(SettingsService $settings): void
    {
        foreach (SettingsService::STRING_KEYS as $key) {
            $this->form[$key] = trim((string) ($this->form[$key] ?? ''));
        }

        $this->validate($settings->rules('form.'), $settings->messages('form.'));

        $cross = $settings->crossErrors($settings->coerce($this->form));

        if ($cross !== []) {
            foreach ($cross as $key => $message) {
                $this->addError("form.{$key}", $message);
            }

            return;
        }

        $changes = $settings->update($this->form, Auth::user());
        $this->loadForm($settings);

        $this->dispatch('toast', type: 'success', message: $changes !== []
            ? 'Pengaturan disimpan ('.count($changes).' diubah). Nama usaha baru tampil di semua halaman setelah berpindah halaman.'
            : 'Tidak ada perubahan.');
    }

    public function resetDefaults(SettingsService $settings): void
    {
        $settings->reset(Auth::user());
        $this->loadForm($settings);
        $this->resetErrorBag();

        $this->dispatch('toast', type: 'success', message: 'Semua pengaturan dipulihkan ke nilai bawaan.');
    }

    public function testMidtrans(MidtransClient $midtrans): void
    {
        try {
            $body = $midtrans->status('PING-'.Str::upper(Str::random(10)));
        } catch (MidtransException $e) {
            $this->testTone = 'bad';
            $this->testMessage = $e->getMessage();

            return;
        }

        if ((string) ($body['status_code'] ?? '') === '404') {
            $this->testTone = 'ok';
            $this->testMessage = 'Koneksi ke Midtrans berhasil dan Server Key diterima.';
        } else {
            $this->testTone = 'warn';
            $this->testMessage = 'Midtrans menjawab: '.($body['status_message'] ?? 'tidak diketahui').' (kode '.($body['status_code'] ?? '?').').';
        }
    }

    /** Dipanggil polling untuk menyegarkan detak scheduler. */
    public function refreshInfo(): void
    {
        //
    }

    public function render(SettingsService $settings)
    {
        $saved = $settings->all();
        $current = $settings->coerce($this->form);
        $dirty = $current != $saved;

        $options = [];

        if (! in_array(null, [$current['min_minutes'], $current['max_minutes'], $current['step_minutes']], true)
            && $current['step_minutes'] > 0
            && $settings->crossErrors($current) === []) {
            $options = $settings->durationOptions($current['min_minutes'], $current['max_minutes'], $current['step_minutes']);
        }

        $beat = Cache::get('rental_sweep_last');
        $beatAt = $beat ? Carbon::createFromTimestamp((int) $beat) : null;

        return view('livewire.admin.settings.index', [
            'dirty' => $dirty,
            'options' => $options,
            'stepOptions' => SettingsService::STEP_OPTIONS,
            'beatAt' => $beatAt,
            'beatStale' => ! $beatAt || $beatAt->diffInSeconds(now(), true) > 180,
            'info' => [
                'Lingkungan' => app()->environment(),
                'Zona waktu' => config('app.timezone'),
                'APP_URL' => config('app.url'),
                'Mode Midtrans' => config('midtrans.is_production') ? 'Production' : 'Sandbox',
                'Server Key Midtrans' => filled(config('midtrans.server_key')) ? 'Terisi' : 'Belum diisi',
                'URL notifikasi Midtrans' => config('midtrans.notification_url') ?: 'Memakai pengaturan dashboard Midtrans',
                'Siaran realtime' => (string) config('broadcasting.default'),
                'Antrean' => (string) config('queue.default'),
                'PHP' => PHP_VERSION,
                'Laravel' => app()->version(),
            ],
            'defaults' => $settings->defaults(),
        ]);
    }

    private function loadForm(SettingsService $settings): void
    {
        $this->form = collect($settings->all())->map(fn ($v) => (string) $v)->all();
    }
}