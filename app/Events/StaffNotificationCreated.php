<?php

namespace App\Events;

use App\Models\StaffNotification;
use App\Services\NotificationService;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Disiarkan langsung ke channel private-staff. Kegagalan siaran ditangani NotificationService. */
class StaffNotificationCreated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public StaffNotification $notification) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('staff')];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    public function broadcastWith(): array
    {
        return NotificationService::payload($this->notification);
    }
}