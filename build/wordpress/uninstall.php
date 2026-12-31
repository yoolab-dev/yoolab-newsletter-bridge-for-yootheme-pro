<?php

/**
 * Runs when the plugin is deleted from Plugins. Removes its own data only: which form subscribes to
 * which list, and the resend timers. Subscribers and lists belong to AcyMailing and stay.
 */

defined('WP_UNINSTALL_PLUGIN') || exit();

$newsletterbridgeUninstallSite = static function (): void {
    delete_option('newsletterbridge_forms');
    $wpdb = $GLOBALS['wpdb'] ?? null;
    if (!$wpdb instanceof wpdb) {
        return;
    }
    foreach (['_transient_newsletterbridge_', '_transient_timeout_newsletterbridge_'] as $prefix) {
        // The table name goes in as %i: prepare() takes a fixed text. It declares "no query" too; nothing is run then.
        $query = $wpdb->prepare('DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like($prefix) . '%');
        if (is_string($query)) {
            $wpdb->query($query);
        }
    }
};

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $newsletterbridgeSiteId) {
        switch_to_blog((int) $newsletterbridgeSiteId);
        $newsletterbridgeUninstallSite();
        restore_current_blog();
    }
} else {
    $newsletterbridgeUninstallSite();
}
