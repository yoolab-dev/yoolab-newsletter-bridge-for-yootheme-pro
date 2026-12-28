<?php

declare(strict_types=1);

namespace NewsletterBridge;

use YOOtheme\Translator;

defined('ABSPATH') || defined('_JEXEC') || exit();

// The CMS module provides Provider and SettingsStore.
return [
    'events' => [
        // Before YOOtheme sends its locales to the editor (priority -20).
        'customizer.init' => [EditorTranslations::class => '@handle'],
        // Only when the element types are sent to the editor, never on a page view.
        'builder.type' => [FormFieldSettings::class => '@handle'],
        // Yoolab Bridged Forms 0.7.0 or newer; without it these never fire.
        'bfforms.synced' => [Subscriptions::class => '@synced'],
        'bfforms.submitted' => [Subscriptions::class => '@submitted'],
    ],

    'services' => [
        EditorTranslations::class => fn(Translator $translator): EditorTranslations => new EditorTranslations($translator),
        FormFieldSettings::class => fn(Provider $provider): FormFieldSettings => new FormFieldSettings($provider),
        Subscriptions::class => fn(Provider $provider, SettingsStore $store): Subscriptions => new Subscriptions($provider, $store, Log::write(...)),
    ],
];
