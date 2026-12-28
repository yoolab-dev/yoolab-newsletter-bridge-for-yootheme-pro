<?php

declare(strict_types=1);

namespace NewsletterBridge;

/** Keeps the settings on the server, per plugin form ("gf:17"). Nothing of them is in the page. */
interface SettingsStore
{
    public function get(string $form): ?FormSettings;

    /** Null forgets the form. */
    public function set(string $form, ?FormSettings $settings): void;
}
