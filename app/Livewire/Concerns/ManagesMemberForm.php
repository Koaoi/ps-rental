<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Auth;

use App\Models\Member;
use App\Services\MemberService;
use App\Support\Phone;
use Illuminate\Validation\Rule;

/** Form tambah/ubah member yang dipakai bersama oleh daftar dan halaman detail. */
trait ManagesMemberForm
{
    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $whatsapp = '';
    public string $email = '';
    public string $birthDate = '';
    public bool $isActive = true;

    public function openCreate(): void
    {
        $this->resetMemberForm();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $member = Member::findOrFail($id);

        $this->resetMemberForm();
        $this->editingId = $member->id;
        $this->name = $member->name;
        $this->whatsapp = $member->whatsapp;
        $this->email = (string) $member->email;
        $this->birthDate = $member->birth_date?->toDateString() ?? '';
        $this->isActive = $member->is_active;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetMemberForm();
    }

    public function saveMember(MemberService $members): void
    {
        $this->name = trim($this->name);
        $this->email = trim($this->email);
        $this->whatsapp = Phone::normalize($this->whatsapp) ?? trim($this->whatsapp);

        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'whatsapp' => ['required', 'string', 'regex:/^62\d{8,13}$/',
                Rule::unique('members', 'whatsapp')->ignore($this->editingId)],
            'email' => ['nullable', 'email', 'max:120'],
            'birthDate' => ['nullable', 'date', 'before:today'],
            'isActive' => ['boolean'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'name.max' => 'Nama maksimal 100 karakter.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890.',
            'whatsapp.unique' => 'Nomor WhatsApp sudah terdaftar.',
            'email.email' => 'Format email tidak valid.',
            'birthDate.date' => 'Tanggal lahir tidak valid.',
            'birthDate.before' => 'Tanggal lahir harus sebelum hari ini.',
        ]);

        $payload = [
            'name' => $this->name,
            'whatsapp' => $this->whatsapp,
            'email' => $this->email === '' ? null : $this->email,
            'birth_date' => $this->birthDate === '' ? null : $this->birthDate,
        ];

        if ($this->editingId) {
            $members->update(Member::findOrFail($this->editingId), $payload + ['is_active' => $this->isActive], Auth::user());
            $message = "Data {$this->name} diperbarui.";
        } else {
            $created = $members->register($payload, 'admin', Auth::user());
            $message = "Member {$created->member_code} ({$this->name}) terdaftar.";
        }

        $this->closeForm();
        $this->afterMemberSaved();
        $this->dispatch('toast', type: 'success', message: $message);
    }

    /** Kait untuk komponen yang memakai trait ini. */
    protected function afterMemberSaved(): void {}

    private function resetMemberForm(): void
    {
        $this->reset('editingId', 'name', 'whatsapp', 'email', 'birthDate', 'isActive');
        $this->resetErrorBag();
    }
}