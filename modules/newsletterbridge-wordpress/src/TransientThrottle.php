<?php

declare(strict_types=1);

namespace NewsletterBridge\WordPress;

use NewsletterBridge\Throttle;

final class TransientThrottle implements Throttle
{
    /** Also removed by build/wordpress/uninstall.php. */
    public const PREFIX = 'newsletterbridge_';

    public function allow(string $key, int $seconds): bool
    {
        // Keyed hash: the key holds an address, and the database must not.
        $name = self::PREFIX . wp_hash($key);
        if (get_transient($name) !== false) {
            return false;
        }
        set_transient($name, 1, $seconds);

        return true;
    }
}
