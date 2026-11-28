<?php

namespace App\Services;

use App\Models\PlaystationType;
use App\Models\RentalPrice;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Arr;

class PlaystationTypeService
{
    public function __construct(private ActivityLogger $log) {}

    public function create(array $data, ?User $actor = null): PlaystationType
    {
        $type = PlaystationType::create([
            'name' => $data['name'],
            'is_active' => $data['is_active'] ?? true,
        ]);

        $this->log->record('playstation_type.created', $type, ['name' => $type->name], $actor);

        return $type;
    }

    public function update(PlaystationType $type, array $data, ?User $actor = null): PlaystationType
    {
        $type->fill(Arr::only($data, ['name', 'is_active']))->save();

        $this->log->record('playstation_type.updated', $type, $type->getChanges(), $actor);

        return $type;
    }

    /** Harga baru. Tanpa tanggal atau tanggal yang sudah lewat berarti berlaku sekarang. */
    public function setPrice(PlaystationType $type, int $pricePerHour, ?Carbon $effectiveFrom = null, ?User $actor = null): RentalPrice
    {
        $from = ($effectiveFrom === null || $effectiveFrom->lte(now())) ? now() : $effectiveFrom;

        $price = $type->prices()->create([
            'price_per_hour' => $pricePerHour,
            'effective_from' => $from,
            'created_by' => $actor?->id,
        ]);

        $this->log->record('rental_price.created', $type, [
            'price_per_hour' => $price->price_per_hour,
            'effective_from' => $price->effective_from->toIso8601String(),
        ], $actor);

        return $price;
    }

    /** Hanya harga terjadwal (belum berlaku) yang boleh dibatalkan. Riwayat tidak boleh diubah. */
    public function deleteScheduledPrice(RentalPrice $price, ?User $actor = null): void
    {
        if ($price->effective_from->lte(now())) {
            abort(409, 'Hanya harga terjadwal yang dapat dibatalkan.');
        }

        $type = PlaystationType::find($price->playstation_type_id);
        $details = [
            'price_per_hour' => $price->price_per_hour,
            'effective_from' => $price->effective_from->toIso8601String(),
        ];

        $price->delete();

        $this->log->record('rental_price.cancelled', $type, $details, $actor);
    }
}