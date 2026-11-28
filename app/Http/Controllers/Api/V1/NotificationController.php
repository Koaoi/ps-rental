<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\NotificationResource;
use App\Models\StaffNotification;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function __construct(private NotificationService $notifier) {}

    /**
     * Tanpa after_id: daftar terbaru dengan pagination.
     * Dengan after_id: notifikasi yang lebih baru dari ID itu, urut naik (untuk polling fallback).
     */
    public function index(Request $request)
    {
        $userId = $request->user()->id;

        $base = StaffNotification::query()
            ->withExists(['reads as is_read' => fn ($q) => $q->where('user_id', $userId)]);

        if ($request->filled('after_id')) {
            $items = $base->where('id', '>', (int) $request->query('after_id'))
                ->orderBy('id')->limit(100)->get();

            return NotificationResource::collection($items)->additional($this->extra($userId));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 30)));

        $page = $base
            ->when($request->boolean('unread'),
                fn ($q) => $q->whereDoesntHave('reads', fn ($r) => $r->where('user_id', $userId)))
            ->orderByDesc('id')
            ->paginate($perPage);

        return NotificationResource::collection($page)->additional($this->extra($userId));
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json($this->extra($request->user()->id));
    }

    public function read(Request $request, StaffNotification $notification): JsonResponse
    {
        $userId = $request->user()->id;

        DB::table('staff_notification_reads')->insertOrIgnore([
            'notification_id' => $notification->id,
            'user_id' => $userId,
            'read_at' => now(),
        ]);

        return response()->json($this->extra($userId));
    }

    public function readAll(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $marked = 0;

        for ($i = 0; $i < 20; $i++) {
            $ids = StaffNotification::whereDoesntHave('reads', fn ($q) => $q->where('user_id', $userId))
                ->orderBy('id')->limit(500)->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            DB::table('staff_notification_reads')->insertOrIgnore(
                $ids->map(fn ($id) => ['notification_id' => $id, 'user_id' => $userId, 'read_at' => now()])->all()
            );

            $marked += $ids->count();
        }

        return response()->json(['marked' => $marked] + $this->extra($userId));
    }

    private function extra(int $userId): array
    {
        return [
            'unread_count' => $this->notifier->unreadCountFor($userId),
            'latest_id' => (int) StaffNotification::max('id'),
            'server_time' => now()->toIso8601String(),
        ];
    }
}