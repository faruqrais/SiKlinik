<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Specialization;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class QueueAndBookingTest extends TestCase
{
    use RefreshDatabase;

    private function createClinicFixtures(): array
    {
        $spec = Specialization::create(['name' => 'Dokter Umum']);
        $complaint = Complaint::create([
            'name' => 'Demam',
            'specialization_id' => $spec->id,
        ]);

        $doctor = Doctor::create([
            'name' => 'dr. Siti Aminah, Sp.PD',
            'specialization' => 'Dokter Umum',
            'specialization_id' => $spec->id,
            'schedule' => 'Senin - Jumat, 08:00 - 16:00',
            'phone' => '081234567890',
            'consultation_fee' => 75000,
        ]);

        $admin = User::create([
            'name' => 'Admin Klinik',
            'email' => 'admin@siklinik.test',
            'password' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        $patientUser1 = User::create([
            'name' => 'Andi Wijaya',
            'email' => 'andi@siklinik.test',
            'password' => Hash::make('password123'),
            'role' => 'patient',
        ]);
        $patient1 = Patient::create([
            'user_id' => $patientUser1->id,
            'name' => 'Andi Wijaya',
            'nik' => '1234567890123456',
            'birth_date' => '1995-08-15',
            'phone' => '08777888999',
            'address' => 'Jl. Mawar No. 12',
        ]);

        $patientUser2 = User::create([
            'name' => 'Susi Susanti',
            'email' => 'susi@siklinik.test',
            'password' => Hash::make('password123'),
            'role' => 'patient',
        ]);
        $patient2 = Patient::create([
            'user_id' => $patientUser2->id,
            'name' => 'Susi Susanti',
            'nik' => '6543210987654321',
            'birth_date' => '1998-11-22',
            'phone' => '08999000111',
            'address' => 'Jl. Melati No. 45',
        ]);

        return compact('spec', 'complaint', 'doctor', 'admin', 'patientUser1', 'patient1', 'patientUser2', 'patient2');
    }

    public function test_patient_booking_generates_sequential_queue_numbers_and_blocks_conflicts(): void
    {
        $f = $this->createClinicFixtures();
        $bookingDate = now()->addDay();
        while ($bookingDate->isWeekend()) {
            $bookingDate->addDay();
        }
        $date = $bookingDate->toDateString();

        // Patient 1 books 09:00 -> receives A-001
        $response1 = $this->actingAs($f['patientUser1'])->post(route('patient.booking.store'), [
            'complaint_id' => $f['complaint']->id,
            'doctor_id' => $f['doctor']->id,
            'booking_date' => $date,
            'booking_time' => '09:00',
        ]);

        $visit1 = Visit::firstOrFail();
        $response1->assertRedirect(route('patient.booking.struk', $visit1->booking_code));
        $this->assertSame('A-001', $visit1->queue_number);
        $this->assertSame(1, $visit1->queue_sequence);

        // Patient 2 tries the same doctor + date + 09:00 -> rejected as slot conflict
        $conflictResponse = $this->actingAs($f['patientUser2'])->post(route('patient.booking.store'), [
            'complaint_id' => $f['complaint']->id,
            'doctor_id' => $f['doctor']->id,
            'booking_date' => $date,
            'booking_time' => '09:00',
        ]);

        $conflictResponse->assertSessionHasErrors('booking_time');
        $this->assertDatabaseCount('visits', 1);

        // Patient 2 checks booked slots API
        $slotsResponse = $this->actingAs($f['patientUser2'])->getJson(route('patient.booking.slots', [
            'doctor_id' => $f['doctor']->id,
            'booking_date' => $date,
        ]));
        $slotsResponse->assertOk()->assertJsonPath('booked_slots.0', '09:00');

        // Patient 2 picks 09:30 -> succeeds and receives A-002
        $response2 = $this->actingAs($f['patientUser2'])->post(route('patient.booking.store'), [
            'complaint_id' => $f['complaint']->id,
            'doctor_id' => $f['doctor']->id,
            'booking_date' => $date,
            'booking_time' => '09:30',
        ]);

        $response2->assertStatus(302);
        $visit2 = Visit::orderByDesc('id')->firstOrFail();
        $this->assertSame('A-002', $visit2->queue_number);
        $this->assertSame(2, $visit2->queue_sequence);
    }

    public function test_admin_calling_queue_updates_live_monitor_and_masks_patient_pii(): void
    {
        $f = $this->createClinicFixtures();
        $today = now()->toDateString();

        $visit = Visit::create([
            'patient_id' => $f['patient1']->id,
            'doctor_id' => $f['doctor']->id,
            'complaint_id' => $f['complaint']->id,
            'visit_date' => $today,
            'complaint' => 'Demam',
            'diagnosis' => 'Menunggu diagnosa dokter.',
            'status' => 'menunggu',
            'booking_date' => $today,
            'booking_time' => '10:00',
            'booking_code' => 'SKL-TEST-0001',
            'queue_number' => 'A-001',
            'queue_sequence' => 1,
            'consultation_fee' => 75000,
            'admin_fee' => 5000,
            'total_fee' => 80000,
            'payment_status' => 'belum_bayar',
        ]);

        // Admin calls the patient
        $callResponse = $this->actingAs($f['admin'])->patch(route('admin.bookings.call', $visit->id));
        $callResponse->assertStatus(302);

        $visit->refresh();
        $this->assertSame('dikonfirmasi', $visit->status);
        $this->assertNotNull($visit->called_at);

        // Public Live Queue Monitor page renders cleanly
        $this->get(route('queue.monitor'))
            ->assertOk()
            ->assertSee('A-001')
            ->assertDontSee('1234567890123456')
            ->assertDontSee('Andi Wijaya');

        // JSON polling endpoint returns current_calling with masked patient name
        $jsonResponse = $this->getJson(route('queue.monitor.data', ['date' => $today]));
        $jsonResponse
            ->assertOk()
            ->assertJsonPath('current_calling.queue_number', 'A-001')
            ->assertJsonPath('current_calling.patient_masked', 'An** W.')
            ->assertJsonPath('summary.in_service', 1);
    }
}
