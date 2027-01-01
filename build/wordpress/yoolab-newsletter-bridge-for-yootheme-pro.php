<?php
/**
 * Plugin Name: Yoolab Newsletter Bridge for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-newsletter-bridge-for-yootheme-pro
 * Description: Subscribes the visitors of a Yoolab Bridged Forms form to an AcyMailing list when they tick the box. Not affiliated with YOOtheme GmbH or AcyMailing.
 * Version: {{VERSION}}
 * Author: Yoolab
 * Author URI: https://yoolab.dev
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-newsletter-bridge-for-yootheme-pro
 * Domain Path: /languages
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Update URI: https://github.com/yoolab-dev/yoolab-newsletter-bridge-for-yootheme-pro
 */

defined('ABSPATH') || exit();

use NewsletterBridge\WordPress\Updates;
use YOOtheme\Application;

// WordPress reads the .mo file of the exact language only: German (formal), Mexican Spanish and the like get ours.
add_filter('load_textdomain_mofile', static function ($file, $domain) {
    if ($domain !== 'yoolab-newsletter-bridge-for-yootheme-pro' || !is_string($file) || is_file($file) || preg_match('/-(de|es|pt)_\w+\.mo$/D', $file, $language) !== 1) {
        return $file;
    }

    return __DIR__ . '/languages/yoolab-newsletter-bridge-for-yootheme-pro-' . ['de' => 'de_DE', 'es' => 'es_ES', 'pt' => 'pt_BR'][$language[1]] . '.mo';
}, 10, 2);

// First and on its own, so a release that breaks can still be replaced from the dashboard. Not in a WordPress.org build.
if (is_file(__DIR__ . '/modules/newsletterbridge-wordpress/src/Updates.php')) {
    require_once __DIR__ . '/modules/newsletterbridge-wordpress/src/Updates.php';
    (new Updates(
        plugin_basename(__FILE__),
        'https://github.com/yoolab-dev/yoolab-newsletter-bridge-for-yootheme-pro',
        'yoolab-newsletter-bridge-for-yootheme-pro',
        'Yoolab Newsletter Bridge for YOOtheme Pro',
    ))->register();
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert, and tell administrators why.
    if (!class_exists(Application::class, false)) {
        add_action('admin_notices', function () {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-warning"><p>%s</p></div>',
                    esc_html__('Yoolab Newsletter Bridge for YOOtheme Pro does nothing: YOOtheme Pro is not the active theme.', 'yoolab-newsletter-bridge-for-yootheme-pro'),
                );
            }
        });

        return;
    }

    try {
        foreach (['/vendor/autoload.php', '/modules/newsletterbridge/bootstrap.php', '/modules/newsletterbridge-wordpress/bootstrap.php'] as $file) {
            // Requiring a missing file ends the request; no catch would see it.
            is_file(__DIR__ . $file) || throw new \RuntimeException('Missing file: ' . $file);
        }
        require_once __DIR__ . '/vendor/autoload.php';
        Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
    } catch (\Throwable $e) {
        // A damaged installation: site and forms go on without the plugin. No class of ours can be relied on here.
        error_log('newsletterbridge ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        add_action('admin_notices', function () {
            if (current_user_can('activate_plugins')) {
                echo '<div class="notice notice-error"><p>' . esc_html__('Yoolab Newsletter Bridge could not start, so nobody is subscribed. The PHP error log has the reason; installing the plugin again usually repairs it.', 'yoolab-newsletter-bridge-for-yootheme-pro') . '</p></div>';
            }
        });
    }
});
