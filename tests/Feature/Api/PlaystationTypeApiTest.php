<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class PlaystationTypeApiTest extends TestCase
{
    public function test_admin_membuat_dan_mengubah_tipe(): void
    {
        $this->actingAsAdmin();

        $id = $this->postJson('/api/v1/admin/playstation-types', ['name' => 'PS3'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'PS3')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.current_price', null)
            ->json('data.id');

        $this->postJson('/api/v1/admin/playstation-types', ['name' => 'PS3'])
            ->assertStatus(422)->assertJsonValidationErrors('name');

        $this->patchJson("/api/v1/admin/playstation-types/{$id}", ['name' => 'PS3 Slim', 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.name', 'PS3 Slim')
            ->assertJsonPath('data.is_active', false);
    }

    public function test_harga_baru_langsung_berlaku_dan_tercatat_di_riwayat(): void
    {
        $this->actingAsAdmin();
        $type = $this->makePsType('PS4', 10000);

        $this->postJson("/api/v1/admin/playstation-types/{$type->id}/prices", ['price_per_hour' => 12000])
            ->assertCreated()
            ->assertJsonPath('data.price_per_hour', 12000);

        $this->getJson('/api/v1/admin/playstation-types')
            ->assertOk()
            ->assertJsonPath('data.0.current_price', 12000);

        $this->getJson("/api/v1/admin/playstation-types/{$type->id}/prices")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertDatabaseHas('activity_logs', ['action' => 'rental_price.created']);
    }

    public function test_validasi_harga(): void
    {
        $this->actingAsAdmin();
        $type = $this->makePsType();

        $this->postJson("/api/v1/admin/playstation-types/{$type->id}/prices", ['price_per_hour' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('price_per_hour');

        $this->postJson("/api/v1/admin/playstation-types/{$type->id}/prices", [
            'price_per_hour' => 9000,
            'effective_from' => now()->subDay()->format('Y-m-d H:i:s'),
        ])->assertStatus(422)->assertJsonValidationErrors('effective_from');
    }

    public function test_kasir_tidak_boleh_mengatur_harga(): void
    {
        $this->actingAsCashier();
        $type = $this->makePsType();

        $this->postJson("/api/v1/admin/playstation-types/{$type->id}/prices", ['price_per_hour' => 1])->assertForbidden();
    }
}