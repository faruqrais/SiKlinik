<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\RedisLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class LogViewerController extends Controller
{
    public function __construct(
        private readonly RedisLogService $redisLogService
    ) {}

    /**
     * Display recent application logs stored in Redis with level & keyword filters.
     */
    public function index(Request $request): View
    {
        $level = $request->query('level');
        $search = $request->query('q');

        $allowedLevels = ['DEBUG', 'INFO', 'WARNING', 'ERROR', 'CRITICAL'];
        $selectedLevel = is_string($level) && in_array(strtoupper($level), $allowedLevels, true)
            ? strtoupper($level)
            : null;
        $searchTerm = is_string($search) ? trim(mb_substr($search, 0, 100)) : null;

        $allLogs = $this->redisLogService->recent(200);
        $logs = ($selectedLevel || $searchTerm)
            ? $this->redisLogService->recent(100, $selectedLevel, $searchTerm)
            : array_slice($allLogs, 0, 100);

        $stats = [
            'total' => count($allLogs),
            'info' => count(array_filter($allLogs, fn ($item) => strtoupper((string) ($item['level'] ?? '')) === 'INFO')),
            'warning' => count(array_filter($allLogs, fn ($item) => strtoupper((string) ($item['level'] ?? '')) === 'WARNING')),
            'error' => count(array_filter($allLogs, fn ($item) => in_array(strtoupper((string) ($item['level'] ?? '')), ['ERROR', 'CRITICAL'], true))),
        ];

        $redisStatus = $this->redisLogService->status();

        return view('admin.logs.index', [
            'logs' => $logs,
            'stats' => $stats,
            'redisStatus' => $redisStatus,
            'selectedLevel' => $selectedLevel,
            'searchTerm' => $searchTerm,
        ]);
    }

    /**
     * Trigger a controlled debugging scenario log entry for UAS demonstration.
     */
    public function simulate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'case' => ['required', 'in:slot_conflict,slow_query,runtime_error'],
        ]);

        $adminId = Auth::id();

        if ($validated['case'] === 'slot_conflict') {
            Log::channel('redis')->warning('debug.booking_slot_conflict', [
                'case' => 'Kasus 1: Bentrok Jadwal Dokter',
                'admin_id' => $adminId,
                'doctor_id' => 2,
                'booking_date' => now()->toDateString(),
                'booking_time' => '09:00',
                'resolution' => 'BookingRequest menolak slot ganda sebelum insert database.',
            ]);
            $msg = 'Simulasi Kasus 1 (WARNING - Konflik Slot Jadwal) berhasil dicatat ke Redis.';
        } elseif ($validated['case'] === 'slow_query') {
            Log::channel('redis')->warning('debug.slow_response_detected', [
                'case' => 'Kasus 2: Respon Lambat Endpoint Antrean',
                'admin_id' => $adminId,
                'endpoint' => '/queue-monitor/data',
                'duration_ms' => 742.5,
                'threshold_ms' => 500,
                'resolution' => 'Tambahkan eager loading relasi doctor & patient serta index pada booking_date.',
            ]);
            $msg = 'Simulasi Kasus 2 (WARNING - Slow Response) berhasil dicatat ke Redis.';
        } else {
            Log::channel('redis')->error('debug.pdf_render_exception', [
                'case' => 'Kasus 3: Kegagalan Render Struk / Missing Data',
                'admin_id' => $adminId,
                'booking_code' => 'SKL-DEMO-9999',
                'exception' => 'ModelNotFoundException',
                'resolution' => 'Gunakan firstOrFail() + kepemilikan patient_id tervalidasi dan tampilkan pesan error generik.',
            ]);
            $msg = 'Simulasi Kasus 3 (ERROR - Runtime Exception) berhasil dicatat ke Redis.';
        }

        return redirect()->route('admin.logs.index')->with('success', $msg);
    }

    /**
     * Clear all stored logs from Redis.
     */
    public function clear(): RedirectResponse
    {
        $this->redisLogService->clear();

        Log::channel('redis')->info('logs.cleared', [
            'admin_id' => Auth::id(),
        ]);

        return redirect()->route('admin.logs.index')->with('success', 'Riwayat log Redis berhasil dibersihkan.');
    }
}
