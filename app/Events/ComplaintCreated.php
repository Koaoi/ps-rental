<?php

namespace App\Events;

use App\Models\Complaint;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Dipicu setelah komplain baru tersimpan. Listener notifikasi kasir dipasang di langkah 8. */
class ComplaintCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(public Complaint $complaint) {}
}