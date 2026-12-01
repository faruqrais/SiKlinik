<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Doctor extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'specialization',
        'specialization_id',
        'schedule',
        'phone',
        'consultation_fee',
    ];

    /**
     * Get the specialization category associated with the doctor.
     */
    public function specializationCategory()
    {
        return $this->belongsTo(Specialization::class, 'specialization_id');
    }

    /**
     * Get the visits associated with the doctor.
     */
    public function visits()
    {
        return $this->hasMany(Visit::class);
    }

    /**
     * Validate whether a booking date & time matches this doctor's schedule string.
     * Returns null when valid, or an Indonesian error message when outside schedule.
     */
    public function validateBookingSchedule(string $date, string $time): ?string
    {
        $schedule = trim((string) $this->schedule);
        if ($schedule === '') {
            return null;
        }

        $dayMap = [
            'minggu' => 0,
            'senin' => 1,
            'selasa' => 2,
            'rabu' => 3,
            'kamis' => 4,
            'jumat' => 5,
            "jum'at" => 5,
            'sabtu' => 6,
        ];

        $lower = mb_strtolower($schedule);
        $allowedDays = [];

        if (str_contains($lower, 'setiap hari')) {
            $allowedDays = [0, 1, 2, 3, 4, 5, 6];
        } else {
            // Match day ranges like "Rabu - Jumat" or "Senin s/d Kamis"
            if (preg_match_all('/\b(minggu|senin|selasa|rabu|kamis|jum\'?at|sabtu)\s*(?:-|–|s\/d|s\.d\.?|sampai)\s*(minggu|senin|selasa|rabu|kamis|jum\'?at|sabtu)\b/iu', $lower, $rangeMatches, PREG_SET_ORDER)) {
                foreach ($rangeMatches as $match) {
                    $start = $dayMap[$match[1]] ?? null;
                    $end = $dayMap[$match[2]] ?? null;
                    if ($start !== null && $end !== null) {
                        $day = $start;
                        while (true) {
                            $allowedDays[$day] = true;
                            if ($day === $end) {
                                break;
                            }
                            $day = ($day + 1) % 7;
                        }
                    }
                }
            }

            // Also capture individual days like "Selasa & Jumat" or "Senin, Rabu, Jumat"
            if (preg_match_all('/\b(minggu|senin|selasa|rabu|kamis|jum\'?at|sabtu)\b/iu', $lower, $dayMatches)) {
                foreach ($dayMatches[1] as $dayName) {
                    if (isset($dayMap[$dayName])) {
                        $allowedDays[$dayMap[$dayName]] = true;
                    }
                }
            }

            $allowedDays = array_keys($allowedDays);
        }

        $bookingCarbon = Carbon::parse($date.' '.$time);

        if (! empty($allowedDays) && ! in_array($bookingCarbon->dayOfWeek, $allowedDays, true)) {
            return 'Dokter tidak praktek pada hari tersebut. Jadwal praktek: '.$this->schedule.'.';
        }

        // Match time range like "09:00 - 13:00" or "09.00 - 13.00"
        if (preg_match('/(\d{1,2})[:.](\d{2})\s*(?:-|–|s\/d|s\.d\.?|sampai)\s*(\d{1,2})[:.](\d{2})/iu', $lower, $timeMatch)) {
            $startMinutes = ((int) $timeMatch[1]) * 60 + ((int) $timeMatch[2]);
            $endMinutes = ((int) $timeMatch[3]) * 60 + ((int) $timeMatch[4]);
            $selectedMinutes = $bookingCarbon->hour * 60 + $bookingCarbon->minute;

            if ($selectedMinutes < $startMinutes || $selectedMinutes > $endMinutes) {
                return 'Jam kunjungan di luar jadwal praktek dokter ('.$this->schedule.').';
            }
        }

        return null;
    }
}
