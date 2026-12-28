<?php

declare(strict_types=1);

namespace NewsletterBridge;

/** What an administrator has to fix before anyone can be subscribed. */
final class Requirements
{
    /**
     * The first thing to fix, in the language of `$locale` (the site's when null); '' when all is well. NOT escaped.
     *
     * @param bool $events Yoolab Bridged Forms is active and has its events (0.7.0 or newer).
     */
    public static function problem(bool $events, Provider $provider, ?string $locale = null): string
    {
        return match (true) {
            !$events => I18n::t('Install and activate Yoolab Bridged Forms 0.7.0 or newer. Until then, nobody is subscribed.', $locale),
            !$provider->available() => I18n::t('Install and activate AcyMailing. Until then, nobody is subscribed.', $locale),
            !$provider->canSend() => I18n::t('AcyMailing has no sender address yet, so it cannot send its confirmation email. Set the address in AcyMailing first.', $locale),
            default => '',
        };
    }
}
