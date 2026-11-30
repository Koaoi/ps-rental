<?php

namespace Tests\Feature\Api;

use App\Models\PlaystationType;
use App\Models\StationQrToken;
use Illuminate\Support\Str;
use Tests\TestCase;

class StationApiTest extends TestCase
{
    private PlaystationType $type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->type = $this->makePsType('PS4', 10000);
    }

    public function test_admin_membuat_station_dengan_qr_aktif(): void
    {
        $this->actingAsAdmin();

        $res = $this->postJson('/api/v1/admin/stations', [
            'name' => 'PS4 Station 01',
            'playstation_type_id' => $this->type->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'PS4 Station 01')
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.hourly_price', 10000)
            ->assertJsonPath('data.has_price_override', false);

        $this->assertMatchesRegularExpression(
            '#^http://localhost/guest/station/[A-Za-z0-9]{48}$#',
            $res->json('data.qr_url')
        );

        $this->assertDatabaseHas('stations', ['name' => 'PS4 Station 01']);
        $this->assertSame(1, StationQrToken::whereNull('revoked_at')->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'station.created']);
    }

    public function test_validasi_pembuatan_station(): void
    {
        $this->actingAsAdmin();
        $this->makeStation('Ada');
        $inactive = $this->makePsType('PS3', 8000, false);
        $typeId = $this->type->id;

        $cases = [
            'nama kosong' => [['playstation_type_id' => $typeId], 'name'],
            'nama duplikat' => [['name' => 'Ada', 'playstation_type_id' => $typeId], 'name'],
            'tipe tidak ada' => [['name' => 'Baru', 'playstation_type_id' => 9999], 'playstation_type_id'],
            'tipe nonaktif' => [['name' => 'Baru', 'playstation_type_id' => $inactive->id], 'playstation_type_id'],
            'harga khusus negatif' => [['name' => 'Baru', 'playstation_type_id' => $typeId, 'hourly_price_override' => -5], 'hourly_price_override'],
            'status tidak boleh occupied' => [['name' => 'Baru', 'playstation_type_id' => $typeId, 'status' => 'occupied'], 'status'],
        ];

        foreach ($cases as $label => [$payload, $field]) {
            $this->postJson('/api/v1/admin/stations', $payload)
                ->assertStatus(422)
                ->assertJsonValidationErrors($field, responseKey: 'errors');
        }
    }

    public function test_kasir_melihat_station_tanpa_tautan_qr(): void
    {
        $this->makeStation('S1');
        $this->actingAsCashier();

        $this->getJson('/api/v1/stations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'S1')
            ->assertJsonPath('data.0.hourly_price', 10000)
            ->assertJsonMissingPath('data.0.qr_url')
            ->assertJsonStructure(['data', 'server_time']);
    }

    public function test_harga_khusus_station_menggantikan_harga_tipe(): void
    {
        $station = $this->makeStation('S1');
        $this->actingAsAdmin();

        $this->patchJson("/api/v1/admin/stations/{$station->id}", ['hourly_price_override' => 9000])
            ->assertOk()
            ->assertJsonPath('data.hourly_price', 9000)
            ->assertJsonPath('data.has_price_override', true);

        $this->patchJson("/api/v1/admin/stations/{$station->id}", ['hourly_price_override' => null])
            ->assertOk()
            ->assertJsonPath('data.hourly_price', 10000)
            ->assertJsonPath('data.has_price_override', false);
    }

    public function test_harga_terjadwal_berlaku_setelah_waktunya(): void
    {
        $this->makeStation('S1');
        $this->actingAsAdmin();

        $this->postJson("/api/v1/admin/playstation-types/{$this->type->id}/prices", [
            'price_per_hour' => 12000,
            'effective_from' => now()->addHour()->format('Y-m-d H:i:s'),
        ])->assertCreated();

        $this->getJson('/api/v1/stations')->assertJsonPath('data.0.hourly_price', 10000);

        $this->travel(2)->hours();

        $this->getJson('/api/v1/stations')->assertJsonPath('data.0.hourly_price', 12000);
    }

    public function test_station_yang_sedang_dipakai_tidak_bisa_diubah_statusnya_atau_dihapus(): void
    {
        $station = $this->makeStation('S1');
        $station->update(['status' => 'occupied']);
        $this->actingAsAdmin();

        $this->patchJson("/api/v1/admin/stations/{$station->id}", ['status' => 'maintenance'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('station');

        $this->deleteJson("/api/v1/admin/stations/{$station->id}")->assertStatus(409);

        $this->assertNull($station->fresh()->deleted_at);
        $this->assertSame('occupied', $station->fresh()->status->value);
    }

    public function test_hapus_station_mematikan_qr_dan_nama_bisa_dipakai_lagi(): void
    {
        $station = $this->makeStation('S1');
        $oldToken = $this->stationToken($station);

        $this->getJson("/guest/api/station/{$oldToken}")->assertOk();

        $this->actingAsAdmin();

        $this->deleteJson("/api/v1/admin/stations/{$station->id}")->assertOk();

        $this->assertSoftDeleted('stations', ['id' => $station->id]);
        $this->assertSame(0, StationQrToken::where('station_id', $station->id)->whereNull('revoked_at')->count());

        $this->getJson("/guest/api/station/{$oldToken}")
            ->assertNotFound()
            ->assertJsonPath('message', 'QR tidak berlaku.');

        $this->getJson('/api/v1/stations')->assertJsonCount(0, 'data');

        // Dibuat ulang dengan nama yang sama: identitas dan token baru.
        $res = $this->postJson('/api/v1/admin/stations', [
            'name' => 'S1',
            'playstation_type_id' => $this->type->id,
        ])->assertCreated();

        $newToken = Str::afterLast($res->json('data.qr_url'), '/');

        $this->assertNotEquals($station->id, $res->json('data.id'));
        $this->assertNotEquals($oldToken, $newToken);

        $this->getJson("/guest/api/station/{$oldToken}")->assertNotFound();
        $this->getJson("/guest/api/station/{$newToken}")->assertOk();
    }

    public function test_buat_ulang_qr_mencabut_token_lama(): void
    {
        $station = $this->makeStation('S1');
        $oldToken = $this->stationToken($station);
        $this->actingAsAdmin();

        $res = $this->postJson("/api/v1/admin/stations/{$station->id}/regenerate-qr")->assertOk();
        $newToken = Str::afterLast($res->json('data.qr_url'), '/');

        $this->assertNotEquals($oldToken, $newToken);
        $this->getJson("/guest/api/station/{$oldToken}")->assertNotFound();
        $this->getJson("/guest/api/station/{$newToken}")->assertOk();

        $this->assertSame(1, StationQrToken::where('station_id', $station->id)->whereNull('revoked_at')->count());
        $this->assertSame(2, StationQrToken::where('station_id', $station->id)->count());
    }

    public function test_gambar_qr_svg_hanya_untuk_admin(): void
    {
        $station = $this->makeStation('S1');

        $this->actingAsCashier();
        $this->get("/api/v1/admin/stations/{$station->id}/qr")->assertForbidden();

        $this->actingAsAdmin();
        $res = $this->get("/api/v1/admin/stations/{$station->id}/qr")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');

        $this->assertStringContainsString('<svg', $res->getContent());
    }

    public function test_pencarian_dan_filter_station(): void
    {
        $ps5 = $this->makePsType('PS5', 15000);
        $this->makeStation('PS4 Station 01');
        $maintenance = $this->makeStation('PS5 Station 01', $ps5);
        $maintenance->update(['status' => 'maintenance']);

        $this->actingAsAdmin();

        $this->getJson('/api/v1/admin/stations?q=PS5')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'PS5 Station 01');

        $this->getJson('/api/v1/admin/stations?status=maintenance')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/admin/stations?playstation_type_id='.$this->type->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'PS4 Station 01');

        $this->getJson('/api/v1/stations?q=Station')->assertOk()->assertJsonCount(2, 'data');
    }
}