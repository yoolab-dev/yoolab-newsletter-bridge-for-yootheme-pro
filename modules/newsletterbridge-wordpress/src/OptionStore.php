<?php

declare(strict_types=1);

namespace NewsletterBridge\WordPress;

use NewsletterBridge\FormSettings;
use NewsletterBridge\SettingsStore;

final class OptionStore implements SettingsStore
{
    /** Also removed by build/wordpress/uninstall.php. */
    public const OPTION = 'newsletterbridge_forms';

    public function get(string $form): ?FormSettings
    {
        return FormSettings::fromArray(((array) get_option(self::OPTION, []))[$form] ?? null);
    }

    public function set(string $form, ?FormSettings $settings): void
    {
        $all = (array) get_option(self::OPTION, []);
        unset($all[$form]);
        if ($settings !== null) {
            $all[$form] = $settings->toArray();
        }
        update_option(self::OPTION, $all, false);
    }
}
