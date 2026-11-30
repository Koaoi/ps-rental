<?php

namespace Tests\Feature\Api;

use App\Models\Payment;
use App\Models\RentalSession;
use App\Models\RentalSessionExtension;
use App\Models\RentalTransaction;
use App\Models\Station;
use App\Services\RentalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesRentals;
use Tests\TestCase;

class CashPaymentTest extends TestCase
{
    use CreatesRentals;

    private Station $station;

    protected function setUp(): void
    {
        parent::setUp();

        $this->station = $this->makeStation('PS4 Station 01', $this->makePsType('PS4', 10000));
        $this->actingAsCashier();
    }

    private function pay(int $rentalId, mixed $received): TestResponse
    {
        return $this->postJson("/api/v1/rentals/{$rentalId}/pay-cash", ['received' => $received]);
    }

    public function test_pembayaran_tunai_menghitung_kembalian_dan_memulai_sesi(): void
    {
        $this->freezeTime();
        $rental = $this->makePendingRental($this->station, 60);

        $res = $this->pay($rental->id, 20000)
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.payment.method', 'cash')
            ->assertJsonPath('data.payment.amount', 10000)
            ->assertJsonPath('data.payment.cash_received', 20000)
            ->assertJsonPath('data.payment.cash_change', 10000)
            ->assertJsonPath('data.session.status', 'active')
            ->assertJsonPath('data.session.is_reward', false)
            ->assertJsonPath('data.session.total_minutes', 60)
            ->assertJsonPath('data.session.remaining_seconds', 3600);

        $session = RentalSession::findOrFail($res->json('data.session_id'));

        $this->assertSame(now()->getTimestamp(), $session->started_at->getTimestamp());
        $this->assertSame(now()->addHour()->getTimestamp(), $session->ends_at->getTimestamp());
        $this->assertSame('occupied', $this->station->fresh()->status->value);
        $this->assertSame(
            $this->station->id,
            (int) DB::table('rental_sessions')->where('id', $session->id)->value('active_station_id')
        );

        $this->assertDatabaseHas('payments', [
            'payable_id' => $rental->id,
            'method' => 'cash',
            'status' => 'paid',
            'amount' => 10000,
            'cash_received' => 20000,
            'cash_change' => 10000,
        ]);
        $this->assertDatabaseHas('rental_transactions', ['id' => $rental->id, 'status' => 'paid']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'rental.paid_cash']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'session.started']);
    }

    public function test_uang_pas_menghasilkan_kembalian_nol(): void
    {
        $rental = $this->makePendingRental($this->station, 30);

        $this->pay($rental->id, 5000)
            ->assertOk()
            ->assertJsonPath('data.payment.cash_change', 0);
    }

    public function test_uang_kurang_ditolak_dan_tidak_mengubah_apa_pun(): void
    {
        $rental = $this->makePendingRental($this->station, 60);

        $this->pay($rental->id, 9999)
            ->assertStatus(422)
            ->assertJsonValidationErrors('received');

        $this->assertDatabaseHas('rental_transactions', ['id' => $rental->id, 'status' => 'pending']);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(0, RentalSession::count());
        $this->assertSame('available', $this->station->fresh()->status->value);
    }

    public function test_transaksi_tidak_bisa_dibayar_dua_kali(): void
    {
        $rental = $this->makePendingRental($this->station, 60);

        $this->pay($rental->id, 10000)->assertOk();

        $this->pay($rental->id, 10000)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Transaksi sudah berstatus paid.');

        $this->assertSame(1, Payment::count());
        $this->assertSame(1, RentalSession::count());
    }

    public function test_tahanan_yang_habis_menolak_pembayaran_dan_menandai_transaksi_kedaluwarsa(): void
    {
        $rental = $this->makePendingRental($this->station, 60);

        $this->travel((int) config('rental.hold_minutes') + 1)->minutes();

        $this->pay($rental->id, 10000)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Waktu penahanan transaksi sudah habis. Buat transaksi baru.');

        $this->assertDatabaseHas('rental_transactions', ['id' => $rental->id, 'status' => 'expired']);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(0, RentalSession::count());
        $this->assertSame('available', $this->station->fresh()->status->value);
    }

    public function test_transaksi_yang_dibatalkan_tidak_bisa_dibayar(): void
    {
        $rental = $this->makePendingRental($this->station, 60);

        $this->postJson("/api/v1/rentals/{$rental->id}/cancel")->assertOk();

        $this->pay($rental->id, 10000)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Transaksi sudah berstatus cancelled.');
    }

    public function test_isian_pembayaran_divalidasi(): void
    {
        $rental = $this->makePendingRental($this->station, 60);

        foreach ([null, -1, 'abc', 10.5, 100000001] as $bad) {
            $this->pay($rental->id, $bad)
                ->assertStatus(422)
                ->assertJsonValidationErrors('received');
        }

        $this->postJson("/api/v1/rentals/{$rental->id}/pay-cash", [])
            ->assertStatus(422)->assertJsonValidationErrors('received');
    }

    public function test_total_pembayaran_lunas_selalu_sama_dengan_total_transaksi_lunas(): void
    {
        $second = $this->makeStation('PS4 Station 02');
        $third = $this->makeStation('PS4 Station 03');

        $session1 = $this->startSessionFor($this->station, 60);   // 10.000
        $this->startSessionFor($second, 90);                       // 15.000

        $extension = app(RentalService::class)->createExtension($session1, 30, $this->makeCashier());
        $this->payRentalCash($extension);                          //  5.000

        $cancelled = $this->makePendingRental($third, 30);
        $this->postJson("/api/v1/rentals/{$cancelled->id}/cancel")->assertOk();

        $paidPayments = (int) Payment::where('status', 'paid')->sum('amount');
        $paidTransactions = (int) RentalTransaction::where('status', 'paid')->sum('total_amount');

        $this->assertSame(30000, $paidPayments);
        $this->assertSame($paidPayments, $paidTransactions);

        foreach (RentalTransaction::where('status', 'paid')->get() as $trx) {
            $this->assertSame(1, $trx->payments()->where('status', 'paid')->count(), "Transaksi {$trx->code} harus punya tepat satu pembayaran lunas.");
        }

        $this->assertSame(2, RentalSession::count());
        $this->assertSame(1, RentalSessionExtension::count());
    }
}