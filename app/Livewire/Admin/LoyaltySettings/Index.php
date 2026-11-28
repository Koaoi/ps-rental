<?php

namespace App\Livewire\Admin\LoyaltySettings;

use Illuminate\Support\Facades\Auth;

use App\Livewire\AdminComponent;
use App\Models\Member;
use App\Models\MemberPointSetting;
use App\Models\PlaystationType;
use App\Models\PointTransaction;
use App\Services\PointSettingService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

#[Layout('layouts.admin')]
#[Title('Pengaturan Poin')]
class Index extends AdminComponent
{
    /** @var array<string, string> id tipe => tarif poin per jam */
    public array $rates = [];

    public function mount(): void
    {
        $this->loadRates();
    }

    public function discard(): void
    {
        $this->loadRates();
        $this->resetErrorBag();
    }

    public function save(PointSettingService $settings): void
    {
        $this->validate([
            'rates' => ['array', 'max:50'],
            'rates.*' => ['required', 'integer', 'min:0', 'max:100000'],
        ], [
            'rates.*.required' => 'Tarif wajib diisi (isi 0 jika tidak ada poin).',
            'rates.*.integer' => 'Tarif harus berupa bilangan bulat.',
            'rates.*.min' => 'Tarif tidak boleh negatif.',
            'rates.*.max' => 'Tarif terlalu besar.',
        ]);

        $types = PlaystationType::get()->keyBy('id');
        $saved = MemberPointSetting::pluck('points_per_hour', 'playstation_type_id');
        $changed = 0;

        foreach ($this->rates as $typeId => $value) {
            $type = $types->get((int) $typeId); // kunci tak dikenal diabaikan

            if (! $type || (int) $saved->get($type->id, 0) === (int) $value) {
                continue;
            }

            $settings->set($type, (int) $value, Auth::user());
            $changed++;
        }

        $this->loadRates();

        $this->dispatch('toast', type: 'success',
            message: $changed > 0 ? "Tarif poin disimpan ({$changed} tipe diubah)." : 'Tidak ada perubahan.');
    }

    public function render()
    {
        $saved = MemberPointSetting::pluck('points_per_hour', 'playstation_type_id');
        $since = now()->subDays(30);

        $types = PlaystationType::orderBy('name')->get()->map(function (PlaystationType $type) use ($saved) {
            $input = $this->rates[(string) $type->id] ?? '0';

            return [
                'type' => $type,
                'saved' => (int) $saved->get($type->id, 0),
                'input' => $input,
                'valid' => preg_match('/^\d{1,6}$/', trim((string) $input)) === 1,
            ];
        });

        $dirty = $types->contains(fn ($row) => $row['valid'] ? (int) $row['input'] !== $row['saved'] : true);

        return view('livewire.admin.loyalty-settings.index', [
            'rows' => $types,
            'dirty' => $dirty,
            'circulating' => (int) Member::sum('total_points'),
            'activeMembers' => Member::where('is_active', true)->count(),
            'earned30' => (int) PointTransaction::where('type', 'earn')->where('created_at', '>=', $since)->sum('points'),
            'spent30' => (int) abs(PointTransaction::where('type', 'redeem')->where('created_at', '>=', $since)->sum('points')),
        ]);
    }

    private function loadRates(): void
    {
        $saved = MemberPointSetting::pluck('points_per_hour', 'playstation_type_id');

        $this->rates = PlaystationType::orderBy('name')->get()
            ->mapWithKeys(fn ($type) => [(string) $type->id => (string) $saved->get($type->id, 0)])
            ->all();
    }
}