<?php

namespace App\Listeners;

use App\Events\FoodOrderPaid;
use App\Services\NotificationService;

class NotifyFoodOrderPaid
{
    public function __construct(private NotificationService $notifier) {}

    public function handle(FoodOrderPaid $event): void
    {
        $this->notifier->foodOrderPaid($event->order);
    }
}