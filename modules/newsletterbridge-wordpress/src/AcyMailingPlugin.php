<?php

declare(strict_types=1);

namespace NewsletterBridge\WordPress;

final class AcyMailingPlugin
{
    private const PLUGIN = 'acymailing/index.php';

    /** AcyMailing's init.php when the plugin is active on this site or on the whole network, else ''. */
    public static function init(): string
    {
        $active = in_array(self::PLUGIN, (array) get_option('active_plugins', []), true)
            || (is_multisite() && isset(((array) get_site_option('active_sitewide_plugins', []))[self::PLUGIN]));

        return $active ? WP_PLUGIN_DIR . '/acymailing/back/Core/init.php' : '';
    }
}
