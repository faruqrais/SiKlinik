<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class RedisLogService
{
    /**
     * Sensitive field names that must always be redacted before persisting logs.
     *
     * @var array<int, string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        '_token',
        'csrf_token',
        'token',
        'authorization',
        'cookie',
        'secret',
        'api_key',
        'nik',
    ];

    private string $logKey;

    private int $maxItems;

    private string $lastActiveDriver = 'uninitialized';

    public function __construct()
    {
        $this->logKey = (string) config('services.redis_log.key', 'siklinik:logs');
        $this->maxItems = max(50, (int) config('services.redis_log.max_items', 500));
    }

    /**
     * Push a structured log entry into Redis (Upstash REST -> Native Redis TCP -> Fallback File).
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function push(string $level, string $message, array $context = []): array
    {
        $entry = [
            'id' => (string) Str::uuid(),
            'timestamp' => now()->toIso8601String(),
            'level' => strtoupper($level),
            'message' => $message,
            'context' => $this->sanitizeContext($context),
            'env' => (string) config('app.env', 'local'),
        ];

        $encoded = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return $entry;
        }

        if ($this->hasUpstashConfig() && $this->pushToUpstash($encoded)) {
            $this->lastActiveDriver = 'upstash_rest';

            return $entry;
        }

        if ($this->shouldTryTcpRedis() && $this->pushToRedisTcp($encoded)) {
            $this->lastActiveDriver = 'redis_tcp';

            return $entry;
        }

        $this->pushToFallbackFile($encoded);
        $this->lastActiveDriver = 'fallback_file';

        return $entry;
    }

    /**
     * Fetch recent log entries with optional level and keyword filtering.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit = 100, ?string $level = null, ?string $search = null): array
    {
        $rawItems = null;

        if ($this->hasUpstashConfig()) {
            $rawItems = $this->readFromUpstash($this->maxItems);
            if ($rawItems !== null) {
                $this->lastActiveDriver = 'upstash_rest';
            }
        }

        if ($rawItems === null && $this->shouldTryTcpRedis()) {
            $rawItems = $this->readFromRedisTcp($this->maxItems);
            if ($rawItems !== null) {
                $this->lastActiveDriver = 'redis_tcp';
            }
        }

        if ($rawItems === null) {
            $rawItems = $this->readFromFallbackFile($this->maxItems);
            $this->lastActiveDriver = 'fallback_file';
        }

        $entries = [];
        $normalizedLevel = $level ? strtoupper(trim($level)) : null;
        $normalizedSearch = $search ? mb_strtolower(trim($search)) : null;

        foreach ($rawItems as $raw) {
            if (! is_string($raw) || $raw === '') {
                continue;
            }
            $decoded = json_decode($raw, true);
            if (! is_array($decoded)) {
                continue;
            }

            if ($normalizedLevel && strtoupper((string) ($decoded['level'] ?? '')) !== $normalizedLevel) {
                continue;
            }

            if ($normalizedSearch) {
                $haystack = mb_strtolower(
                    ($decoded['message'] ?? '').' '.json_encode($decoded['context'] ?? [])
                );
                if (! str_contains($haystack, $normalizedSearch)) {
                    continue;
                }
            }

            $entries[] = $decoded;
            if (count($entries) >= $limit) {
                break;
            }
        }

        return $entries;
    }

    /**
     * Clear all stored log entries from the active backend.
     */
    public function clear(): bool
    {
        $cleared = false;

        if ($this->hasUpstashConfig()) {
            $cleared = $this->executeUpstashCommand(['DEL', $this->logKey]) !== null;
        } elseif ($this->shouldTryTcpRedis()) {
            $cleared = $this->executeRedisTcpCommand(['DEL', $this->logKey]) !== null;
        }

        $fallbackPath = $this->fallbackPath();
        if (file_exists($fallbackPath)) {
            @unlink($fallbackPath);
            $cleared = true;
        }

        return $cleared;
    }

    /**
     * Return safe diagnostic status metadata about the Redis logging backend (never exposes credentials).
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $driver = $this->lastActiveDriver;

        if ($driver === 'uninitialized') {
            if ($this->hasUpstashConfig() && $this->executeUpstashCommand(['PING']) !== null) {
                $driver = 'upstash_rest';
            } elseif ($this->shouldTryTcpRedis() && $this->executeRedisTcpCommand(['PING']) !== null) {
                $driver = 'redis_tcp';
            } else {
                $driver = 'fallback_file';
            }
            $this->lastActiveDriver = $driver;
        }

        $labelMap = [
            'upstash_rest' => 'Upstash Redis (REST API)',
            'redis_tcp' => 'Redis Server (TCP RESP)',
            'fallback_file' => 'Local Buffer Fallback (Redis Offline)',
        ];

        return [
            'driver' => $driver,
            'label' => $labelMap[$driver] ?? 'Unknown',
            'connected' => in_array($driver, ['upstash_rest', 'redis_tcp'], true),
            'log_key' => $this->logKey,
            'max_items' => $this->maxItems,
        ];
    }

    /**
     * Recursively sanitize sensitive fields from context arrays before logging.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public function sanitizeContext(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            $isSensitive = false;

            foreach (self::SENSITIVE_KEYS as $blocked) {
                if (str_contains($lowerKey, $blocked)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $sanitized[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->sanitizeContext($value);
            } elseif (is_object($value)) {
                $sanitized[$key] = method_exists($value, '__toString')
                    ? (string) $value
                    : get_class($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    private function hasUpstashConfig(): bool
    {
        return filled(config('services.upstash_redis.url'))
            && filled(config('services.upstash_redis.token'));
    }

    private function shouldTryTcpRedis(): bool
    {
        if (config('app.env') === 'testing') {
            return false;
        }

        return filled(config('database.redis.default.host'));
    }

    private function pushToUpstash(string $encoded): bool
    {
        $pushed = $this->executeUpstashCommand(['LPUSH', $this->logKey, $encoded]);
        if ($pushed === null) {
            return false;
        }

        $this->executeUpstashCommand(['LTRIM', $this->logKey, 0, $this->maxItems - 1]);

        return true;
    }

    /**
     * @return array<int, string>|null
     */
    private function readFromUpstash(int $limit): ?array
    {
        $result = $this->executeUpstashCommand(['LRANGE', $this->logKey, 0, max(0, $limit - 1)]);

        return is_array($result) ? $result : null;
    }

    /**
     * @param  array<int, mixed>  $command
     */
    private function executeUpstashCommand(array $command): mixed
    {
        try {
            $url = rtrim((string) config('services.upstash_redis.url'), '/');
            $token = (string) config('services.upstash_redis.token');

            $response = Http::timeout(2)
                ->withToken($token)
                ->acceptJson()
                ->post($url, $command);

            if (! $response->successful()) {
                return null;
            }

            return $response->json('result');
        } catch (Throwable) {
            return null;
        }
    }

    private function pushToRedisTcp(string $encoded): bool
    {
        $pushed = $this->executeRedisTcpCommand(['LPUSH', $this->logKey, $encoded]);
        if ($pushed === null) {
            return false;
        }

        $this->executeRedisTcpCommand(['LTRIM', $this->logKey, '0', (string) ($this->maxItems - 1)]);

        return true;
    }

    /**
     * @return array<int, string>|null
     */
    private function readFromRedisTcp(int $limit): ?array
    {
        $result = $this->executeRedisTcpCommand(['LRANGE', $this->logKey, '0', (string) max(0, $limit - 1)]);

        return is_array($result) ? $result : null;
    }

    /**
     * Minimal, dependency-free RESP TCP client so Redis logging works even without phpredis/predis.
     *
     * @param  array<int, string>  $command
     */
    private function executeRedisTcpCommand(array $command): mixed
    {
        $host = (string) config('database.redis.default.host', '127.0.0.1');
        $port = (int) config('database.redis.default.port', 6379);
        $password = config('database.redis.default.password');

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            "tcp://{$host}:{$port}",
            $errno,
            $errstr,
            0.5
        );

        if (! is_resource($socket)) {
            return null;
        }

        stream_set_timeout($socket, 1);

        try {
            if (is_string($password) && $password !== '' && $password !== 'null') {
                fwrite($socket, $this->encodeResp(['AUTH', $password]));
                $authReply = $this->readResp($socket);
                if ($authReply === null) {
                    return null;
                }
            }

            fwrite($socket, $this->encodeResp($command));

            return $this->readResp($socket);
        } catch (Throwable) {
            return null;
        } finally {
            fclose($socket);
        }
    }

    /**
     * @param  array<int, string>  $parts
     */
    private function encodeResp(array $parts): string
    {
        $payload = '*'.count($parts)."\r\n";
        foreach ($parts as $part) {
            $str = (string) $part;
            $payload .= '$'.strlen($str)."\r\n{$str}\r\n";
        }

        return $payload;
    }

    /**
     * @param  resource  $socket
     */
    private function readResp($socket): mixed
    {
        $line = fgets($socket);
        if ($line === false) {
            return null;
        }

        $prefix = $line[0] ?? '';
        $body = rtrim(substr($line, 1), "\r\n");

        return match ($prefix) {
            '+' => $body,
            ':' => (int) $body,
            '-' => null,
            '$' => $this->readBulkString($socket, (int) $body),
            '*' => $this->readArrayResp($socket, (int) $body),
            default => null,
        };
    }

    /**
     * @param  resource  $socket
     */
    private function readBulkString($socket, int $length): ?string
    {
        if ($length < 0) {
            return null;
        }

        $data = '';
        $remaining = $length + 2; // include trailing CRLF
        while ($remaining > 0) {
            $chunk = fread($socket, $remaining);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $data .= $chunk;
            $remaining -= strlen($chunk);
        }

        return substr($data, 0, $length);
    }

    /**
     * @param  resource  $socket
     * @return array<int, mixed>|null
     */
    private function readArrayResp($socket, int $count): ?array
    {
        if ($count < 0) {
            return null;
        }

        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = $this->readResp($socket);
        }

        return $items;
    }

    private function fallbackPath(): string
    {
        $dir = is_writable(storage_path('logs'))
            ? storage_path('logs')
            : sys_get_temp_dir();

        return rtrim($dir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'redis-logs-buffer.jsonl';
    }

    private function pushToFallbackFile(string $encoded): void
    {
        $path = $this->fallbackPath();
        $existing = file_exists($path)
            ? (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [])
            : [];

        array_unshift($existing, $encoded);
        $existing = array_slice($existing, 0, $this->maxItems);

        @file_put_contents($path, implode(PHP_EOL, $existing).PHP_EOL, LOCK_EX);
    }

    /**
     * @return array<int, string>
     */
    private function readFromFallbackFile(int $limit): array
    {
        $path = $this->fallbackPath();
        if (! file_exists($path)) {
            return [];
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        return array_slice($lines, 0, $limit);
    }
}
