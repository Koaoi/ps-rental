<?php

namespace Tests\Feature\Api;

use App\Models\Member;
use App\Models\PlaystationType;
use App\Models\Station;
use Carbon\Carbon;
use Tests\Concerns\CreatesRentals;
use Tests\TestCase;

class RentalCreationTest extends TestCase
{
    use CreatesRentals;

    private Station $station;

    protected function setUp(): void
    {
        parent::setUp();

        $this->station = $this->makeStation('PS4 Station 01', $this->makePsType('PS4', 10000));
        $this->actingAsCashier();
    }

    private function store(array $payload = [], ?Station $station = null)
    {
        return $this->postJson('/api/v1/rentals', $payload + [
            'station_id' => ($station ?? $this->station)->id,
            'duration_minutes' => 60,
        ]);
    }

    public function test_membuat_rental_menghitung_harga_di_server_dan_menahan_station(): void
    {
        $this->freezeTime();

        $res = $this->store(['duration_minutes' => 90])
            ->assertCreated()
            ->assertJsonPath('data.type', 'new')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.duration_minutes', 90)
            ->assertJsonPath('data.hourly_price', 10000)
            ->assertJsonPath('data.total_amount', 15000)
            ->assertJsonPath('data.station.name', 'PS4 Station 01')
            ->assertJsonPath('data.session_id', null);

        $this->assertMatchesRegularExpression('/^RNT-[0-9A-Z]{26}$/', $res->json('data.code'));

        $this->assertSame(
            now()->addMinutes((int) config('rental.hold_minutes'))->getTimestamp(),
            Carbon::parse($res->json('data.hold_expires_at'))->getTimestamp()
        );

        $this->assertDatabaseHas('rental_transactions', [
            'status' => 'pending',
            'station_name' => 'PS4 Station 01',
            'ps_type_name' => 'PS4',
            'hourly_price' => 10000,
            'total_amount' => 15000,
        ]);

        // Menunggu pembayaran tidak mengubah status station, hanya menahannya.
        $this->assertSame('available', $this->station->fresh()->status->value);
    }

    public function test_klien_tidak_bisa_menentukan_harga(): void
    {
        $this->store(['hourly_price' => 1, 'total_amount' => 1, 'price' => 1])
            ->assertCreated()
            ->assertJsonPath('data.hourly_price', 10000)
            ->assertJsonPath('data.total_amount', 10000);
    }

    public function test_harga_dibulatkan_ke_atas_ke_rupiah_penuh(): void
    {
        $this->station->update(['hourly_price_override' => 3333]);

        foreach ([30 => 1667, 60 => 3333, 90 => 5000] as $minutes => $expected) {
            $id = $this->store(['duration_minutes' => $minutes])
                ->assertCreated()
                ->assertJsonPath('data.total_amount', $expected)
                ->json('data.id');

            $this->postJson("/api/v1/rentals/{$id}/cancel")->assertOk();
        }
    }

    public function test_riwayat_transaksi_tidak_berubah_saat_station_atau_harga_diubah(): void
    {
        $id = $this->store()->assertCreated()->json('data.id');

        $this->station->update(['name' => 'Nama Baru', 'hourly_price_override' => 99999]);

        $this->getJson("/api/v1/rentals/{$id}")
            ->assertOk()
            ->assertJsonPath('data.station.name', 'PS4 Station 01')
            ->assertJsonPath('data.hourly_price', 10000)
            ->assertJsonPath('data.total_amount', 10000)
            ->assertJsonPath('data.payment', null)
            ->assertJsonPath('data.session', null);
    }

    public function test_durasi_harus_sesuai_aturan(): void
    {
        $min = (int) config('rental.min_minutes');
        $max = (int) config('rental.max_minutes');
        $step = (int) config('rental.step_minutes');

        foreach ([0, 15, 29, 31, 45, $max + $step, 'abc', null] as $bad) {
            $this->store(['duration_minutes' => $bad])
                ->assertStatus(422)
                ->assertJsonValidationErrors('duration_minutes');
        }

        $this->store(['duration_minutes' => 45])
            ->assertJsonPath('errors.duration_minutes.0', "Durasi harus kelipatan {$step} menit, antara {$min} dan {$max} menit.");

        // Batas yang sah diterima.
        foreach ([$min, $max] as $valid) {
            $id = $this->store(['duration_minutes' => $valid])->assertCreated()->json('data.id');
            $this->postJson("/api/v1/rentals/{$id}/cancel")->assertOk();
        }
    }

    public function test_station_dan_member_harus_valid(): void
    {
        $this->postJson('/api/v1/rentals', ['duration_minutes' => 60])
            ->assertStatus(422)->assertJsonValidationErrors('station_id');

        $this->store(['station_id' => 99999])
            ->assertStatus(422)->assertJsonValidationErrors('station_id');

        $deleted = $this->makeStation('Sudah Dihapus');
        $deleted->delete();

        $this->store([], $deleted)
            ->assertStatus(422)->assertJsonValidationErrors('station_id');

        $inactive = Member::create([
            'name' => 'Member Nonaktif',
            'whatsapp' => '6281200000001',
            'is_active' => false,
            'source' => 'cashier',
        ]);

        $this->store(['member_id' => $inactive->id])
            ->assertStatus(422)->assertJsonValidationErrors('member_id');
    }

    public function test_station_yang_tidak_bisa_disewa_ditolak_dengan_alasan_jelas(): void
    {
        // Sedang dipakai.
        $this->startSessionFor($this->station);
        $this->store()->assertStatus(409)->assertJsonPath('message', 'Station sedang dipakai.');

        // Perawatan.
        $maintenance = $this->makeStation('PS4 Station 02');
        $maintenance->update(['status' => 'maintenance']);
        $this->store([], $maintenance)->assertStatus(409)->assertJsonPath('message', 'Station sedang dalam perawatan.');

        // Tipe nonaktif.
        $inactiveType = $this->makePsType('PS3', 8000);
        $inactiveStation = $this->makeStation('PS3 Station 01', $inactiveType);
        $inactiveType->update(['is_active' => false]);
        $this->store([], $inactiveStation)->assertStatus(422)->assertJsonValidationErrors('station_id');

        // Harga belum diatur.
        $noPrice = PlaystationType::create(['name' => 'PS2']);
        $noPriceStation = $this->makeStation('PS2 Station 01', $noPrice);
        $this->store([], $noPriceStation)
            ->assertStatus(422)
            ->assertJsonPath('errors.station_id.0', 'Harga rental belum diatur untuk station ini.');
    }

    public function test_station_ditahan_selama_transaksi_menunggu_pembayaran(): void
    {
        $first = $this->makePendingRental($this->station);

        $res = $this->store()->assertStatus(409);
        $this->assertStringContainsString('ditahan', $res->json('message'));

        // Station lain tidak terpengaruh.
        $other = $this->makeStation('PS4 Station 02');
        $this->store([], $other)->assertCreated();

        // Daftar station memperlihatkan tahanan, dan status station tetap tersedia.
        $this->getJson('/api/v1/stations')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'PS4 Station 01')
            ->assertJsonPath('data.0.status', 'available')
            ->assertJsonPath('data.0.hold.rental_id', $first->id);

        // Setelah masa tahan lewat, station bebas lagi dan transaksi lama kedaluwarsa.
        $this->travel((int) config('rental.hold_minutes') + 1)->minutes();

        $this->store()->assertCreated();
        $this->assertDatabaseHas('rental_transactions', ['id' => $first->id, 'status' => 'expired']);
    }

    public function test_pembatalan_membebaskan_station_dan_hanya_berlaku_untuk_transaksi_menunggu(): void
    {
        $pending = $this->makePendingRental($this->station);

        $this->postJson("/api/v1/rentals/{$pending->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->store()->assertCreated();   // station bebas lagi

        $other = $this->makeStation('PS4 Station 02');
        $paid = $this->makePendingRental($other);
        $this->payRentalCash($paid);

        $this->postJson("/api/v1/rentals/{$paid->id}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Hanya transaksi yang menunggu pembayaran yang dapat dibatalkan.');
    }
}