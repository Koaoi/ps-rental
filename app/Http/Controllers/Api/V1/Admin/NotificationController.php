<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreOperationalNotificationRequest;
use App\Http\Resources\Api\V1\NotificationResource;
use App\Services\NotificationService;

class NotificationController extends Controller
{
    /** Pengumuman operasional dari admin ke seluruh kasir. */
    public function store(StoreOperationalNotificationRequest $request, NotificationService $notifier)
    {
        $notification = $notifier->publish(
            'info.operational',
            $request->input('title'),
            $request->input('body'),
            [],
            $request->input('severity', 'info'),
            null,
            $request->user()->id,
        );

        abort_if($notification === null, 500, 'Gagal menyimpan notifikasi.');

        return (new NotificationResource($notification))->response()->setStatusCode(201);
    }
}