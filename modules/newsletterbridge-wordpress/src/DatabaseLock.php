<?php

declare(strict_types=1);

namespace NewsletterBridge\WordPress;

use NewsletterBridge\Lock;

/** MySQL's named locks: the server frees them when a request dies, and nothing is stored. */
final class DatabaseLock implements Lock
{
    private const WAIT_SECONDS = 5;

    public function hold(string $key, \Closure $work): mixed
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!$wpdb instanceof \wpdb) {
            return $work();
        }
        // WordPress writes failed queries to the error log, with the address in them.
        $quiet = $wpdb->suppress_errors(true);
        // Keyed hash: the key holds an address. The site's own salts keep sites on one server apart.
        $name = 'newsletterbridge_' . wp_hash($key);
        try {
            $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, self::WAIT_SECONDS));

            return $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
            $wpdb->suppress_errors($quiet);
        }
    }
}
