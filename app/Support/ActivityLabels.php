<?php

namespace App\Support;

use App\Models\ActivityLog;

class ActivityLabels
{
    private const LABELS = [
        'admin.login' => 'Admin masuk',
        'admin.logout' => 'Admin keluar',
        'station.created' => 'Station dibuat',
        'station.updated' => 'Station diubah',
        'station.deleted' => 'Station dihapus',
        'station.qr_regenerated' => 'QR station diperbarui',
        'playstation_type.created' => 'Tipe PlayStation dibuat',
        'playstation_type.updated' => 'Tipe PlayStation diubah',
        'rental_price.created' => 'Harga rental diatur',
        'rental_price.cancelled' => 'Harga rental dibatalkan',
        'rental.created' => 'Rental dibuat',
        'rental.extension_created' => 'Perpanjangan dibuat',
        'rental.paid_cash' => 'Pembayaran cash',
        'rental.cancelled' => 'Rental dibatalkan',
        'session.started' => 'Sesi dimulai',
        'session.started_reward' => 'Sesi reward dimulai',
        'session.extended' => 'Sesi diperpanjang',
        'session.ended' => 'Sesi berakhir',
        'session.member_attached' => 'Member ditautkan ke sesi',
        'payment.qris_created' => 'QRIS dibuat',
        'payment.qris_paid' => 'QRIS berhasil',
        'payment.expired' => 'QRIS kedaluwarsa',
        'payment.failed' => 'Pembayaran gagal',
        'payment.cancelled' => 'Pembayaran dibatalkan',
        'payment.qris_cancelled' => 'QRIS dibatalkan',
        'payment.qris_charge_failed' => 'Pembuatan QRIS gagal',
        'payment.needs_review' => 'Pembayaran perlu ditinjau',
        'payment.amount_mismatch' => 'Nominal pembayaran tidak cocok',
        'payment.review_resolved' => 'Peninjauan pembayaran selesai',
        'settings.updated' => 'Pengaturan sistem diubah',
        'settings.reset' => 'Pengaturan sistem dipulihkan ke bawaan',
        'report.exported' => 'Laporan diunduh',
        'member.registered' => 'Member terdaftar',
        'member.updated' => 'Data member diubah',
        'points.earned' => 'Poin diberikan',
        'points.adjusted' => 'Poin disesuaikan',
        'point_setting.updated' => 'Tarif poin diubah',
        'employee.created' => 'Pegawai ditambahkan',
        'employee.updated' => 'Data pegawai diubah',
        'employee.activated' => 'Pegawai diaktifkan',
        'employee.deactivated' => 'Pegawai dinonaktifkan',
        'employee.password_reset' => 'Password pegawai direset',
        'reward.created' => 'Reward dibuat',
        'reward.updated' => 'Reward diubah',
        'reward.redeemed' => 'Poin ditukar',
        'complaint.created' => 'Komplain masuk',
        'complaint.status_changed' => 'Status komplain diubah',
        'food_category.created' => 'Kategori makanan dibuat',
        'food_category.updated' => 'Kategori makanan diubah',
        'food_category.deleted' => 'Kategori makanan dihapus',
        'food_product.created' => 'Produk dibuat',
        'food_product.updated' => 'Produk diubah',
        'food_product.deleted' => 'Produk dihapus',
        'food_order.created' => 'Pesanan dibuat',
        'food_order.paid' => 'Pesanan dibayar',
        'food_order.processing' => 'Pesanan diproses',
        'food_order.ready' => 'Pesanan siap',
        'food_order.completed' => 'Pesanan selesai',
        'food_order.cancelled' => 'Pesanan dibatalkan',
        'food_order.expired' => 'Pesanan kedaluwarsa',
    ];

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }

    /** Ringkasan satu baris dari properties log. */
    public static function detail(ActivityLog $log): string
    {
        $p = $log->properties ?? [];
        $parts = [];

        foreach (['station', 'station_name', 'name', 'reward', 'member', 'code', 'rental', 'order'] as $key) {
            if (! empty($p[$key]) && is_scalar($p[$key])) {
                $parts[] = (string) $p[$key];
                break;
            }
        }

        foreach (['total', 'amount'] as $key) {
            if (isset($p[$key]) && is_numeric($p[$key])) {
                $parts[] = Format::rupiah((float) $p[$key]);
                break;
            }
        }

        if (isset($p['minutes']) && is_numeric($p['minutes'])) {
            $parts[] = $p['minutes'].' menit';
        }

        if (isset($p['points']) && is_numeric($p['points'])) {
            $parts[] = $p['points'].' poin';
        }

        return implode(' | ', $parts);
    }
}