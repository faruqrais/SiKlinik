<?php

namespace App\Http\Controllers;

use App\Services\QueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QueueMonitorController extends Controller
{
    public function __construct(
        private readonly QueueService $queueService
    ) {}

    /**
     * Render the public clinic Live Queue Monitor display.
     */
    public function index(Request $request): View
    {
        $date = $this->resolveDate($request->query('date'));
        $snapshot = $this->queueService->getLiveQueueSnapshot($date);

        return view('queue.monitor', compact('snapshot'));
    }

    /**
     * Return live queue JSON payload for real-time polling.
     */
    public function data(Request $request): JsonResponse
    {
        $date = $this->resolveDate($request->query('date'));
        $snapshot = $this->queueService->getLiveQueueSnapshot($date);

        return response()
            ->json($snapshot)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /**
     * Validate optional date query parameter strictly (YYYY-MM-DD).
     */
    private function resolveDate(mixed $rawDate): ?string
    {
        if (is_string($rawDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)) {
            return $rawDate;
        }

        return null;
    }
}
