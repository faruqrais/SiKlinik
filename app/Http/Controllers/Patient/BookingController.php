<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookingRequest;
use App\Models\Complaint;
use App\Models\Doctor;
use App\Models\Visit;
use App\Services\QueueService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BookingController extends Controller
{
    public function __construct(
        private readonly QueueService $queueService
    ) {}

    /**
     * Show the booking step wizard form.
     */
    public function index()
    {
        $patient = Auth::user()->patient;

        if (! $patient) {
            Auth::logout();

            return redirect()->route('login')->with('error', 'Profil pasien tidak ditemukan.');
        }

        $complaints = Complaint::orderBy('name', 'asc')->get();

        return view('patient.booking.index', compact('complaints'));
    }

    /**
     * AJAX endpoint to fetch doctors matching a complaint's specialization.
     * Route: GET /patient/booking/doctors?complaint_id={id}
     */
    public function getDoctor(Request $request): JsonResponse
    {
        $complaintId = $request->query('complaint_id');

        if (! $complaintId) {
            return response()->json(['doctors' => []]);
        }

        $complaint = Complaint::find($complaintId);

        if (! $complaint) {
            return response()->json(['doctors' => []]);
        }

        $doctors = Doctor::where('specialization_id', $complaint->specialization_id)
            ->orderBy('name', 'asc')
            ->get();

        $mappedDoctors = $doctors->map(function ($doctor) {
            return [
                'id' => $doctor->id,
                'name' => $doctor->name,
                'specialization' => $doctor->specialization,
                'schedule' => $doctor->schedule,
                'consultation_fee' => $doctor->consultation_fee,
                'consultation_fee_formatted' => 'Rp '.number_format($doctor->consultation_fee, 0, ',', '.'),
            ];
        });

        return response()->json(['doctors' => $mappedDoctors]);
    }

    /**
     * AJAX endpoint to fetch booked time slots for a doctor on a given date.
     * Route: GET /patient/booking/slots?doctor_id={id}&booking_date={YYYY-MM-DD}
     */
    public function getBookedSlots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'booking_date' => ['required', 'date'],
        ]);

        $bookedSlots = $this->queueService->getBookedSlots(
            (int) $validated['doctor_id'],
            (string) $validated['booking_date']
        );

        return response()->json([
            'doctor_id' => (int) $validated['doctor_id'],
            'booking_date' => $validated['booking_date'],
            'booked_slots' => $bookedSlots,
        ]);
    }

    /**
     * AJAX endpoint to validate selected booking date/time against doctor schedule and conflicts.
     * Route: GET /patient/booking/validate-slot?doctor_id={id}&booking_date={YYYY-MM-DD}&booking_time={HH:MM}
     */
    public function validateSlot(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'booking_date' => ['required', 'date', 'after_or_equal:today'],
            'booking_time' => ['required', 'regex:/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/'],
        ]);

        $doctor = Doctor::findOrFail((int) $validated['doctor_id']);
        $bookingDate = (string) $validated['booking_date'];
        $bookingTime = $this->queueService->normalizeTime((string) $validated['booking_time']);

        $bookingDateTime = \Carbon\Carbon::parse($bookingDate.' '.$bookingTime);
        if ($bookingDateTime->isPast()) {
            return response()->json([
                'ok' => false,
                'field' => 'booking_time',
                'message' => 'Jam kunjungan yang dipilih sudah lewat. Silakan pilih waktu yang akan datang.',
                'schedule' => $doctor->schedule,
            ]);
        }

        $scheduleError = $doctor->validateBookingSchedule($bookingDate, $bookingTime);
        if ($scheduleError !== null) {
            $field = str_contains($scheduleError, 'hari') ? 'booking_date' : 'booking_time';

            return response()->json([
                'ok' => false,
                'field' => $field,
                'message' => $scheduleError,
                'schedule' => $doctor->schedule,
            ]);
        }

        if ($this->queueService->hasScheduleConflict($doctor->id, $bookingDate, $bookingTime)) {
            return response()->json([
                'ok' => false,
                'field' => 'booking_time',
                'message' => 'Slot jadwal dokter pada tanggal dan jam tersebut sudah terisi. Silakan pilih waktu lain.',
                'schedule' => $doctor->schedule,
            ]);
        }

        return response()->json([
            'ok' => true,
            'field' => null,
            'message' => null,
            'schedule' => $doctor->schedule,
        ]);
    }

    /**
     * Store the visit booking request with automatic daily queue numbering.
     */
    public function store(BookingRequest $request)
    {
        $patient = Auth::user()->patient;

        if (! $patient) {
            return redirect()->route('login')->with('error', 'Profil pasien tidak ditemukan.');
        }

        $doctorModel = Doctor::findOrFail($request->doctor_id);
        $complaintModel = Complaint::find($request->complaint_id);
        $normalizedTime = $this->queueService->normalizeTime((string) $request->booking_time);

        $visit = DB::transaction(function () use ($patient, $doctorModel, $complaintModel, $request, $normalizedTime) {
            if ($this->queueService->hasScheduleConflict($doctorModel->id, (string) $request->booking_date, $normalizedTime)) {
                return null;
            }

            $dateStr = now()->format('Ymd');
            do {
                $randomDigits = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
                $bookingCode = "SKL-{$dateStr}-{$randomDigits}";
            } while (Visit::where('booking_code', $bookingCode)->exists());

            $queueMeta = $this->queueService->generateNextQueueNumber((string) $request->booking_date);

            $consultationFee = $doctorModel->consultation_fee;
            $adminFee = 5000;
            $totalFee = $consultationFee + $adminFee;

            return Visit::create([
                'patient_id' => $patient->id,
                'doctor_id' => $request->doctor_id,
                'complaint_id' => $request->complaint_id,
                'visit_date' => $request->booking_date,
                'complaint' => $complaintModel ? $complaintModel->name : 'Keluhan Kustom',
                'diagnosis' => 'Menunggu diagnosa dokter.',
                'status' => 'menunggu',
                'booking_date' => $request->booking_date,
                'booking_time' => $normalizedTime,
                'booking_code' => $bookingCode,
                'queue_number' => $queueMeta['queue_number'],
                'queue_sequence' => $queueMeta['queue_sequence'],
                'consultation_fee' => $consultationFee,
                'admin_fee' => $adminFee,
                'total_fee' => $totalFee,
                'payment_status' => 'belum_bayar',
            ]);
        });

        if (! $visit) {
            return back()
                ->withInput()
                ->withErrors(['booking_time' => 'Slot jadwal dokter tersebut baru saja diambil pasien lain. Silakan pilih waktu lain.']);
        }

        Log::channel('redis')->info('booking.created', [
            'user_id' => Auth::id(),
            'visit_id' => $visit->id,
            'booking_code' => $visit->booking_code,
            'queue_number' => $visit->queue_number,
            'doctor_id' => $visit->doctor_id,
            'booking_date' => (string) $request->booking_date,
            'booking_time' => $normalizedTime,
        ]);

        return redirect()
            ->route('patient.booking.struk', $visit->booking_code)
            ->with('success', 'Booking kunjungan berhasil didaftarkan. Nomor antrean Anda: '.$visit->queue_number);
    }

    /**
     * Display the booking history of the patient.
     */
    public function history()
    {
        $patient = Auth::user()->patient;

        if (! $patient) {
            Auth::logout();

            return redirect()->route('login')->with('error', 'Profil pasien tidak ditemukan.');
        }

        $bookings = Visit::with(['doctor', 'complaint'])
            ->where('patient_id', $patient->id)
            ->whereNotNull('booking_date')
            ->orderBy('booking_date', 'desc')
            ->orderBy('booking_time', 'desc')
            ->paginate(10);

        return view('patient.booking.history', compact('bookings'));
    }

    /**
     * Cancel a pending booking.
     * Route: PATCH /patient/booking/{id}/cancel
     */
    public function cancel($id)
    {
        $patient = Auth::user()->patient;

        if (! $patient) {
            return redirect()->route('login')->with('error', 'Profil pasien tidak ditemukan.');
        }

        $booking = Visit::where('id', $id)
            ->where('patient_id', $patient->id)
            ->firstOrFail();

        if ($booking->status !== 'menunggu') {
            return back()->with('error', 'Booking tidak dapat dibatalkan karena statusnya sudah berubah.');
        }

        $booking->update([
            'status' => 'dibatalkan',
        ]);

        Log::channel('redis')->info('booking.cancelled', [
            'user_id' => Auth::id(),
            'visit_id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'queue_number' => $booking->queue_number,
        ]);

        return back()->with('success', 'Booking kunjungan berhasil dibatalkan.');
    }

    /**
     * Display the booking receipt/struk page.
     * Route: GET /patient/booking/{booking_code}/struk
     */
    public function struk($bookingCode)
    {
        $patient = Auth::user()->patient;

        if (! $patient) {
            return redirect()->route('login')->with('error', 'Profil pasien tidak ditemukan.');
        }

        $booking = Visit::with(['doctor', 'complaint', 'patient'])
            ->where('booking_code', $bookingCode)
            ->where('patient_id', $patient->id)
            ->firstOrFail();

        return view('patient.booking.struk', compact('booking'));
    }

    /**
     * Generate and download the booking receipt as a PDF.
     * Route: GET /patient/booking/{booking_code}/download-pdf
     */
    public function downloadPdf($bookingCode)
    {
        $patient = Auth::user()->patient;

        if (! $patient) {
            return redirect()->route('login')->with('error', 'Profil pasien tidak ditemukan.');
        }

        $booking = Visit::with(['doctor', 'complaint', 'patient'])
            ->where('booking_code', $bookingCode)
            ->where('patient_id', $patient->id)
            ->firstOrFail();

        $pdf = Pdf::loadView('patient.booking.struk_pdf', compact('booking'))
            ->setPaper('a5', 'portrait');

        return $pdf->download("Struk-Booking-{$bookingCode}.pdf");
    }
}
