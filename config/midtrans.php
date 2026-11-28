<?php

return [
    'server_key' => env('MIDTRANS_SERVER_KEY'),
    'client_key' => env('MIDTRANS_CLIENT_KEY'),
    'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
    // Opsional: override URL notifikasi per transaksi (header X-Override-Notification).
    'notification_url' => env('MIDTRANS_NOTIFICATION_URL'),
    'timeout' => 10,
];