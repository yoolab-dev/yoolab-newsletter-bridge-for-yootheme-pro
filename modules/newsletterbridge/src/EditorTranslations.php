<?php

declare(strict_types=1);

namespace NewsletterBridge;

use YOOtheme\Translator;

/** Shows the settings in the admin's language: YOOtheme's editor translates by the English text. */
final class EditorTranslations
{
    public function __construct(private readonly Translator $translator) {}

    public function handle(): void
    {
        $file = I18n::file($this->translator->getLocale());
        // YOOtheme does not check what it reads: a damaged file would break its own texts too.
        if ($file !== null && I18n::read($file) !== []) {
            $this->translator->addResource($file);
        }
    }
}
