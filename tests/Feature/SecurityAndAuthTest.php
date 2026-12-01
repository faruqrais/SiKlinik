<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RedisLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecurityAndAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_attached_to_responses(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_logout_rejects_get_requests(): void
    {
        $user = User::create([
            'name' => 'Admin Security',
            'email' => 'sec@siklinik.test',
            'password' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        $this->actingAs($user)->get('/logout')->assertStatus(405);
        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_failed_login_logs_warning_without_exposing_password(): void
    {
        $service = app(RedisLogService::class);
        $service->clear();

        $this->post('/login', [
            'email' => 'ghost@example.com',
            'password' => 'MySecretPassword999!',
        ])->assertSessionHasErrors('email');

        $logs = $service->recent(10, 'WARNING', 'auth.login_failed');
        $this->assertNotEmpty($logs);
        $this->assertStringNotContainsString('MySecretPassword999!', json_encode($logs));
    }
}
