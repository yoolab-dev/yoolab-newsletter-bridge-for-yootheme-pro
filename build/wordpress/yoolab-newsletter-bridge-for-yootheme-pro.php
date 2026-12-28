<?php
/**
 * Plugin Name: Yoolab Newsletter Bridge for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-newsletter-bridge-for-yootheme-pro
 * Description: Subscribes the visitors of a Yoolab Bridged Forms form to an AcyMailing list when they tick the box. Not affiliated with YOOtheme GmbH or AcyMailing.
 * Version: {{VERSION}}
 * Author: Lucas C.S.
 * Author URI: https://github.com/lucascouts
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-newsletter-bridge-for-yootheme-pro
 * Requires at least: 6.4
 * Requires PHP: 8.3
 */

defined('ABSPATH') || exit();

use YOOtheme\Application;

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

    require __DIR__ . '/vendor/autoload.php';

    Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
});
