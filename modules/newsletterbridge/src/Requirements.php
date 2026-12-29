<?php

declare(strict_types=1);

namespace NewsletterBridge;

/** What an administrator has to fix before anyone can be subscribed. */
final class Requirements
{
    /** 0.7.0 brought the events; 0.7.1 stopped passing on addresses Gravity Forms had not checked. */
    public const BRIDGED_FORMS = '0.7.1';

    /**
     * The first thing to fix, in the language of `$locale` (the site's when null); '' when all is well. NOT escaped.
     *
     * @param ?string $forms Version of the active Yoolab Bridged Forms; null without it, or without its events.
     */
    public static function problem(?string $forms, Provider $provider, ?string $locale = null): string
    {
        return match (true) {
            $forms === null => I18n::t('Install and activate Yoolab Bridged Forms 0.7.1 or newer. Until then, nobody is subscribed.', $locale),
            version_compare($forms, self::BRIDGED_FORMS, '<') => I18n::t('Update Yoolab Bridged Forms to 0.7.1 or newer. The version on this site can pass on addresses that the form plugin did not check.', $locale),
            default => Guard::run('requirements', static fn(): string => self::provider($provider, $locale), I18n::t('AcyMailing does not answer as expected, so visitors may not be subscribed. The PHP error log has the reason.', $locale)),
        };
    }

    private static function provider(Provider $provider, ?string $locale): string
    {
        return match (true) {
            !$provider->available() => I18n::t('Install and activate AcyMailing. Until then, nobody is subscribed.', $locale),
            !$provider->canSend() => I18n::t('AcyMailing has no sender address yet, so it cannot send its confirmation email. Set the address in AcyMailing first.', $locale),
            default => '',
        };
    }
}
