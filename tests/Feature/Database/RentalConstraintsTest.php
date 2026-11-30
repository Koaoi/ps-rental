<?php

namespace Tests\Feature\Database;

use App\Models\RentalSession;
use App\Models\RentalSessionExtension;
use App\Models\RentalTransaction;
use App\Models\Station;
use App\Services\RentalService;
use Illuminate\Database\UniqueConstraintViolationException;
use Tests\Concerns\CreatesRentals;
use Tests\TestCase;

/** Jaminan yang dipegang database, sebagai pengaman terakhir bila kode aplikasi lalai. */
class RentalConstraintsTest extends TestCase
{
    use CreatesRentals;

    private function insertSession(Station $station, string $status, array $extra = []): RentalSession
    {
        return RentalSession::create($extra + [
            'station_id' => $station->id,
            'station_name' => $station->name,
            'ps_type_name' => 'PS4',
            'hourly_price' => 10000,
            'is_reward' => true,
            'status' => $status,
            'started_at' => now(),
            'ends_at' => now()->addHour(),
            'total_minutes' => 60,
        ]);
    }

    public function test_database_menolak_dua_sesi_aktif_di_station_yang_sama(): void
    {
        $station = $this->makeStation('S1');
        $this->startSessionFor($station, 60);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->insertSession($station, 'active');
    }

    public function test_sesi_aktif_baru_boleh_dibuat_setelah_sesi_lama_selesai(): void
    {
        $station = $this->makeStation('S1');
        $this->startSessionFor($station, 60);

        RentalSession::where('station_id', $station->id)->update(['status' => 'completed']);

        $this->assertNotNull($this->insertSession($station, 'active')->id);
    }

    public function test_satu_transaksi_hanya_boleh_punya_satu_sesi(): void
    {
        $station = $this->makeStation('S1');
        $session = $this->startSessionFor($station, 60);

        RentalSession::where('id', $session->id)->update(['status' => 'completed']);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->insertSession($station, 'completed', ['rental_transaction_id' => $session->rental_transaction_id]);
    }

    public function test_database_menolak_dua_tahanan_untuk_station_yang_sama(): void
    {
        $station = $this->makeStation('S1');
        $this->makePendingRental($station, 60);

        $this->expectException(UniqueConstraintViolationException::class);

        RentalTransaction::create([
            'code' => 'RNT-MANUAL0001',
            'type' => 'new',
            'station_id' => $station->id,
            'station_name' => $station->name,
            'ps_type_name' => 'PS4',
            'hourly_price' => 10000,
            'duration_minutes' => 30,
            'total_amount' => 5000,
            'status' => 'pending',
            'hold_expires_at' => now()->addMinutes(5),
        ]);
    }

    public function test_satu_transaksi_hanya_boleh_punya_satu_pembayaran_pending(): void
    {
        $trx = $this->makePendingRental($this->makeStation('S1'), 60);

        $make = fn (string $orderId) => $trx->payments()->create([
            'order_id' => $orderId,
            'method' => 'qris',
            'status' => 'pending',
            'amount' => $trx->total_amount,
            'expires_at' => now()->addMinutes(5),
        ]);

        $first = $make('RNT-PENDING-1');

        try {
            $make('RNT-PENDING-2');
            $this->fail('Pembayaran pending kedua untuk transaksi yang sama seharusnya ditolak database.');
        } catch (UniqueConstraintViolationException) {
            $this->addToAssertionCount(1);
        }

        $first->update(['status' => 'failed']);

        $this->assertNotNull($make('RNT-PENDING-3')->id);
    }

    public function test_perpanjangan_tidak_bisa_diterapkan_dua_kali(): void
    {
        $station = $this->makeStation('S1');
        $session = $this->startSessionFor($station, 60);

        $extension = app(RentalService::class)->createExtension($session, 30, $this->makeCashier());
        $this->payRentalCash($extension);

        $this->expectException(UniqueConstraintViolationException::class);

        RentalSessionExtension::create([
            'rental_session_id' => $session->id,
            'rental_transaction_id' => $extension->id,
            'minutes_added' => 30,
            'previous_ends_at' => now(),
            'new_ends_at' => now()->addMinutes(30),
        ]);
    }
}