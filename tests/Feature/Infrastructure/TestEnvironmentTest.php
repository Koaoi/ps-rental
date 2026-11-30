<?php

namespace Tests\Feature\Infrastructure;

use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TestEnvironmentTest extends TestCase
{
    public function test_memakai_database_mysql_khusus_test(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        $this->assertSame('http://localhost', config('app.url'));
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
    }

    public function test_cache_antrean_dan_siaran_aman_untuk_test(): void
    {
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('null', config('broadcasting.default'));
        $this->assertSame(2, Role::count());
    }

    public function test_semua_tabel_dan_kolom_generated_tersedia(): void
    {
        $tables = [
            'users', 'roles', 'personal_access_tokens', 'activity_logs',
            'playstation_types', 'rental_prices', 'stations', 'station_qr_tokens',
            'rental_transactions', 'rental_sessions', 'rental_session_extensions', 'payments',
            'members', 'member_point_settings', 'reward_settings', 'reward_redemptions', 'point_transactions',
            'complaints', 'complaint_status_histories',
            'food_categories', 'food_products', 'food_orders', 'food_order_items', 'food_order_status_histories',
            'staff_notifications', 'staff_notification_reads', 'webhook_logs', 'app_settings',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} tidak ada. Migrasi belum lengkap.");
        }

        $this->assertTrue(Schema::hasColumn('stations', 'active_name'));
        $this->assertTrue(Schema::hasColumn('station_qr_tokens', 'active_station_id'));
        $this->assertTrue(Schema::hasColumn('rental_sessions', 'active_station_id'));
        $this->assertTrue(Schema::hasColumn('rental_transactions', 'hold_station_id'));
        $this->assertTrue(Schema::hasColumn('payments', 'pending_key'));
    }

    public function test_after_commit_dijalankan_di_dalam_test_yang_dibungkus_transaksi(): void
    {
        $ran = false;

        DB::transaction(function () use (&$ran) {
            DB::afterCommit(function () use (&$ran) {
                $ran = true;
            });
        });

        $this->assertTrue(
            $ran,
            'DB::afterCommit tidak berjalan di dalam test. Notifikasi dan event yang bergantung padanya perlu penanganan khusus di test.'
        );
    }
}