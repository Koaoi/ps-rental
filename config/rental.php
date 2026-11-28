<?php

return [
    // Lama station ditahan untuk transaksi yang belum dibayar.
    'hold_minutes' => (int) env('RENTAL_HOLD_MINUTES', 10),

    // Masa berlaku QR QRIS. Hold transaksi diperpanjang sampai batas ini saat QRIS dibuat.
    'qris_minutes' => (int) env('RENTAL_QRIS_MINUTES', 10),

    // Aturan durasi rental dan perpanjangan.
    'min_minutes' => 30,
    'max_minutes' => 720,
    'step_minutes' => 30,
];