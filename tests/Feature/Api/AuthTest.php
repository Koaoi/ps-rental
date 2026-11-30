<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_login_berhasil_mengembalikan_token_dan_data_pengguna(): void
    {
        $this->makeCashier(['email' => 'kasir@test.local']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir@test.local',
            'password' => 'Password1',
            'device_name' => 'tablet-1',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role', 'role_label']])
            ->assertJsonPath('user.email', 'kasir@test.local')
            ->assertJsonPath('user.role', 'cashier');

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_login_gagal_dengan_pesan_sama_untuk_semua_penyebab(): void
    {
        $this->makeCashier(['email' => 'aktif@test.local']);
        $this->makeCashier(['email' => 'mati@test.local', 'is_active' => false]);

        $attempts = [
            ['aktif@test.local', 'password-salah'],
            ['tidak-ada@test.local', 'Password1'],
            ['mati@test.local', 'Password1'],
        ];

        foreach ($attempts as [$email, $password]) {
            $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password])
                ->assertStatus(422)
                ->assertJsonPath('message', 'Email atau password salah.');
        }

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_validasi_isian_login(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);

        $this->postJson('/api/v1/auth/login', ['email' => 'bukan-email', 'password' => 'x'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_endpoint_terlindungi_menjawab_json_401_walau_header_accept_tidak_dikirim(): void
    {
        $this->get('/api/v1/me')
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_me_mengembalikan_profil_dengan_token_valid(): void
    {
        $cashier = $this->makeCashier();
        $token = $cashier->createToken('uji')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $cashier->id)
            ->assertJsonPath('data.role', 'cashier');
    }

    public function test_logout_mencabut_token(): void
    {
        $this->makeCashier(['email' => 'kasir@test.local']);

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir@test.local',
            'password' => 'Password1',
        ])->json('token');

        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        // Guard Sanctum menyimpan pengguna di memori selama satu test, jadi harus dilupakan dulu.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/me')->assertStatus(401);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_dibatasi_sepuluh_percobaan_per_menit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@test.local', 'password' => 'salah'])
                ->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'x@test.local', 'password' => 'salah'])
            ->assertStatus(429);
    }
}