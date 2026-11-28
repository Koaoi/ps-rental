<?php

namespace App\Livewire\Admin\Employees;

use Illuminate\Support\Facades\Auth;

use App\Livewire\AdminComponent;
use App\Livewire\Concerns\WithDataTable;
use App\Models\Role;
use App\Models\User;
use App\Services\EmployeeService;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

#[Layout('layouts.admin')]
#[Title('Pegawai')]
class Index extends AdminComponent
{
    use WithDataTable;

    private const PASSWORD_REGEX = '/^(?=.*[A-Za-z])(?=.*\d).{8,100}$/';

    #[Url(as: 'role', except: '')]
    public string $roleFilter = '';

    #[Url(as: 'status', except: '')]
    public string $statusFilter = '';

    // Form tambah/ubah
    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $email = '';
    public string $role = 'cashier';
    public bool $isActive = true;
    public string $password = '';
    public string $passwordConfirm = '';

    // Reset password
    public ?int $resetId = null;
    public string $newPassword = '';
    public string $newPasswordConfirm = '';

    protected function sortableFields(): array
    {
        return ['name', 'email', 'role', 'created_at'];
    }

    protected function defaultSort(): array
    {
        return ['name', 'asc'];
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'roleFilter', 'statusFilter');
        $this->resetPage();
    }

    // ------------------------------------------------------------ tambah dan ubah

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $user = User::with('role')->findOrFail($id);

        $this->resetForm();
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role->name;
        $this->isActive = $user->is_active;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    public function save(EmployeeService $employees): void
    {
        $this->name = trim($this->name);
        $this->email = Str::lower(trim($this->email));

        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:120', Rule::unique('users', 'email')->ignore($this->editingId)],
            'role' => ['required', Rule::in(['cashier', 'admin'])],
            'isActive' => ['boolean'],
        ];

        if (! $this->editingId) {
            $rules['password'] = ['required', 'string', 'regex:'.self::PASSWORD_REGEX];
            $rules['passwordConfirm'] = ['required', 'same:password'];
        }

        $this->validate($rules, $this->messages());

        try {
            if ($this->editingId) {
                $employees->update(User::findOrFail($this->editingId), [
                    'name' => $this->name,
                    'email' => $this->email,
                    'role' => $this->role,
                    'is_active' => $this->isActive,
                ], Auth::user());
                $message = "Data {$this->name} diperbarui.";
            } else {
                $employees->create([
                    'name' => $this->name,
                    'email' => $this->email,
                    'role' => $this->role,
                    'password' => $this->password,
                    'is_active' => $this->isActive,
                ], Auth::user());
                $message = "Akun {$this->name} dibuat.";
            }
        } catch (ValidationException $e) {
            $this->addError('form', (string) collect($e->errors())->flatten()->first());

            return;
        }

        $this->closeForm();
        $this->dispatch('toast', type: 'success', message: $message);
    }

    // ------------------------------------------------------------ aktif/nonaktif

    public function toggleActive(int $id, EmployeeService $employees): void
    {
        $user = User::find($id);

        if (! $user) {
            $this->dispatch('toast', type: 'error', message: 'Akun tidak ditemukan.');

            return;
        }

        $activate = ! $user->is_active;

        try {
            $employees->setActive($user, $activate, Auth::user());
        } catch (ValidationException $e) {
            $this->dispatch('toast', type: 'error', message: (string) collect($e->errors())->flatten()->first());

            return;
        }

        $this->dispatch('toast', type: 'success',
            message: $activate ? "{$user->name} diaktifkan." : "{$user->name} dinonaktifkan dan akses API dicabut.");
    }

    // ------------------------------------------------------------ reset password

    public function openReset(int $id): void
    {
        $this->resetId = User::findOrFail($id)->id;
        $this->reset('newPassword', 'newPasswordConfirm');
        $this->resetErrorBag();
    }

    public function closeReset(): void
    {
        $this->resetId = null;
        $this->reset('newPassword', 'newPasswordConfirm');
        $this->resetErrorBag();
    }

    public function saveReset(EmployeeService $employees): void
    {
        $this->validate([
            'newPassword' => ['required', 'string', 'regex:'.self::PASSWORD_REGEX],
            'newPasswordConfirm' => ['required', 'same:newPassword'],
        ], $this->messages());

        $user = User::findOrFail($this->resetId);

        $employees->resetPassword($user, $this->newPassword, Auth::user());

        $this->closeReset();
        $this->dispatch('toast', type: 'success',
            message: "Password {$user->name} direset dan semua sesi API-nya dicabut.");
    }

    // ------------------------------------------------------------ render

    public function render()
    {
        [$field, $direction] = $this->sortState();

        $query = User::query()
            ->with('role')
            ->when($this->searchTerm() !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('name', 'like', $this->likeTerm())->orWhere('email', 'like', $this->likeTerm())
            ))
            ->when(in_array($this->roleFilter, ['cashier', 'admin'], true),
                fn ($q) => $q->whereHas('role', fn ($r) => $r->where('name', $this->roleFilter)))
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false));

        match ($field) {
            'email' => $query->orderBy('email', $direction),
            'role' => $query->orderBy(Role::select('name')->whereColumn('roles.id', 'users.role_id'), $direction),
            'created_at' => $query->orderBy('created_at', $direction),
            default => $query->orderBy('name', $direction),
        };

        $query->orderBy('id');

        return view('livewire.admin.employees.index', [
            'users' => $this->paginateRows($query),
            'sort' => [$field, $direction],
            'meId' => Auth::id(),
            'resetUser' => $this->resetId ? User::find($this->resetId) : null,
        ]);
    }

    private function messages(): array
    {
        return [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah dipakai akun lain.',
            'role.in' => 'Role tidak valid.',
            'password.required' => 'Password wajib diisi.',
            'password.regex' => 'Password minimal 8 karakter dan mengandung huruf dan angka.',
            'passwordConfirm.required' => 'Ulangi password.',
            'passwordConfirm.same' => 'Konfirmasi password tidak sama.',
            'newPassword.required' => 'Password baru wajib diisi.',
            'newPassword.regex' => 'Password minimal 8 karakter dan mengandung huruf dan angka.',
            'newPasswordConfirm.required' => 'Ulangi password baru.',
            'newPasswordConfirm.same' => 'Konfirmasi password tidak sama.',
        ];
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'email', 'role', 'isActive', 'password', 'passwordConfirm');
        $this->resetErrorBag();
    }
}