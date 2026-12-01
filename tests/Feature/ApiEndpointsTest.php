<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Specialization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_health_and_cors_headers_work_for_configured_frontend_origin(): void
    {
        $response = $this->getJson('/api/v1/health', [
            'Origin' => 'http://localhost:5173',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }

    public function test_decoupled_frontend_can_login_and_create_booking_via_api(): void
    {
        $spec = Specialization::create(['name' => 'Dokter Umum']);
        $complaint = Complaint::create(['name' => 'Demam', 'specialization_id' => $spec->id]);
        $doctor = Doctor::create([
            'name' => 'dr. Siti Aminah, Sp.PD',
            'specialization' => 'Dokter Umum',
            'specialization_id' => $spec->id,
            'schedule' => 'Setiap hari, 08:00 - 20:00',
            'phone' => '081234567890',
            'consultation_fee' => 75000,
        ]);

        $user = User::create([
            'name' => 'Andi Wijaya',
            'email' => 'api-andi@siklinik.test',
            'password' => Hash::make('pasien123'),
            'role' => 'patient',
        ]);
        Patient::create([
            'user_id' => $user->id,
            'name' => 'Andi Wijaya',
            'nik' => '1234567890123456',
            'birth_date' => '1995-08-15',
            'phone' => '08777888999',
            'address' => 'Jl. Mawar No. 12',
        ]);

        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email' => 'api-andi@siklinik.test',
            'password' => 'pasien123',
        ]);

        $loginRes->assertOk()->assertJsonStructure(['token', 'token_type', 'user']);
        $token = $loginRes->json('token');

        $bookingRes = $this->postJson('/api/v1/bookings', [
            'complaint_id' => $complaint->id,
            'doctor_id' => $doctor->id,
            'booking_date' => now()->addDay()->toDateString(),
            'booking_time' => '10:00',
        ], [
            'Authorization' => 'Bearer '.$token,
        ]);

        $bookingRes->assertCreated()
            ->assertJsonPath('booking.queue_number', 'A-001');

        $historyRes = $this->getJson('/api/v1/bookings/history', [
            'Authorization' => 'Bearer '.$token,
        ]);

        $historyRes->assertOk()
            ->assertJsonPath('bookings.0.queue_number', 'A-001');
    }
}
