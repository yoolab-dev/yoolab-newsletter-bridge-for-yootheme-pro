<?php

declare(strict_types=1);

namespace NewsletterBridge;

use YOOtheme\Config;

use function YOOtheme\app;

/** Translations: `languages/<locale>.json`, English text => translation, YOOtheme's own format. */
final class I18n
{
    /** Spanish of Mexico without a file of its own reads the Spanish one, not English. */
    public static function file(string $locale): ?string
    {
        // A locale names a file: nothing else than letters, digits and underscores.
        if (preg_match('/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/D', $locale) !== 1) {
            return null;
        }
        $exact = dirname(__DIR__) . "/languages/{$locale}.json";

        return is_file($exact) ? $exact : (glob(dirname(__DIR__) . '/languages/' . strtok($locale, '_') . '_*.json') ?: [null])[0];
    }

    /** @return array<string, string> */
    public static function strings(string $locale): array
    {
        $file = self::file($locale);

        return $file === null ? [] : self::read($file);
    }

    /** @return array<string, string> empty when the file is damaged: English */
    public static function read(string $file): array
    {
        $strings = json_decode((string) file_get_contents($file), true);

        $texts = [];
        foreach (is_array($strings) ? $strings : [] as $text => $translation) {
            if (is_string($translation) && $translation !== '') {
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
