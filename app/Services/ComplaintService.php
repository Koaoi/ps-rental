<?php

namespace App\Services;

use App\Enums\ComplaintCategory;
use App\Enums\ComplaintStatus;
use App\Events\ComplaintCreated;
use App\Events\ComplaintStatusChanged;
use App\Models\Complaint;
use App\Models\ComplaintStatusHistory;
use App\Models\RentalSession;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ComplaintService
{
    public function __construct(private ActivityLogger $log) {}

    /**
     * Simpan komplain dari guest.
     *
     * @return array{0: Complaint, 1: bool} [komplain, apakah duplikat dari komplain terbuka]
     */
    public function create(Station $station, ComplaintCategory $category, ?string $description, ?string $ip): array
    {
        [$complaint, $duplicate] = DB::transaction(function () use ($station, $category, $description, $ip) {
            $open = Complaint::where('station_id', $station->id)
                ->where('category', $category->value)
                ->whereIn('status', [ComplaintStatus::Pending->value, ComplaintStatus::Processing->value])
                ->where('created_at', '>=', now()->subMinutes(15))
                ->latest('id')
                ->first();

            if ($open) {
                return [$open, true];
            }

            $lastHour = Complaint::where('station_id', $station->id)
                ->where('created_at', '>=', now()->subHour())
                ->count();

            if ($lastHour >= 20) {
                abort(429, 'Terlalu banyak komplain untuk station ini. Silakan hubungi kasir.');
            }

            $complaint = Complaint::create([
                'code' => $this->newCode(),
                'station_id' => $station->id,
                'station_name' => $station->name,
                'rental_session_id' => RentalSession::where('station_id', $station->id)
                    ->where('status', 'active')->value('id'),
                'category' => $category,
                'description' => $description,
                'status' => ComplaintStatus::Pending,
                'ip_address' => $ip,
            ]);

            ComplaintStatusHistory::create([
                'complaint_id' => $complaint->id,
                'from_status' => null,
                'to_status' => ComplaintStatus::Pending,
            ]);

            $this->log->record('complaint.created', $complaint, [
                'station' => $complaint->station_name,
                'category' => $category->value,
                'code' => $complaint->code,
            ]);

            return [$complaint, false];
        });

        if (! $duplicate) {
            event(new ComplaintCreated($complaint)); // listener notifikasi: langkah 8
        }

        return [$complaint, $duplicate];
    }

    /** Ubah status komplain oleh kasir/admin. */
    public function updateStatus(Complaint $complaint, ComplaintStatus $to, ?string $note, User $actor): Complaint
    {
        [$updated, $from] = DB::transaction(function () use ($complaint, $to, $note, $actor) {
            $locked = Complaint::lockForUpdate()->findOrFail($complaint->id);

            if ($locked->status === $to) {
                abort(409, 'Komplain sudah berstatus '.$to->label().'.');
            }

            $from = $locked->status;

            $locked->forceFill([
                'status' => $to,
                'resolved_at' => $to === ComplaintStatus::Resolved ? now() : null,
                'handled_by' => $actor->id,
            ])->save();

            ComplaintStatusHistory::create([
                'complaint_id' => $locked->id,
                'from_status' => $from,
                'to_status' => $to,
                'note' => $note,
                'changed_by' => $actor->id,
            ]);

            $this->log->record('complaint.status_changed', $locked, [
                'from' => $from->value,
                'to' => $to->value,
                'note' => $note,
            ], $actor);

            return [$locked, $from];
        });

        event(new ComplaintStatusChanged($updated, $from, $actor->id));

        return $updated;
    }

    /** Kode publik 8 karakter tanpa huruf/angka yang membingungkan. */
    private function newCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $suffix = '';

            for ($i = 0; $i < 8; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }

            $code = 'CMP-'.$suffix;

            if (! Complaint::where('code', $code)->exists()) {
                return $code;
            }
        }

        abort(500, 'Gagal membuat kode komplain. Coba lagi.');
    }
}