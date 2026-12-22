<?php
declare(strict_types=1);

if (!defined('DMC_LOG_DIR')) {
    define('DMC_LOG_DIR', dirname(__DIR__) . '/logs');
}

if (!function_exists('dmc_log')) {
    /**
     * Append a line to logs/register.log. Rotates at 2 MB.
     * $context is JSON-encoded as key=value pairs on the same line.
     */
    function dmc_log(string $level, string $message, array $context = []): void
    {
        if (!is_dir(DMC_LOG_DIR)) {
            @mkdir(DMC_LOG_DIR, 0755, true);
        }

        $file = DMC_LOG_DIR . '/register.log';

        if (is_file($file) && filesize($file) > 2 * 1024 * 1024) {
            @rename($file, $file . '.1');
        }

        $line = '[' . date('Y-m-d H:i:s') . '] ' . strtoupper($level) . ' ' . $message;
        if ($context) {
            $line .= ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        $line .= "\n";

        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('dmc_log_exception')) {
    function dmc_log_exception(Throwable $e, string $tag = ''): void
    {
        dmc_log('error', ($tag ? "$tag: " : '') . get_class($e) . ': ' . $e->getMessage(), [
            'file'  => $e->getFile(),
            'line'  => $e->getLine(),
            'trace' => array_slice(explode("\n", $e->getTraceAsString()), 0, 6),
        ]);
    }
}