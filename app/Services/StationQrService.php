<?php

namespace App\Services;

use App\Models\Station;
use App\Models\StationQrToken;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StationQrService
{
    /** Terbitkan token baru, cabut token aktif sebelumnya. Mengembalikan token mentah. */
    public function issue(Station $station): string
    {
        return DB::transaction(function () use ($station) {
            // Serialisasi permintaan paralel untuk station yang sama.
            Station::whereKey($station->id)->lockForUpdate()->first();

            StationQrToken::where('station_id', $station->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $plain = Str::random(48);

            StationQrToken::create([
                'station_id' => $station->id,
                'token_hash' => hash('sha256', $plain),
                'token_encrypted' => $plain,
            ]);

            return $plain;
        });
    }

    public function revokeAll(Station $station): void
    {
        StationQrToken::where('station_id', $station->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /** Station dari token aktif. Null jika token salah, dicabut, atau station sudah dihapus. */
    public function findStation(string $token): ?Station
    {
        $row = StationQrToken::with('station.type')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->first();

        return $row?->station;
    }

    public function urlFor(Station $station): ?string
    {
        $token = $station->activeQrToken?->token_encrypted;

        return $token ? rtrim(config('app.url'), '/').'/guest/station/'.$token : null;
    }

    public function renderSvg(string $url, int $size = 320): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd());

        return (new Writer($renderer))->writeString($url);
    }
}