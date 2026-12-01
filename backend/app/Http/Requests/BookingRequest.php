<?php

namespace App\Http\Requests;

use App\Models\Complaint;
use App\Models\Doctor;
use App\Services\QueueService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;

class BookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->role === 'patient';
    }

    public function rules(): array
    {
        return [
            'complaint_id' => ['required', 'exists:complaints,id'],
            'doctor_id' => ['required', 'exists:doctors,id'],
            'booking_date' => ['required', 'date', 'after_or_equal:today'],
            'booking_time' => ['required', 'regex:/^([01]?[0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $complaintId = $this->input('complaint_id');
            $doctorId = $this->input('doctor_id');
            $bookingDate = $this->input('booking_date');
            $bookingTime = $this->input('booking_time');

            $complaint = $complaintId ? Complaint::find($complaintId) : null;
            $doctor = $doctorId ? Doctor::find($doctorId) : null;

            if ($complaint && $doctor) {
                if ($complaint->specialization_id !== $doctor->specialization_id) {
                    Log::channel('redis')->warning('booking.specialization_mismatch', [
                        'user_id' => $this->user()?->id,
                        'complaint_id' => (int) $complaintId,
                        'doctor_id' => (int) $doctorId,
                    ]);

                    $validator->errors()->add(
                        'doctor_id',
                        'Dokter yang dipilih tidak memiliki spesialisasi yang sesuai dengan keluhan Anda (Penyimpangan data terdeteksi).'
                    );
                }
            }

            if ($bookingDate && $bookingTime && ! $validator->errors()->has('booking_date') && ! $validator->errors()->has('booking_time')) {
                $bookingDateTime = Carbon::parse($bookingDate.' '.$bookingTime);

                if ($bookingDateTime->isPast()) {
                    $validator->errors()->add(
                        'booking_time',
                        'Jam kunjungan yang dipilih sudah lewat. Silakan pilih waktu yang akan datang.'
                    );
                }

                if ($doctor && method_exists($doctor, 'validateBookingSchedule')) {
                    $scheduleError = $doctor->validateBookingSchedule((string) $bookingDate, (string) $bookingTime);
                    if ($scheduleError !== null) {
                        $field = str_contains($scheduleError, 'hari') ? 'booking_date' : 'booking_time';
                        $validator->errors()->add($field, $scheduleError);
                    }
                }
            }

            if ($doctorId && $bookingDate && $bookingTime && ! $validator->errors()->has('booking_time')) {
                $queueService = app(QueueService::class);

                if ($queueService->hasScheduleConflict((int) $doctorId, (string) $bookingDate, (string) $bookingTime)) {
                    Log::channel('redis')->warning('booking.slot_conflict', [
                        'user_id' => $this->user()?->id,
                        'doctor_id' => (int) $doctorId,
                        'booking_date' => (string) $bookingDate,
                        'booking_time' => $queueService->normalizeTime((string) $bookingTime),
                    ]);

                    $validator->errors()->add(
                        'booking_time',
                        'Slot jadwal dokter pada tanggal dan jam tersebut sudah terisi. Silakan pilih waktu lain.'
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'complaint_id.required' => 'Keluhan wajib dipilih.',
            'complaint_id.exists' => 'Keluhan yang dipilih tidak valid.',
            'doctor_id.required' => 'Dokter wajib dipilih.',
            'doctor_id.exists' => 'Dokter yang dipilih tidak valid.',
            'booking_date.required' => 'Tanggal kunjungan wajib diisi.',
            'booking_date.date' => 'Format tanggal tidak valid.',
            'booking_date.after_or_equal' => 'Tanggal kunjungan tidak boleh di masa lalu.',
            'booking_time.required' => 'Waktu kunjungan wajib diisi.',
            'booking_time.regex' => 'Format jam kunjungan harus HH:MM.',
        ];
    }
}
