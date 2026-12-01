<?php

namespace App\Logging;

use App\Services\RedisLogService;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;

class RedisLogHandler extends AbstractProcessingHandler
{
    public function __construct(
        private readonly RedisLogService $redisLogService,
        int|string|Level $level = Level::Debug,
        bool $bubble = true
    ) {
        parent::__construct($level, $bubble);
    }

    protected function write(LogRecord $record): void
    {
        $this->redisLogService->push(
            $record->level->getName(),
            $record->message,
            $record->context
        );
    }
}
