<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\Doctor;
use App\Models\User;
use App\Models\Visit;
use App\Services\QueueService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class ClinicApiController extends Controller
{
    public function __construct(
        private readonly QueueService $queueService
    ) {}

    /**
     * Health check endpoint for frontend & deployment verification.
     */
    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'service' => 'SiKlinik Backend API',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Public Live Queue Monitor JSON snapshot (PII-masked).
     */
    public function queueMonitor(Request $request): JsonResponse
    {
        $rawDate = $request->query('date');
        $date = is_string($rawDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)
            ? $rawDate
            : null;

        return response()
            ->json($this->queueService->getLiveQueueSnapshot($date))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /**
     * List available complaints for booking wizard.
     */
    public function complaints(): JsonResponse
    {
        $complaints = Complaint::orderBy('name', 'asc')
            ->get(['id', 'name', 'specialization_id']);

        return response()->json(['complaints' => $complaints]);
    }

    /**
     * List doctors, optionally filtered by complaint_id.
     */
    public function doctors(Request $request): JsonResponse
    {
        $query = Doctor::query()->orderBy('name', 'asc');

        if ($request->filled('complaint_id')) {
            $complaint = Complaint::find($request->query('complaint_id'));
            if (! $complaint) {
                return response()->json(['doctors' => []]);
            }
            $query->where('specialization_id', $complaint->specialization_id);
        }

        $doctors = $query->get()->map(fn (Doctor $doctor) => [
            'id' => $doctor->id,
            'name' => $doctor->name,
            'specialization' => $doctor->specialization,
            'specialization_id' => $doctor->specialization_id,
            'schedule' => $doctor->schedule,
            'consultation_fee' => (float) $doctor->consultation_fee,
            'consultation_fee_formatted' => 'Rp '.number_format((float) $doctor->consultation_fee, 0, ',', '.'),
        ]);

        return response()->json(['doctors' => $doctors]);
    }

    /**
     * Return already-booked time slots for a doctor on a given date.
     */
    public function bookedSlots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'booking_date' => ['required', 'date'],
        ]);

        return response()->json([
            'doctor_id' => (int) $validated['doctor_id'],
            'booking_date' => $validated['booking_date'],
            'booked_slots' => $this->queueService->getBookedSlots(
                (int) $validated['doctor_id'],
                (string) $validated['booking_date']
            ),
        ]);
    }

    /**
     * Issue a short-lived HMAC-signed API token for decoupled frontend clients.
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            Log::channel('redis')->warning('api.login_failed', [
                'email_domain' => str_contains($credentials['email'], '@')
                    ? explode('@', $credentials['email'])[1]
                    : 'invalid',
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'message' => 'Email atau password salah.',
            ], 401);
        }

        $token = $this->issueToken($user);
        if ($token === null) {
            return response()->json([
                'message' => 'Konfigurasi keamanan server belum lengkap.',
            ], 500);
        }

        Log::channel('redis')->info('api.login_success', [
            'user_id' => $user->id,
            'role' => $user->role,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => 7200,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->role,
            ],
        ]);
    }

    /**
     * Create a new booking via API (Patient Bearer Token required).
     */
    public function storeBooking(Request $request): JsonResponse
    {
        $user = $this->authenticateBearer($request);
        if (! $user) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        if ($user->role !== 'patient' || ! $user->patient) {
            return response()->json(['message' => 'Hanya akun pasien yang dapat melakukan booking.'], 403);
        }

        $validated = $request->validate([
            'complaint_id' => ['required', 'exists:complaints,id'],
            'doctor_id' => ['required', 'exists:doctors,id'],
            'booking_date' => ['required', 'date', 'after_or_equal:today'],
            'booking_time' => ['required', 'regex:/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/'],
        ]);

        $complaint = Complaint::findOrFail($validated['complaint_id']);
        $doctor = Doctor::findOrFail($validated['doctor_id']);

        if ($complaint->specialization_id !== $doctor->specialization_id) {
            return response()->json([
                'message' => 'Dokter yang dipilih tidak sesuai dengan spesialisasi keluhan.',
            ], 422);
        }

        $normalizedTime = $this->queueService->normalizeTime((string) $validated['booking_time']);
        $bookingDateTime = Carbon::parse($validated['booking_date'].' '.$normalizedTime);

        if ($bookingDateTime->isPast()) {
            return response()->json([
                'message' => 'Jam kunjungan yang dipilih sudah lewat.',
            ], 422);
        }

        $scheduleError = $doctor->validateBookingSchedule((string) $validated['booking_date'], $normalizedTime);
        if ($scheduleError !== null) {
            return response()->json(['message' => $scheduleError], 422);
        }

        $patient = $user->patient;

        $visit = DB::transaction(function () use ($patient, $doctor, $complaint, $validated, $normalizedTime) {
            if ($this->queueService->hasScheduleConflict($doctor->id, (string) $validated['booking_date'], $normalizedTime)) {
                return null;
            }

            $dateStr = now()->format('Ymd');
            do {
                $randomDigits = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
                $bookingCode = "SKL-{$dateStr}-{$randomDigits}";
            } while (Visit::where('booking_code', $bookingCode)->exists());

            $queueMeta = $this->queueService->generateNextQueueNumber((string) $validated['booking_date']);
            $consultationFee = $doctor->consultation_fee;
            $adminFee = 5000;

            return Visit::create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'complaint_id' => $complaint->id,
                'visit_date' => $validated['booking_date'],
                'complaint' => $complaint->name,
                'diagnosis' => 'Menunggu diagnosa dokter.',
                'status' => 'menunggu',
                'booking_date' => $validated['booking_date'],
                'booking_time' => $normalizedTime,
                'booking_code' => $bookingCode,
                'queue_number' => $queueMeta['queue_number'],
                'queue_sequence' => $queueMeta['queue_sequence'],
                'consultation_fee' => $consultationFee,
                'admin_fee' => $adminFee,
                'total_fee' => $consultationFee + $adminFee,
                'payment_status' => 'belum_bayar',
            ]);
        });

        if (! $visit) {
            return response()->json([
                'message' => 'Slot jadwal dokter pada tanggal dan jam tersebut sudah terisi.',
            ], 409);
        }

        Log::channel('redis')->info('api.booking_created', [
            'user_id' => $user->id,
            'visit_id' => $visit->id,
            'booking_code' => $visit->booking_code,
            'queue_number' => $visit->queue_number,
        ]);

        return response()->json([
            'message' => 'Booking berhasil dibuat.',
            'booking' => [
                'id' => $visit->id,
                'booking_code' => $visit->booking_code,
                'queue_number' => $visit->queue_number,
                'doctor_name' => $doctor->name,
                'complaint' => $visit->complaint,
                'booking_date' => $visit->booking_date?->format('Y-m-d'),
                'booking_time' => $normalizedTime,
                'total_fee' => (float) $visit->total_fee,
                'status' => $visit->status,
            ],
        ], 201);
    }

    /**
     * List authenticated patient's booking history.
     */
    public function bookingHistory(Request $request): JsonResponse
    {
        $user = $this->authenticateBearer($request);
        if (! $user) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        if ($user->role !== 'patient' || ! $user->patient) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $bookings = Visit::with('doctor')
            ->where('patient_id', $user->patient->id)
            ->whereNotNull('booking_date')
            ->orderBy('booking_date', 'desc')
            ->orderBy('booking_time', 'desc')
            ->limit(20)
            ->get()
            ->map(fn (Visit $visit) => [
                'id' => $visit->id,
                'booking_code' => $visit->booking_code,
                'queue_number' => $visit->queue_number,
                'doctor_name' => $visit->doctor?->name ?? '-',
                'complaint' => $visit->complaint,
                'booking_date' => $visit->booking_date?->format('Y-m-d'),
                'booking_time' => $visit->booking_time ? $this->queueService->normalizeTime((string) $visit->booking_time) : '-',
                'total_fee' => (float) $visit->total_fee,
                'status' => $visit->status,
                'payment_status' => $visit->payment_status,
            ]);

        return response()->json(['bookings' => $bookings]);
    }

    private function issueToken(User $user): ?string
    {
        $secret = $this->signingKey();
        if ($secret === null) {
            return null;
        }

        $header = $this->base64UrlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = $this->base64UrlEncode((string) json_encode([
            'sub' => $user->id,
            'role' => $user->role,
            'iat' => time(),
            'exp' => time() + 7200,
        ]));

        $signature = $this->base64UrlEncode(hash_hmac('sha256', "{$header}.{$payload}", $secret, true));

        return "{$header}.{$payload}.{$signature}";
    }

    private function authenticateBearer(Request $request): ?User
    {
        $authHeader = $request->header('Authorization', '');
        if (! str_starts_with($authHeader, 'Bearer ')) {
            return null;
        }

        $token = trim(substr($authHeader, 7));
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $sigB64] = $parts;
        $secret = $this->signingKey();
        if ($secret === null) {
            return null;
        }

        $expectedSig = $this->base64UrlEncode(hash_hmac('sha256', "{$headerB64}.{$payloadB64}", $secret, true));
        if (! hash_equals($expectedSig, $sigB64)) {
            return null;
        }

        $header = json_decode($this->base64UrlDecode($headerB64), true);
        if (! is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
            return null;
        }

        $payload = json_decode($this->base64UrlDecode($payloadB64), true);
        if (! is_array($payload) || empty($payload['sub']) || empty($payload['exp'])) {
            return null;
        }

        if ((int) $payload['exp'] < time()) {
            return null;
        }

        return User::find((int) $payload['sub']);
    }

    private function signingKey(): ?string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            return null;
        }

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);

            return $decoded !== false ? $decoded : null;
        }

        return $key;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return (string) base64_decode(strtr($data, '-_', '+/'));
    }
}
