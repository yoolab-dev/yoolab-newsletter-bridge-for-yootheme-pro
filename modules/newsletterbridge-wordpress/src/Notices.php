<?php

declare(strict_types=1);

namespace NewsletterBridge\WordPress;

use Bfforms\Events;
use NewsletterBridge\Guard;
use NewsletterBridge\Provider;
use NewsletterBridge\Requirements;

use function YOOtheme\app;

/** Says what is missing before anyone can be subscribed, on the Dashboard and Plugins screens. */
final class Notices
{
    public static function show(): void
    {
        if (!current_user_can('activate_plugins') || !in_array(get_current_screen()?->id, ['dashboard', 'plugins'], true)) {
            return;
        }
        $message = Guard::run('notices', static fn(): string => Requirements::problem(self::bridgedForms(), app(Provider::class)), '');
        if ($message !== '') {
            printf('<div class="notice notice-warning"><p><strong>Yoolab Newsletter Bridge:</strong> %s</p></div>', esc_html($message));
        }
    }

    /** The version of the active Bridged Forms, wherever it is installed; null when its events are not there. */
    private static function bridgedForms(): ?string
    {
        if (!class_exists(Events::class)) {
            return null;
        }
        $folder = explode('/', plugin_basename((string) (new \ReflectionClass(Events::class))->getFileName()))[0];
        foreach (get_plugins('/' . $folder) as $plugin) {
            return is_string($plugin['Version'] ?? null) ? $plugin['Version'] : null;
        }

        return null;
    }
}
