<?php

namespace App\Http\Controllers\Guest;

use App\Enums\ComplaintCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guest\StoreComplaintRequest;
use App\Models\Complaint;
use App\Services\ComplaintService;
use App\Services\StationQrService;
use Illuminate\Http\JsonResponse;

class ComplaintController extends Controller
{
    public function categories(): JsonResponse
    {
        return response()->json(['data' => array_map(
            fn (ComplaintCategory $c) => ['value' => $c->value, 'label' => $c->label()],
            ComplaintCategory::cases()
        )]);
    }

    public function store(string $token, StoreComplaintRequest $request, StationQrService $qr, ComplaintService $complaints): JsonResponse
    {
        $station = $qr->findStation($token);

        if (! $station) {
            return response()->json(['message' => 'QR tidak berlaku.'], 404);
        }

        [$complaint, $duplicate] = $complaints->create(
            $station,
            ComplaintCategory::from($request->input('category')),
            $request->input('description'),
            $request->ip(),
        );

        return response()->json([
            'message' => $duplicate
                ? 'Komplain serupa sudah diterima dan sedang ditangani.'
                : 'Komplain diterima. Kasir akan segera menanganinya.',
            'duplicate' => $duplicate,
            'data' => $this->publicData($complaint),
        ], $duplicate ? 200 : 201);
    }

    public function show(string $code): JsonResponse
    {
        $complaint = preg_match('/^CMP-[A-Z0-9]{8}$/', $code) === 1
            ? Complaint::where('code', $code)->first()
            : null;

        if (! $complaint) {
            return response()->json(['message' => 'Komplain tidak ditemukan.'], 404);
        }

        return response()->json(['data' => $this->publicData($complaint)]);
    }

    /** Hanya data minimal: tanpa deskripsi, IP, atau identitas kasir. */
    private function publicData(Complaint $complaint): array
    {
        return [
            'code' => $complaint->code,
            'station_name' => $complaint->station_name,
            'category' => $complaint->category->value,
            'category_label' => $complaint->category->label(),
            'status' => $complaint->status->value,
            'status_label' => $complaint->status->label(),
            'created_at' => $complaint->created_at->toIso8601String(),
            'updated_at' => $complaint->updated_at->toIso8601String(),
            'resolved_at' => $complaint->resolved_at?->toIso8601String(),
        ];
    }
}