<?php

namespace Tests\Feature\Database;

use App\Models\Station;
use App\Models\StationQrToken;
use Illuminate\Database\UniqueConstraintViolationException;
use Tests\TestCase;

/** Menguji jaminan yang dipegang database itu sendiri, bukan kode aplikasi. */
class StationConstraintsTest extends TestCase
{
    public function test_database_menolak_token_qr_aktif_kedua_untuk_station_yang_sama(): void
    {
        $station = $this->makeStation('S1');

        $this->expectException(UniqueConstraintViolationException::class);

        StationQrToken::create([
            'station_id' => $station->id,
            'token_hash' => hash('sha256', 'token-kedua'),
            'token_encrypted' => 'token-kedua',
        ]);
    }

    public function test_token_baru_boleh_dibuat_setelah_token_lama_dicabut(): void
    {
        $station = $this->makeStation('S1');

        StationQrToken::where('station_id', $station->id)->update(['revoked_at' => now()]);

        $token = StationQrToken::create([
            'station_id' => $station->id,
            'token_hash' => hash('sha256', 'token-baru'),
            'token_encrypted' => 'token-baru',
        ]);

        $this->assertNotNull($token->id);
    }

    public function test_nama_station_unik_hanya_di_antara_station_yang_belum_dihapus(): void
    {
        $type = $this->makePsType();
        $attributes = ['playstation_type_id' => $type->id, 'name' => 'A', 'status' => 'available'];

        Station::create($attributes);

        try {
            Station::create($attributes);
            $this->fail('Nama station aktif yang sama seharusnya ditolak database.');
        } catch (UniqueConstraintViolationException) {
            $this->addToAssertionCount(1);
        }

        Station::where('name', 'A')->firstOrFail()->delete();

        $again = Station::create($attributes);

        $this->assertNotNull($again->id);
    }
}