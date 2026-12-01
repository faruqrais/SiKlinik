<?php

namespace App\Http\Requests;

use App\Models\Complaint;
use App\Models\Doctor;
use App\Services\QueueService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;

class BookingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // handled by auth/role middleware
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'complaint_id' => ['required', 'exists:complaints,id'],
            'doctor_id' => ['required', 'exists:doctors,id'],
            'booking_date' => ['required', 'date', 'after_or_equal:today'],
            'booking_time' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
        ];
    }

    /**
     * Custom validation logic to ensure integrity (anti-tamper & schedule conflict checks).
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $complaintId = $this->input('complaint_id');
            $doctorId = $this->input('doctor_id');
            $bookingDate = $this->input('booking_date');
            $bookingTime = $this->input('booking_time');

            if ($complaintId && $doctorId) {
                $complaint = Complaint::find($complaintId);
                $doctor = Doctor::find($doctorId);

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

    /**
     * Custom validation error messages.
     */
    public function messages(): array
    {
        return [
            'complaint_id.required' => 'Keluhan wajib dipilih.',
            'complaint_id.exists' => 'Keluhan tidak terdaftar di sistem.',
            'doctor_id.required' => 'Dokter wajib dipilih.',
            'doctor_id.exists' => 'Dokter tidak terdaftar di sistem.',
            'booking_date.required' => 'Tanggal kunjungan wajib diisi.',
            'booking_date.date' => 'Format tanggal tidak valid.',
            'booking_date.after_or_equal' => 'Tanggal kunjungan tidak boleh di masa lalu.',
            'booking_time.required' => 'Waktu kunjungan wajib diisi.',
            'booking_time.regex' => 'Format jam kunjungan harus HH:MM.',
        ];
    }
}
