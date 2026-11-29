<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan sistem di database yang menimpa konfigurasi saat aplikasi mulai.
 * Kode lain tetap membaca config(...) seperti biasa.
 */
class SettingsService
{
    private const CACHE_KEY = 'app_settings.v1';

    /** Setting => kunci konfigurasi yang ditimpa. */
    private const CONFIG_MAP = [
        'business_name' => 'app.name',
        'hold_minutes' => 'rental.hold_minutes',
        'qris_minutes' => 'rental.qris_minutes',
        'food_qris_minutes' => 'food.qris_minutes',
        'min_minutes' => 'rental.min_minutes',
        'max_minutes' => 'rental.max_minutes',
        'step_minutes' => 'rental.step_minutes',
    ];

    public const STRING_KEYS = ['business_name', 'business_address', 'business_phone'];

    public const INT_KEYS = ['hold_minutes', 'qris_minutes', 'food_qris_minutes', 'min_minutes', 'max_minutes', 'step_minutes'];

    public const STEP_OPTIONS = [5, 10, 15, 20, 30, 60];

    private const RANGES = [
        'hold_minutes' => [5, 60],
        'qris_minutes' => [5, 60],
        'food_qris_minutes' => [5, 120],
        'min_minutes' => [5, 1440],
        'max_minutes' => [5, 1440],
    ];

    private const LABELS = [
        'hold_minutes' => 'Masa penahanan station',
        'qris_minutes' => 'Masa berlaku QRIS rental',
        'food_qris_minutes' => 'Masa berlaku QRIS pesanan',
        'min_minutes' => 'Durasi minimum',
        'max_minutes' => 'Durasi maksimum',
        'step_minutes' => 'Kelipatan durasi',
    ];

    /** Nilai bawaan (dari konfigurasi dan .env) sebelum ditimpa. Dicatat sekali. */
    private static ?array $originals = null;

    public function __construct(private ActivityLogger $log) {}

    public function defaults(): array
    {
        return self::$originals ??= [
            'business_name' => (string) config('app.name'),
            'business_address' => '',
            'business_phone' => '',
            'hold_minutes' => (int) config('rental.hold_minutes'),
            'qris_minutes' => (int) config('rental.qris_minutes'),
            'food_qris_minutes' => (int) config('food.qris_minutes'),
            'min_minutes' => (int) config('rental.min_minutes'),
            'max_minutes' => (int) config('rental.max_minutes'),
            'step_minutes' => (int) config('rental.step_minutes'),
        ];
    }

    /** Nilai berlaku: bawaan ditimpa isi database, dengan pengaman bila isinya tidak masuk akal. */
    public function all(): array
    {
        $defaults = $this->defaults();
        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => AppSetting::pluck('value', 'key')->all());

        $values = $defaults;

        foreach ($defaults as $key => $default) {
            if (! array_key_exists($key, $stored) || $stored[$key] === null) {
                continue;
            }

            $values[$key] = in_array($key, self::INT_KEYS, true) ? (int) $stored[$key] : (string) $stored[$key];
        }

        // Nilai di luar rentang kembali ke bawaan.
        foreach (self::RANGES as $key => [$min, $max]) {
            if ($values[$key] < $min || $values[$key] > $max) {
                $values[$key] = $defaults[$key];
            }
        }

        if (! in_array($values['step_minutes'], self::STEP_OPTIONS, true)) {
            $values['step_minutes'] = $defaults['step_minutes'];
        }

        if (trim($values['business_name']) === '') {
            $values['business_name'] = $defaults['business_name'];
        }

        if ($this->crossErrors($values) !== []) {
            foreach (['min_minutes', 'max_minutes', 'step_minutes'] as $key) {
                $values[$key] = $defaults[$key];
            }
        }

        return $values;
    }

    /** Terapkan ke konfigurasi proses ini. Dipanggil saat aplikasi mulai dan setelah perubahan. */
    public function apply(): void
    {
        $this->defaults(); // catat nilai bawaan sebelum ditimpa

        foreach ($this->all() as $key => $value) {
            if (isset(self::CONFIG_MAP[$key])) {
                config([self::CONFIG_MAP[$key] => $value]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, array{from: mixed, to: mixed}> pengaturan yang berubah
     */
    public function update(array $input, User $actor): array
    {
        $changes = DB::transaction(function () use ($input, $actor) {
            $current = $this->all();
            $changes = [];

            foreach (array_keys($this->defaults()) as $key) {
                if (! array_key_exists($key, $input)) {
                    continue;
                }

                $new = in_array($key, self::INT_KEYS, true) ? (int) $input[$key] : trim((string) $input[$key]);

                if ($new !== $current[$key]) {
                    $changes[$key] = ['from' => $current[$key], 'to' => $new];
                }
            }

            foreach ($changes as $key => $change) {
                AppSetting::updateOrCreate(['key' => $key], ['value' => (string) $change['to'], 'updated_by' => $actor->id]);
            }

            if ($changes !== []) {
                $this->log->record('settings.updated', null, ['name' => 'Pengaturan sistem', 'changes' => $changes], $actor);
            }

            return $changes;
        });

        $this->refresh();

        return $changes;
    }

    public function reset(User $actor): void
    {
        DB::transaction(function () use ($actor) {
            AppSetting::query()->delete();
            $this->log->record('settings.reset', null, ['name' => 'Pengaturan sistem'], $actor);
        });

        $this->refresh();
    }

    private function refresh(): void
    {
        // Setelah commit agar proses lain tidak sempat menyimpan data lama ke cache.
        DB::afterCommit(function () {
            Cache::forget(self::CACHE_KEY);
            $this->apply();
        });
    }

    /** Ubah isian formulir menjadi nilai bertipe. Bilangan tidak valid menjadi null. */
    public function coerce(array $form): array
    {
        $out = [];

        foreach (array_keys($this->defaults()) as $key) {
            $raw = trim((string) ($form[$key] ?? ''));

            $out[$key] = in_array($key, self::INT_KEYS, true)
                ? (preg_match('/^\d{1,5}$/', $raw) === 1 ? (int) $raw : null)
                : $raw;
        }

        return $out;
    }

    /** Aturan antar-kolom untuk durasi rental. @return array<string, string> kunci => pesan */
    public function crossErrors(array $values): array
    {
        $step = (int) ($values['step_minutes'] ?? 0);
        $min = (int) ($values['min_minutes'] ?? 0);
        $max = (int) ($values['max_minutes'] ?? 0);
        $errors = [];

        if ($step > 0 && $min % $step !== 0) {
            $errors['min_minutes'] = "Durasi minimum harus kelipatan {$step} menit.";
        }

        if ($step > 0 && $max % $step !== 0) {
            $errors['max_minutes'] = "Durasi maksimum harus kelipatan {$step} menit.";
        }

        if ($min > $max && ! isset($errors['max_minutes'])) {
            $errors['max_minutes'] = 'Durasi maksimum harus lebih besar atau sama dengan durasi minimum.';
        }

        return $errors;
    }

    /** @return list<int> pilihan durasi yang akan tersedia di aplikasi kasir */
    public function durationOptions(int $min, int $max, int $step): array
    {
        $options = [];

        for ($d = $min; $d <= $max && count($options) < 500; $d += $step) {
            $options[] = $d;
        }

        return $options;
    }

    public function rules(string $prefix = ''): array
    {
        $rules = [
            "{$prefix}business_name" => ['required', 'string', 'min:2', 'max:60', 'regex:/^[^\x00-\x1F\x7F]+$/u'],
            "{$prefix}business_address" => ['nullable', 'string', 'max:200'],
            "{$prefix}business_phone" => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{5,30}$/'],
            "{$prefix}step_minutes" => ['required', 'integer', 'in:'.implode(',', self::STEP_OPTIONS)],
        ];

        foreach (self::RANGES as $key => [$min, $max]) {
            $rules["{$prefix}{$key}"] = ['required', 'integer', "between:{$min},{$max}"];
        }

        return $rules;
    }

    public function messages(string $prefix = ''): array
    {
        $m = [
            "{$prefix}business_name.required" => 'Nama usaha wajib diisi.',
            "{$prefix}business_name.min" => 'Nama usaha minimal 2 karakter.',
            "{$prefix}business_name.max" => 'Nama usaha maksimal 60 karakter.',
            "{$prefix}business_name.regex" => 'Nama usaha tidak boleh berisi karakter kontrol.',
            "{$prefix}business_address.max" => 'Alamat maksimal 200 karakter.',
            "{$prefix}business_phone.max" => 'Nomor telepon maksimal 30 karakter.',
            "{$prefix}business_phone.regex" => 'Nomor telepon hanya boleh berisi angka, spasi, +, -, dan tanda kurung.',
        ];

        foreach (self::LABELS as $key => $label) {
            $m["{$prefix}{$key}.required"] = "{$label} wajib diisi.";
            $m["{$prefix}{$key}.integer"] = "{$label} harus berupa bilangan bulat.";
            $m["{$prefix}{$key}.between"] = "{$label} harus antara :min dan :max menit.";
            $m["{$prefix}{$key}.in"] = "{$label} harus salah satu dari ".implode(', ', self::STEP_OPTIONS).' menit.';
        }

        return $m;
    }
}