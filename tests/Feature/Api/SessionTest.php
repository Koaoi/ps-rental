<?php

namespace Tests\Feature\Api;

use App\Models\Payment;
use App\Models\RentalSession;
use App\Models\RentalSessionExtension;
use App\Models\Station;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\CreatesRentals;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use CreatesRentals;

    private Station $station;

    protected function setUp(): void
    {
        parent::setUp();

        $this->station = $this->makeStation('PS4 Station 01', $this->makePsType('PS4', 10000));
        $this->actingAsCashier();
    }

    private function extend(int $sessionId, mixed $minutes = 30)
    {
        return $this->postJson("/api/v1/sessions/{$sessionId}/extend", ['duration_minutes' => $minutes]);
    }

    public function test_perpanjangan_baru_berlaku_setelah_dibayar(): void
    {
        $this->freezeTime();
        $session = $this->startSessionFor($this->station, 60);
        $originalEnd = $session->ends_at->copy();

        $res = $this->extend($session->id, 30)
            ->assertCreated()
            ->assertJsonPath('data.type', 'extension')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_amount', 5000)
            ->assertJsonPath('data.session_id', $session->id);

        $extensionId = $res->json('data.id');

        // Belum dibayar: sesi belum berubah.
        $this->getJson("/api/v1/sessions/{$session->id}")
            ->assertOk()
            ->assertJsonPath('data.total_minutes', 60)
            ->assertJsonPath('data.remaining_seconds', 3600);

        $this->postJson("/api/v1/rentals/{$extensionId}/pay-cash", ['received' => 5000])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');

        $this->getJson("/api/v1/sessions/{$session->id}")
            ->assertOk()
            ->assertJsonPath('data.total_minutes', 90)
            ->assertJsonPath('data.remaining_seconds', 5400)
            ->assertJsonCount(1, 'data.extensions')
            ->assertJsonPath('data.extensions.0.minutes_added', 30);

        $history = $this->getJson("/api/v1/sessions/{$session->id}/history")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertSame($originalEnd->getTimestamp(), \Carbon\Carbon::parse($history->json('data.0.previous_ends_at'))->getTimestamp());
        $this->assertSame($originalEnd->copy()->addMinutes(30)->getTimestamp(), \Carbon\Carbon::parse($history->json('data.0.new_ends_at'))->getTimestamp());

        $this->assertDatabaseHas('rental_session_extensions', ['rental_session_id' => $session->id, 'minutes_added' => 30]);
        $this->assertSame('occupied', $this->station->fresh()->status->value);
        $this->assertDatabaseHas('activity_logs', ['action' => 'session.extended']);
    }

    public function test_perpanjangan_memakai_tarif_yang_terkunci_di_sesi(): void
    {
        $session = $this->startSessionFor($this->station, 60);

        $this->station->type->prices()->create(['price_per_hour' => 20000, 'effective_from' => now()->subSecond()]);

        $this->getJson('/api/v1/stations')->assertJsonPath('data.0.hourly_price', 20000);

        $this->extend($session->id, 30)
            ->assertCreated()
            ->assertJsonPath('data.hourly_price', 10000)
            ->assertJsonPath('data.total_amount', 5000);
    }

    public function test_perpanjangan_tidak_bisa_dibayar_dua_kali(): void
    {
        $session = $this->startSessionFor($this->station, 60);
        $extensionId = $this->extend($session->id, 30)->json('data.id');

        $this->postJson("/api/v1/rentals/{$extensionId}/pay-cash", ['received' => 5000])->assertOk();

        $this->postJson("/api/v1/rentals/{$extensionId}/pay-cash", ['received' => 5000])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Transaksi sudah berstatus paid.');

        $this->assertSame(90, $session->fresh()->total_minutes);
        $this->assertSame(1, RentalSessionExtension::count());
    }

    public function test_perpanjangan_ditolak_untuk_durasi_tidak_valid_dan_sesi_yang_sudah_selesai(): void
    {
        $session = $this->startSessionFor($this->station, 60);

        foreach ([0, 45, 'abc', 800] as $bad) {
            $this->extend($session->id, $bad)
                ->assertStatus(422)->assertJsonValidationErrors('duration_minutes');
        }

        $this->postJson("/api/v1/sessions/{$session->id}/end")->assertOk();

        $this->extend($session->id, 30)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Sesi sudah berakhir. Buat rental baru.');
    }

    public function test_perpanjangan_tidak_diterima_bila_sesi_berakhir_sebelum_dibayar(): void
    {
        $session = $this->startSessionFor($this->station, 30);

        $this->travel(25)->minutes();
        $extensionId = $this->extend($session->id, 30)->assertCreated()->json('data.id');

        // Sesi 30 menit sudah lewat, tetapi tahanan transaksi (10 menit) masih hidup.
        $this->travel(6)->minutes();

        $this->postJson("/api/v1/rentals/{$extensionId}/pay-cash", ['received' => 5000])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Sesi yang akan diperpanjang sudah berakhir.');

        $this->assertDatabaseHas('rental_transactions', ['id' => $extensionId, 'status' => 'pending']);
        $this->assertSame(0, RentalSessionExtension::count());
        $this->assertSame(1, Payment::count());   // hanya pembayaran rental awal, tidak ada uang masuk untuk perpanjangan
    }

    public function test_kasir_mengakhiri_sesi_lebih_awal_tanpa_refund(): void
    {
        $this->freezeTime();
        $session = $this->startSessionFor($this->station, 60);

        $this->travel(20)->minutes();

        $this->postJson("/api/v1/sessions/{$session->id}/end")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.end_reason', 'manual')
            ->assertJsonPath('data.remaining_seconds', 0);

        $fresh = $session->fresh();

        $this->assertSame(now()->getTimestamp(), $fresh->ended_at->getTimestamp());
        $this->assertNotNull($fresh->ended_by);
        $this->assertSame('available', $this->station->fresh()->status->value);
        $this->assertSame(10000, (int) Payment::where('status', 'paid')->sum('amount'));   // tidak ada refund

        $this->postJson("/api/v1/sessions/{$session->id}/end")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Sesi sudah selesai.');

        // Station langsung bisa disewa lagi.
        $this->postJson('/api/v1/rentals', ['station_id' => $this->station->id, 'duration_minutes' => 30])->assertCreated();
    }

    public function test_sesi_yang_habis_ditutup_otomatis_saat_station_dibaca(): void
    {
        $session = $this->startSessionFor($this->station, 30);

        $this->travel(31)->minutes();

        $this->getJson('/api/v1/stations')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'available')
            ->assertJsonPath('data.0.session', null);

        $fresh = $session->fresh();

        $this->assertSame('completed', $fresh->status->value);
        $this->assertSame('expired', $fresh->end_reason->value);
        $this->assertTrue($fresh->ended_at->equalTo($fresh->ends_at));
        $this->assertNull($fresh->ended_by);
    }

    public function test_perintah_sweep_menutup_sesi_dan_mengkedaluwarsakan_tahanan(): void
    {
        $session = $this->startSessionFor($this->station, 30);
        $other = $this->makeStation('PS4 Station 02');
        $pending = $this->makePendingRental($other, 60);

        $this->travel(31)->minutes();

        $this->artisan('rental:sweep')
            ->expectsOutputToContain('Sesi ditutup: 1')
            ->expectsOutputToContain('rental kedaluwarsa: 1')
            ->assertExitCode(0);

        $this->assertSame('completed', $session->fresh()->status->value);
        $this->assertSame('expired', $pending->fresh()->status->value);
        $this->assertNotNull(Cache::get('rental_sweep_last'));
    }

    public function test_daftar_sesi_dapat_disaring_menurut_status(): void
    {
        $this->startSessionFor($this->station, 60);

        $second = $this->makeStation('PS4 Station 02');
        $done = $this->startSessionFor($second, 30);
        $this->postJson("/api/v1/sessions/{$done->id}/end")->assertOk();

        $this->getJson('/api/v1/sessions?status=active')->assertOk()->assertJsonCount(1, 'data')->assertJsonStructure(['data', 'server_time']);
        $this->getJson('/api/v1/sessions?status=completed')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/sessions')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/sessions?status=ngawur')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_pelanggan_melihat_sisa_waktu_dari_waktu_server(): void
    {
        $this->freezeTime();
        $token = $this->stationToken($this->station);
        $this->startSessionFor($this->station, 60);

        $this->getJson("/guest/api/station/{$token}")
            ->assertOk()
            ->assertJsonPath('data.status', 'occupied')
            ->assertJsonPath('data.session.total_minutes', 60)
            ->assertJsonPath('data.session.remaining_seconds', 3600);

        $this->travel(10)->minutes();

        $this->getJson("/guest/api/station/{$token}")
            ->assertJsonPath('data.session.remaining_seconds', 3000);

        $this->travel(51)->minutes();

        $this->getJson("/guest/api/station/{$token}")
            ->assertOk()
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.session', null);
    }

    public function test_kasir_melihat_sesi_aktif_di_daftar_station(): void
    {
        $this->freezeTime();
        $this->startSessionFor($this->station, 60);

        $this->getJson('/api/v1/stations')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'occupied')
            ->assertJsonPath('data.0.session.status', 'active')
            ->assertJsonPath('data.0.session.remaining_seconds', 3600)
            ->assertJsonPath('data.0.hold', null);

        $this->assertSame(1, RentalSession::where('status', 'active')->count());
    }
}