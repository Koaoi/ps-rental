<?php

return [
    // Masa berlaku QRIS pesanan F&B.
    'qris_minutes' => (int) env('FOOD_QRIS_MINUTES', 15),

    'max_lines' => 20,                 // jumlah baris produk per pesanan
    'max_quantity' => 20,              // porsi per produk
    'max_awaiting_per_station' => 5,   // pesanan menunggu bayar per station
];