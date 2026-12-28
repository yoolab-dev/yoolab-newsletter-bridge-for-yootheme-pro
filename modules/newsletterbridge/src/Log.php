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
}
