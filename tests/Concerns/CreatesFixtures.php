<?php

namespace Tests\Concerns;

use App\Enums\RoleName;
use App\Models\PlaystationType;
use App\Models\Role;
use App\Models\Station;
use App\Models\User;
use App\Services\StationService;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/** Pembuat data uji yang dipakai seluruh test. Selalu lewat service yang sama dengan aplikasi. */
trait CreatesFixtures
{
    protected function makeUser(RoleName $role, array $attributes = []): User
    {
        $suffix = Str::lower(Str::random(8));

        return User::create(array_merge([
            'role_id' => Role::where('name', $role->value)->value('id'),
            'name' => ucfirst($role->value).' '.$suffix,
            'email' => "{$role->value}.{$suffix}@test.local",
            'password' => 'Password1',
            'is_active' => true,
        ], $attributes));
    }

    protected function makeAdmin(array $attributes = []): User
    {
        return $this->makeUser(RoleName::Admin, $attributes);
    }

    protected function makeCashier(array $attributes = []): User
    {
        return $this->makeUser(RoleName::Cashier, $attributes);
    }

    protected function actingAsAdmin(): User
    {
        $user = $this->makeAdmin();
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    protected function actingAsCashier(): User
    {
        $user = $this->makeCashier();
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    /** Tipe PlayStation dengan harga yang sudah berlaku. */
    protected function makePsType(string $name = 'PS4', int $pricePerHour = 10000, bool $active = true): PlaystationType
    {
        $type = PlaystationType::create(['name' => $name, 'is_active' => $active]);

        $type->prices()->create([
            'price_per_hour' => $pricePerHour,
            'effective_from' => now()->subMinute(),
        ]);

        return $type;
    }

    /** Station beserta QR aktifnya, dibuat lewat StationService. */
    protected function makeStation(string $name = 'PS4 Station 01', ?PlaystationType $type = null, array $extra = []): Station
    {
        $type ??= PlaystationType::where('is_active', true)->first() ?? $this->makePsType();

        $station = app(StationService::class)->create(
            ['name' => $name, 'playstation_type_id' => $type->id] + $extra
        );

        return $station->refresh();
    }

    /** Token QR mentah (yang tercetak di QR) dari station. */
    protected function stationToken(Station $station): string
    {
        return $station->activeQrToken()->firstOrFail()->token_encrypted;
    }
}