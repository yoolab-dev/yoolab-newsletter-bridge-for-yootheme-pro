<?php

declare(strict_types=1);

namespace NewsletterBridge;

use YOOtheme\Config;

use function YOOtheme\app;

/** Translations: `languages/<locale>.json`, English text => translation, YOOtheme's own format. */
final class I18n
{
    public static function file(string $locale): ?string
    {
        $file = dirname(__DIR__) . "/languages/{$locale}.json";

        return preg_match('/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/', $locale) === 1 && is_file($file) ? $file : null;
    }

    /** @return array<string, string> */
    public static function strings(string $locale): array
    {
        $file = self::file($locale);
        $strings = $file === null ? [] : json_decode((string) file_get_contents($file), true);

        $texts = [];
        foreach (is_array($strings) ? $strings : [] as $text => $translation) {
            if (is_string($translation)) {
                $texts[(string) $text] = $translation;
            }
        }

        return $texts;
    }

    /** The text in the site's language, or in English. NOT escaped. */
    public static function t(string $text, ?string $locale = null): string
    {
        $locale ??= app(Config::class)->get('locale.code', 'en_GB');

        return self::strings(is_string($locale) ? $locale : 'en_GB')[$text] ?? $text;
    }
}
