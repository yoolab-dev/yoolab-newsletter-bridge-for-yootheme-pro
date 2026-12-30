<?php

declare(strict_types=1);

namespace NewsletterBridge;

/** One JSON line per event on the PHP error log. Never pass an address, a name or any submitted value. */
final class Log
{
    /** @param array<string, scalar> $context */
    public static function write(string $level, string $event, array $context = []): void
    {
        error_log((string) json_encode(['plugin' => 'newsletterbridge', 'level' => $level, 'event' => $event] + $context, JSON_UNESCAPED_SLASHES));
    }

    /** A fault while handling a submission: class and place only, the message may quote the address. */
    public static function fault(string $where, \Throwable $e): void
    {
        self::write('error', 'failed', ['where' => $where] + self::place($e));
    }

    /** @return array{error: string, at: string} */
    public static function place(\Throwable $e): array
    {
        return ['error' => $e::class, 'at' => basename($e->getFile()) . ':' . $e->getLine()];
    }
}
