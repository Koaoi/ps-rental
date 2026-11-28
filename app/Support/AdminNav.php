<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/** Menu sidebar. Hanya item yang rutenya sudah ada yang ditampilkan. */
class AdminNav
{
    /** @return array<int, array{label: string, items: array<int, array{label: string, route: string}>}> */
    public static function groups(): array
    {
        $groups = [
            ['Ringkasan', [['Dashboard', 'admin.dashboard']]],
            ['Operasional', [
                ['Station', 'admin.stations'],
                ['Transaksi Rental', 'admin.rental-transactions'],
                ['Pembayaran', 'admin.payments'],
                ['Pesanan', 'admin.orders'],
                ['Komplain', 'admin.complaints'],
            ]],
            ['Katalog', [
                ['Tipe PlayStation', 'admin.playstation-types'],
                ['Harga Rental', 'admin.rental-pricing'],
                ['Kategori Makanan', 'admin.food-categories'],
                ['Produk Makanan', 'admin.food-products'],
            ]],
            ['Pelanggan', [
                ['Member', 'admin.members'],
                ['Pengaturan Poin', 'admin.loyalty-settings'],
                ['Reward', 'admin.rewards'],
            ]],
            ['Administrasi', [
                ['Pegawai', 'admin.employees'],
                ['Laporan', 'admin.reports'],
                ['Pengaturan Sistem', 'admin.settings'],
            ]],
        ];

        return collect($groups)
            ->map(fn ($group) => [
                'label' => $group[0],
                'items' => collect($group[1])
                    ->filter(fn ($item) => Route::has($item[1]))
                    ->map(fn ($item) => ['label' => $item[0], 'route' => $item[1]])
                    ->values()
                    ->all(),
            ])
            ->filter(fn ($group) => $group['items'] !== [])
            ->values()
            ->all();
    }
}