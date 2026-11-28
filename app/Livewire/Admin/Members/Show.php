<?php

namespace App\Livewire\Admin\Members;

use Illuminate\Support\Facades\Auth;

use App\Livewire\AdminComponent;
use App\Livewire\Concerns\ManagesMemberForm;
use App\Models\Member;
use App\Models\PointTransaction;
use App\Models\RentalSession;
use App\Models\RewardRedemption;
use App\Services\MemberService;
use App\Services\PointService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('Detail Member')]
class Show extends AdminComponent
{
    use ManagesMemberForm, WithPagination;

    #[Locked]
    public int $memberId = 0;

    public bool $showAdjust = false;
    public string $adjustPoints = '';
    public string $adjustNote = '';

    public function mount(Member $member): void
    {
        $this->memberId = $member->id;
    }

    public function paginationView(): string
    {
        return 'pagination.admin';
    }

    public function toggleActive(MemberService $members): void
    {
        $member = Member::findOrFail($this->memberId);
        $activate = ! $member->is_active;

        $members->update($member, ['is_active' => $activate], Auth::user());

        $this->dispatch('toast', type: 'success',
            message: $activate ? "{$member->name} diaktifkan." : "{$member->name} dinonaktifkan.");
    }

    public function openAdjust(): void
    {
        $this->reset('adjustPoints', 'adjustNote');
        $this->resetErrorBag();
        $this->showAdjust = true;
    }

    public function closeAdjust(): void
    {
        $this->showAdjust = false;
        $this->reset('adjustPoints', 'adjustNote');
        $this->resetErrorBag();
    }

    public function saveAdjust(PointService $points): void
    {
        $this->adjustPoints = trim($this->adjustPoints);
        $this->adjustNote = trim($this->adjustNote);

        $this->validate([
            'adjustPoints' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'],
            'adjustNote' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'adjustPoints.required' => 'Jumlah poin wajib diisi.',
            'adjustPoints.integer' => 'Jumlah poin harus berupa bilangan bulat (boleh negatif).',
            'adjustPoints.not_in' => 'Jumlah poin tidak boleh 0.',
            'adjustPoints.between' => 'Jumlah poin di luar batas yang diizinkan.',
            'adjustNote.required' => 'Catatan wajib diisi sebagai alasan penyesuaian.',
            'adjustNote.min' => 'Catatan minimal 3 karakter.',
        ]);

        $member = Member::findOrFail($this->memberId);

        try {
            $points->adjust($member, (int) $this->adjustPoints, $this->adjustNote, Auth::user());
        } catch (ValidationException $e) {
            $this->addError('adjustPoints', (string) collect($e->errors())->flatten()->first());

            return;
        }

        $delta = (int) $this->adjustPoints;
        $this->closeAdjust();
        $this->resetPage();
        $this->dispatch('toast', type: 'success',
            message: 'Poin disesuaikan ('.($delta > 0 ? '+' : '').$delta.').');
    }

    public function render()
    {
        $member = Member::findOrFail($this->memberId);

        $ledger = PointTransaction::where('member_id', $member->id)
            ->selectRaw("COALESCE(SUM(points), 0) AS net,
                         COALESCE(SUM(CASE WHEN type = 'earn' THEN points ELSE 0 END), 0) AS earned,
                         COALESCE(SUM(CASE WHEN type = 'redeem' THEN -points ELSE 0 END), 0) AS spent,
                         COALESCE(SUM(CASE WHEN type = 'adjust' THEN points ELSE 0 END), 0) AS adjusted")
            ->first();

        return view('livewire.admin.members.show', [
            'member' => $member,
            'ledger' => $ledger,
            'history' => PointTransaction::where('member_id', $member->id)->orderByDesc('id')->paginate(10),
            'redemptions' => RewardRedemption::where('member_id', $member->id)->orderByDesc('id')->limit(10)->get(),
            'sessionCount' => RentalSession::where('member_id', $member->id)->count(),
        ]);
    }
}