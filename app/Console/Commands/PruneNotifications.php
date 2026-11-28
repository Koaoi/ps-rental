<?php

namespace App\Console\Commands;

use App\Services\NotificationService;
use Illuminate\Console\Command;

class PruneNotifications extends Command
{
    protected $signature = 'notifications:prune {--days=30}';

    protected $description = 'Hapus notifikasi staf yang lebih lama dari sekian hari';

    public function handle(NotificationService $notifier): int
    {
        $deleted = $notifier->prune(max(1, (int) $this->option('days')));

        $this->info("Notifikasi dihapus: {$deleted}");

        return self::SUCCESS;
    }
}