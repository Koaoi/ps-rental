<?php

namespace Tests\Feature\Guest;

use Tests\TestCase;

class GuestStationTest extends TestCase
{
    public function test_token_valid_menampilkan_data_minimal_tanpa_id_database(): void
    {
        $station = $this->makeStation('S1');
        $token = $this->stationToken($station);

        $this->getJson("/guest/api/station/{$token}")
            ->assertOk()
            ->assertJsonPath('data.name', 'S1')
            ->assertJsonPath('data.type', 'PS4')
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.session', null)
            ->assertJsonStructure(['data' => ['server_time']])
            ->assertJsonMissingPath('data.id');
    }

    public function test_token_tidak_dikenal_ditolak_404(): void
    {
        $this->getJson('/guest/api/station/token-ngawur')
            ->assertNotFound()
            ->assertJsonPath('message', 'QR tidak berlaku.');
    }

    public function test_endpoint_guest_dibatasi_enam_puluh_permintaan_per_menit(): void
    {
        $token = $this->stationToken($this->makeStation('S1'));

        for ($i = 0; $i < 60; $i++) {
            $this->getJson("/guest/api/station/{$token}")->assertOk();
        }

        $this->getJson("/guest/api/station/{$token}")->assertStatus(429);
    }
}