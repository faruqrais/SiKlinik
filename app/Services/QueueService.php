<?php

namespace App\Services;

use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class QueueService
{
    /**
     * Generate the next daily queue number (e.g. A-001, A-002) safely within a transaction.
     *
     * @return array{queue_number: string, queue_sequence: int}
     */
    public function generateNextQueueNumber(string $bookingDate): array
    {
        return DB::transaction(function () use ($bookingDate) {
            $maxSequence = Visit::withTrashed()
                ->whereDate('booking_date', $bookingDate)
                ->lockForUpdate()
                ->max('queue_sequence');

            $nextSequence = ((int) $maxSequence) + 1;
            $queueNumber = sprintf('A-%03d', $nextSequence);

            return [
                'queue_number' => $queueNumber,
                'queue_sequence' => $nextSequence,
            ];
        });
    }

    /**
     * Normalize time values (e.g. 09:00 or 09:00:00) to H:i format.
     */
    public function normalizeTime(string $time): string
    {
        $trimmed = trim($time);

        if (preg_match('/^(\d{2}:\d{2})/', $trimmed, $matches)) {
            return $matches[1];
        }

        return $trimmed;
    }

    /**
     * Check whether a doctor already has an active booking at the exact date and time slot.
     */
    public function hasScheduleConflict(int $doctorId, string $bookingDate, string $bookingTime, ?int $ignoreVisitId = null): bool
    {
        $normalized = $this->normalizeTime($bookingTime);
        $withSeconds = $normalized.':00';

        $query = Visit::where('doctor_id', $doctorId)
            ->whereDate('booking_date', $bookingDate)
            ->whereIn('status', ['menunggu', 'dikonfirmasi'])
            ->where(function ($timeQuery) use ($normalized, $withSeconds) {
                $timeQuery->where('booking_time', $normalized)
                    ->orWhere('booking_time', $withSeconds);
            });

        if ($ignoreVisitId !== null) {
            $query->where('id', '!=', $ignoreVisitId);
        }

        return $query->exists();
    }

    /**
     * Get booked time slots (in H:i format) for a doctor on a specific date.
     *
     * @return array<int, string>
     */
    public function getBookedSlots(int $doctorId, string $bookingDate): array
    {
        return Visit::where('doctor_id', $doctorId)
            ->whereDate('booking_date', $bookingDate)
            ->whereIn('status', ['menunggu', 'dikonfirmasi'])
            ->whereNotNull('booking_time')
            ->orderBy('booking_time', 'asc')
            ->pluck('booking_time')
            ->map(fn ($time) => $this->normalizeTime((string) $time))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Mask a patient's name for public queue display (PII protection).
     */
    public function maskPatientName(?string $name): string
    {
        if (! $name) {
            return 'Pasien';
        }

        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $masked = [];

        foreach ($parts as $index => $part) {
            $length = mb_strlen($part);
            if ($index === 0) {
                if ($length <= 2) {
                    $masked[] = mb_substr($part, 0, 1).'*';
                } else {
                    $masked[] = mb_substr($part, 0, 2).str_repeat('*', max(2, $length - 2));
                }
            } else {
                $masked[] = mb_substr($part, 0, 1).'.';
            }
        }

        return implode(' ', $masked);
    }

    /**
     * Build a live queue snapshot for the clinic waiting-room display.
     *
     * @return array<string, mixed>
     */
    public function getLiveQueueSnapshot(?string $date = null): array
    {
        $targetDate = $date ?: Carbon::today()->toDateString();

        $bookings = Visit::with(['doctor', 'patient'])
            ->whereDate('booking_date', $targetDate)
            ->whereNotNull('queue_number')
            ->orderBy('queue_sequence', 'asc')
            ->get();

        $called = $bookings
            ->where('status', 'dikonfirmasi')
            ->sortByDesc(fn ($visit) => $visit->called_at?->timestamp ?? $visit->updated_at?->timestamp ?? 0)
            ->values();

        $waiting = $bookings
            ->where('status', 'menunggu')
            ->sortBy('queue_sequence')
            ->values();

        $completedCount = $bookings->where('status', 'selesai')->count();
        $cancelledCount = $bookings->where('status', 'dibatalkan')->count();

        $formatItem = function (Visit $visit): array {
            return [
                'id' => $visit->id,
                'queue_number' => $visit->queue_number,
                'booking_code' => $visit->booking_code,
                'patient_masked' => $this->maskPatientName($visit->patient?->name),
                'doctor_name' => $visit->doctor?->name ?? 'Dokter Klinik',
                'specialization' => $visit->doctor?->specialization ?? 'Umum',
                'booking_time' => $visit->booking_time ? $this->normalizeTime((string) $visit->booking_time) : '-',
                'status' => $visit->status,
                'called_at' => $visit->called_at?->format('H:i:s'),
            ];
        };

        $currentCalling = $called->first();

        return [
            'date' => $targetDate,
            'date_formatted' => Carbon::parse($targetDate)->format('d M Y'),
            'updated_at' => now()->format('H:i:s'),
            'summary' => [
                'total' => $bookings->count(),
                'waiting' => $waiting->count(),
                'in_service' => $called->count(),
                'completed' => $completedCount,
                'cancelled' => $cancelledCount,
            ],
            'current_calling' => $currentCalling ? $formatItem($currentCalling) : null,
            'active_calls' => $called->map($formatItem)->all(),
            'waiting_list' => $waiting->map($formatItem)->all(),
        ];
    }
}
