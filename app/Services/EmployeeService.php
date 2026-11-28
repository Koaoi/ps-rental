<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmployeeService
{
    public function __construct(private ActivityLogger $log) {}

    /** @param array{name: string, email: string, role: string, password: string, is_active?: bool} $data */
    public function create(array $data, User $actor): User
    {
        return DB::transaction(function () use ($data, $actor) {
            $user = User::create([
                'role_id' => $this->roleId($data['role']),
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                'password' => $data['password'],
                'is_active' => $data['is_active'] ?? true,
            ]);

            $this->log->record('employee.created', $user, [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $data['role'],
            ], $actor);

            return $user;
        });
    }

    /** @param array{name: string, email: string, role: string, is_active: bool} $data */
    public function update(User $user, array $data, User $actor): User
    {
        return DB::transaction(function () use ($user, $data, $actor) {
            $locked = User::with('role')->lockForUpdate()->findOrFail($user->id);

            $oldRole = $locked->role->name;
            $oldActive = $locked->is_active;
            $newRole = $data['role'] ?? $oldRole;
            $newActive = $data['is_active'] ?? $oldActive;

            $this->guardAdminSafety($locked, $newRole, $newActive, $actor);

            $locked->fill([
                'name' => $data['name'] ?? $locked->name,
                'email' => Str::lower($data['email'] ?? $locked->email),
                'role_id' => $this->roleId($newRole),
                'is_active' => $newActive,
            ])->save();

            // Perubahan role atau penonaktifan memutus akses API yang sedang berjalan.
            if ($newRole !== $oldRole || ($oldActive && ! $newActive)) {
                $locked->tokens()->delete();
            }

            $this->log->record('employee.updated', $locked, ['name' => $locked->name] + $locked->getChanges(), $actor);

            return $locked;
        });
    }

    public function setActive(User $user, bool $active, User $actor): User
    {
        return DB::transaction(function () use ($user, $active, $actor) {
            $locked = User::with('role')->lockForUpdate()->findOrFail($user->id);

            if ($locked->is_active === $active) {
                return $locked;
            }

            $this->guardAdminSafety($locked, $locked->role->name, $active, $actor);

            $locked->forceFill(['is_active' => $active])->save();

            if (! $active) {
                $locked->tokens()->delete();
            }

            $this->log->record($active ? 'employee.activated' : 'employee.deactivated', $locked, [
                'name' => $locked->name,
            ], $actor);

            return $locked;
        });
    }

    public function resetPassword(User $user, string $password, User $actor): void
    {
        DB::transaction(function () use ($user, $password, $actor) {
            $locked = User::lockForUpdate()->findOrFail($user->id);

            $locked->forceFill(['password' => $password])->save(); // di-hash oleh cast model
            $locked->tokens()->delete();

            // Password sengaja tidak dicatat.
            $this->log->record('employee.password_reset', $locked, ['name' => $locked->name], $actor);
        });
    }

    /** Admin tidak boleh kehilangan akses sendiri, dan harus tersisa minimal satu admin aktif. */
    private function guardAdminSafety(User $target, string $newRole, bool $newActive, User $actor): void
    {
        $isActiveAdmin = $target->role->name === RoleName::Admin->value && $target->is_active;
        $losesAdmin = $isActiveAdmin && ($newRole !== RoleName::Admin->value || ! $newActive);

        if (! $losesAdmin) {
            return;
        }

        if ($target->id === $actor->id) {
            throw ValidationException::withMessages([
                'employee' => 'Anda tidak dapat menonaktifkan atau menurunkan akun Anda sendiri.',
            ]);
        }

        $otherAdmins = User::whereHas('role', fn ($q) => $q->where('name', RoleName::Admin->value))
            ->where('is_active', true)
            ->where('id', '!=', $target->id)
            ->lockForUpdate()
            ->count();

        if ($otherAdmins < 1) {
            throw ValidationException::withMessages([
                'employee' => 'Harus tersisa minimal satu admin aktif.',
            ]);
        }
    }

    private function roleId(string $name): int
    {
        $id = Role::where('name', $name)->value('id');

        if (! $id) {
            throw ValidationException::withMessages(['role' => 'Role tidak valid.']);
        }

        return (int) $id;
    }
}