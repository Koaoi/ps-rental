<?php

namespace Tests;

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\CreatesFixtures;

abstract class TestCase extends BaseTestCase
{
    use CreatesFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        // Pengaman lapis 1: sebelum aplikasi dan sebelum database dikosongkan.
        $database = (string) (getenv('DB_DATABASE') ?: ($_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? ''));

        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                "Test dihentikan: DB_DATABASE adalah '{$database}'. Test hanya boleh memakai database berakhiran '_test'. "
                .'Periksa phpunit.xml dan pastikan tidak ada config:cache.'
            );
        }

        parent::setUp();

        // Peran selalu dibutuhkan. Dibuat ulang tiap test karena setiap test dibungkus transaksi yang di-rollback.
        $this->seed(RoleSeeder::class);
    }

    /** Pengaman lapis 2: dipanggil RefreshDatabase tepat sebelum migrate:fresh. */
    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();
        $name = (string) $connection->getDatabaseName();

        if ($connection->getDriverName() !== 'mysql' || ! str_ends_with($name, '_test')) {
            throw new RuntimeException(
                "Test dihentikan: koneksi aktif memakai driver '{$connection->getDriverName()}' dan database '{$name}'. "
                .'Jalankan php artisan config:clear lalu ulangi.'
            );
        }
    }
}