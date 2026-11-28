<?php

namespace App\Services;

use App\Enums\RentalSessionStatus;
use App\Enums\RentalTransactionStatus;
use App\Enums\RentalTransactionType;
use App\Enums\StationStatus;
use App\Models\RentalSession;
use App\Models\RentalTransaction;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StationService
{
    public function __construct(
        private StationQrService $qr,
        private ActivityLogger $log,
    ) {}

    public function create(array $data, ?User $actor = null): Station
    {
        return DB::transaction(function () use ($data, $actor) {
            $station = Station::create([
                'playstation_type_id' => $data['playstation_type_id'],
                'name' => $data['name'],
                'hourly_price_override' => $data['hourly_price_override'] ?? null,
                'status' => $data['status'] ?? StationStatus::Available->value,
            ]);

            $this->qr->issue($station);
            $this->log->record('station.created', $station, ['name' => $station->name], $actor);

            return $station;
        });
    }

    public function update(Station $station, array $data, ?User $actor = null): Station
    {
        return DB::transaction(function () use ($station, $data, $actor) {
            $current = Station::lockForUpdate()->findOrFail($station->id);

            $changesType = isset($data['playstation_type_id'])
                && (int) $data['playstation_type_id'] !== $current->playstation_type_id;

            if ((array_key_exists('status', $data) || $changesType) && $this->isBusy($current)) {
                throw ValidationException::withMessages([
                    'station' => 'Status dan jenis PlayStation tidak dapat diubah saat station sedang dipakai atau ditahan.',
                ]);
            }

            $current->fill($data)->save();
            $this->log->record('station.updated', $current, $current->getChanges(), $actor);

            return $current;
        });
    }

    public function delete(Station $station, ?User $actor = null): void
    {
        DB::transaction(function () use ($station, $actor) {
            $current = Station::lockForUpdate()->findOrFail($station->id);

            if ($this->isBusy($current)) {
                abort(409, 'Station sedang dipakai atau ditahan untuk transaksi dan tidak dapat dihapus.');
            }

            $this->qr->revokeAll($current);
            $current->delete(); // soft delete, riwayat tetap ada
            $this->log->record('station.deleted', $current, ['name' => $current->name], $actor);
        });
    }

    public function regenerateQr(Station $station, ?User $actor = null): void
    {
        $this->qr->issue($station);
        $this->log->record('station.qr_regenerated', $station, [], $actor);
    }

    /** Sedang dipakai (status/sesi aktif) atau ditahan oleh rental yang belum dibayar. */
    private function isBusy(Station $station): bool
    {
        if ($station->status === StationStatus::Occupied) {
            return true;
        }

        return RentalSession::where('station_id', $station->id)
                ->where('status', RentalSessionStatus::Active->value)->exists()
            || RentalTransaction::where('station_id', $station->id)
                ->where('type', RentalTransactionType::New->value)
                ->where('status', RentalTransactionStatus::Pending->value)
                ->where('hold_expires_at', '>', now())->exists();
    }
}