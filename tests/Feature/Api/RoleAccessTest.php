<?php

namespace Tests\Feature\Api;

use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    public function test_tanpa_token_semua_endpoint_ditolak_401_dalam_json(): void
    {
        $uris = [
            '/api/v1/stations',
            '/api/v1/admin/stations',
            '/api/v1/members',
            '/api/v1/notifications',
            '/api/v1/complaints',
            '/api/v1/food-orders',
            '/api/v1/rentals/1',
        ];

        foreach ($uris as $uri) {
            $this->get($uri)->assertStatus(401)->assertJson(['message' => 'Unauthenticated.']);
        }
    }

    public function test_kasir_bisa_mengakses_endpoint_operasional(): void
    {
        $this->actingAsCashier();

        foreach (['stations', 'sessions', 'members', 'rewards', 'complaints', 'food-orders', 'notifications'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertOk();
        }
    }

    public function test_kasir_ditolak_di_semua_endpoint_admin(): void
    {
        $this->actingAsCashier();

        $endpoints = [
            ['GET', '/api/v1/admin/stations'],
            ['POST', '/api/v1/admin/stations'],
            ['GET', '/api/v1/admin/playstation-types'],
            ['POST', '/api/v1/admin/playstation-types'],
            ['GET', '/api/v1/admin/point-settings'],
            ['GET', '/api/v1/admin/rewards'],
            ['POST', '/api/v1/admin/rewards'],
            ['GET', '/api/v1/admin/food-categories'],
            ['GET', '/api/v1/admin/food-products'],
            ['GET', '/api/v1/admin/food-orders'],
            ['POST', '/api/v1/admin/notifications'],
        ];

        foreach ($endpoints as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_admin_bisa_mengakses_endpoint_admin_dan_operasional(): void
    {
        $this->actingAsAdmin();

        foreach (['admin/stations', 'admin/playstation-types', 'admin/point-settings', 'admin/rewards', 'stations', 'members'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertOk();
        }
    }

    public function test_akun_nonaktif_ditolak_walau_token_masih_berlaku(): void
    {
        $user = $this->makeCashier(['is_active' => false]);
        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/v1/stations')->assertForbidden();
    }
}