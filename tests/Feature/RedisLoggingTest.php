<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RedisLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RedisLoggingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(RedisLogService::class)->clear();
    }

    public function test_redis_log_service_redacts_sensitive_fields_and_filters_entries(): void
    {
        $service = app(RedisLogService::class);

        $service->push('warning', 'auth.login_failed', [
            'password' => 'super-secret-pass',
            'nik' => '1234567890123456',
            '_token' => 'csrf-xyz',
            'ip' => '127.0.0.1',
        ]);

        $service->push('info', 'booking.created', [
            'queue_number' => 'A-001',
        ]);

        $warnings = $service->recent(10, 'WARNING');
        $this->assertCount(1, $warnings);
        $this->assertSame('[REDACTED]', $warnings[0]['context']['password']);
        $this->assertSame('[REDACTED]', $warnings[0]['context']['nik']);
        $this->assertSame('[REDACTED]', $warnings[0]['context']['_token']);
        $this->assertSame('127.0.0.1', $warnings[0]['context']['ip']);

        $searchHits = $service->recent(10, null, 'A-001');
        $this->assertCount(1, $searchHits);
        $this->assertSame('booking.created', $searchHits[0]['message']);
    }

    public function test_admin_log_viewer_enforces_rbac_and_runs_debug_simulation(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-logs@siklinik.test',
            'password' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        $patient = User::create([
            'name' => 'Pasien',
            'email' => 'patient-logs@siklinik.test',
            'password' => Hash::make('password123'),
            'role' => 'patient',
        ]);

        // Guest redirected to login
        $this->get(route('admin.logs.index'))->assertRedirect(route('login'));

        // Patient forbidden
        $this->actingAs($patient)->get(route('admin.logs.index'))->assertForbidden();

        // Admin can view and trigger debugging simulation
        $this->actingAs($admin)->get(route('admin.logs.index'))->assertOk();

        $this->actingAs($admin)
            ->post(route('admin.logs.simulate'), ['case' => 'slot_conflict'])
            ->assertRedirect(route('admin.logs.index'));

        $logs = app(RedisLogService::class)->recent(10, 'WARNING', 'debug.booking_slot_conflict');
        $this->assertNotEmpty($logs);
    }
}
