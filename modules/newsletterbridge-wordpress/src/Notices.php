<?php

declare(strict_types=1);

namespace NewsletterBridge\WordPress;

use Bfforms\Events;
use NewsletterBridge\I18n;
use NewsletterBridge\Provider;

/** Says what is missing before anyone can be subscribed, on the Dashboard and Plugins screens. */
final class Notices
{
    public function __construct(private readonly Provider $provider) {}

    public function show(): void
    {
        if (!current_user_can('activate_plugins') || !in_array(get_current_screen()?->id, ['dashboard', 'plugins'], true)) {
            return;
        }
        $message = $this->message();
        if ($message !== '') {
            printf('<div class="notice notice-warning"><p><strong>Yoolab Newsletter Bridge:</strong> %s</p></div>', esc_html($message));
        }
    }

    /** The first thing to fix, '' when all is well. */
    private function message(): string
    {
        return match (true) {
            // Its events exist since 0.7.0; the class came with them.
            !class_exists(Events::class) => I18n::t('Install and activate Yoolab Bridged Forms 0.7.0 or newer. Until then, nobody is subscribed.'),
            !$this->provider->available() => I18n::t('Install and activate AcyMailing. Until then, nobody is subscribed.'),
            !$this->provider->canSend() => I18n::t('AcyMailing has no sender address yet, so it cannot send its confirmation email. Set the address in AcyMailing first.'),
            default => '',
        };
    }
}
