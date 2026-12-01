<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class RequestActivityLogger
{
    /**
     * Log mutating requests, slow responses, and HTTP errors to Redis.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);
        $response = $next($request);
        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        $statusCode = $response->getStatusCode();
        $method = $request->method();
        $isMutating = in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        $isError = $statusCode >= 400;
        $isSlow = $durationMs >= 500;

        if ($isMutating || $isError || $isSlow) {
            $level = $statusCode >= 500
                ? 'error'
                : (($isError || $isSlow) ? 'warning' : 'info');

            $eventName = $statusCode >= 500
                ? 'http.server_error'
                : ($isSlow ? 'http.slow_request' : ($isError ? 'http.client_error' : 'http.activity'));

            Log::channel('redis')->log($level, $eventName, [
                'method' => $method,
                'path' => '/'.ltrim($request->path(), '/'),
                'status' => $statusCode,
                'duration_ms' => $durationMs,
                'user_id' => $request->user()?->id,
                'user_role' => $request->user()?->role ?? 'guest',
                'ip' => $request->ip(),
            ]);
        }

        return $response;
    }
}
