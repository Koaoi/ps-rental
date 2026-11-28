<?php

namespace App\Listeners;

use App\Events\ComplaintCreated;
use App\Services\NotificationService;

class NotifyComplaintCreated
{
    public function __construct(private NotificationService $notifier) {}

    public function handle(ComplaintCreated $event): void
    {
        $this->notifier->complaintCreated($event->complaint);
    }
}