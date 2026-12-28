<?php

declare(strict_types=1);

namespace NewsletterBridge\WordPress;

use Bfforms\Events;
use NewsletterBridge\Provider;
use NewsletterBridge\Requirements;

/** Says what is missing before anyone can be subscribed, on the Dashboard and Plugins screens. */
final class Notices
{
    public function __construct(private readonly Provider $provider) {}

    public function show(): void
    {
        if (!current_user_can('activate_plugins') || !in_array(get_current_screen()?->id, ['dashboard', 'plugins'], true)) {
            return;
        }
        // Bridged Forms' events exist since 0.7.0; the class came with them.
        $message = Requirements::problem(class_exists(Events::class), $this->provider);
        if ($message !== '') {
            printf('<div class="notice notice-warning"><p><strong>Yoolab Newsletter Bridge:</strong> %s</p></div>', esc_html($message));
        }
    }
}
