<?php

declare(strict_types=1);

namespace NewsletterBridge\Joomla;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use NewsletterBridge\Lock;
use NewsletterBridge\Log;

/** MySQL's named locks: the server frees them when a request dies, and nothing is stored. None on PostgreSQL. */
final class DatabaseLock implements Lock
{
    private const WAIT_SECONDS = 5;

    public function hold(string $key, \Closure $work): mixed
    {
        // The site's own secret in the hash keeps sites on one server apart. MySQL takes 64 characters.
        $name = 'newsletterbridge_' . substr(KeyedHash::of($key), 0, 40);
        self::query("GET_LOCK('{$name}', " . self::WAIT_SECONDS . ')');
        try {
            return $work();
        } finally {
            self::query("RELEASE_LOCK('{$name}')");
        }
    }

    /** @param string $call our own hash and number only, never a visitor's text */
    private static function query(string $call): void
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            if ($db->getServerType() === 'mysql') {
                $db->setQuery("SELECT {$call}")->loadResult();
            }
        } catch (\Throwable $e) {
            Log::write('warning', 'lock_unavailable', ['error' => $e::class]);
        }
    }
}
