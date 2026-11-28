<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateComplaintStatusRequest;
use App\Http\Resources\Api\V1\ComplaintResource;
use App\Models\Complaint;
use App\Enums\ComplaintStatus;
use App\Services\ComplaintService;
use Illuminate\Http\Request;

class ComplaintController extends Controller
{
    public function index(Request $request)
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));
        $status = $request->query('status');

        $complaints = Complaint::with('handler')
            // status=open berarti pending + processing
            ->when($status === 'open', fn ($q) => $q->whereIn('status', ['pending', 'processing']))
            ->when(in_array($status, ['pending', 'processing', 'resolved'], true), fn ($q) => $q->where('status', $status))
            ->when($request->query('station_id'), fn ($q, $v) => $q->where('station_id', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('code', 'like', "%{$v}%")
                ->orWhere('station_name', 'like', "%{$v}%")))
            ->orderByRaw("FIELD(status, 'pending', 'processing', 'resolved')")
            ->orderByDesc('id')
            ->paginate($perPage);

        return ComplaintResource::collection($complaints);
    }

    public function show(Complaint $complaint)
    {
        return new ComplaintResource($complaint->load(['handler', 'histories.user']));
    }

    public function updateStatus(UpdateComplaintStatusRequest $request, Complaint $complaint, ComplaintService $complaints)
    {
        $updated = $complaints->updateStatus(
            $complaint,
            ComplaintStatus::from($request->input('status')),
            $request->input('note'),
            $request->user(),
        );

        return new ComplaintResource($updated->load(['handler', 'histories.user']));
    }
}