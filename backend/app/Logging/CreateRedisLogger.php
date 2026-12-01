<?php

namespace App\Logging;

use App\Services\RedisLogService;
use Monolog\Logger;

class CreateRedisLogger
{
    /**
     * Create a custom Monolog instance backed by RedisLogHandler.
     *
     * @param  array<string, mixed>  $config
     */
    public function __invoke(array $config): Logger
    {
        $logger = new Logger('redis');
        $level = $config['level'] ?? 'debug';

        $logger->pushHandler(new RedisLogHandler(
            app(RedisLogService::class),
            $level
        ));

        return $logger;
    }
}
