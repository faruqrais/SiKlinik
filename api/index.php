<?php

/**
 * Vercel Serverless Entrypoint for SiKlinik (Laravel 12).
 * Prepares writable /tmp directories required on Vercel's read-only filesystem
 * before forwarding execution to Laravel's public/index.php.
 */
$tmpDirs = [
    '/tmp/storage/framework/views',
    '/tmp/storage/framework/cache',
    '/tmp/storage/framework/sessions',
    '/tmp/storage/logs',
];

foreach ($tmpDirs as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

require __DIR__.'/../public/index.php';
