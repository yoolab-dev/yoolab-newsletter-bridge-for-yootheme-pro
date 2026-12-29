<?php

declare(strict_types=1);

namespace NewsletterBridge;

use YOOtheme\Translator;

defined('ABSPATH') || defined('_JEXEC') || exit();

// The CMS module provides Provider and SettingsStore.
return [
    'events' => [
        // Before YOOtheme sends its locales to the editor (priority -20).
        'customizer.init' => [Listeners::class => 'editor'],
        // Only when the element types are sent to the editor, never on a page view.
        'builder.type' => [Listeners::class => 'fieldType'],
        // Yoolab Bridged Forms 0.7.1 or newer; without it these never fire.
        'bfforms.synced' => [Listeners::class => 'synced'],
        'bfforms.submitted' => [Listeners::class => 'submitted'],
    ],

    'services' => [
        EditorTranslations::class => fn(Translator $translator): EditorTranslations => new EditorTranslations($translator),
        FormFieldSettings::class => fn(Provider $provider): FormFieldSettings => new FormFieldSettings($provider),
        Subscriptions::class => fn(Provider $provider, SettingsStore $store): Subscriptions => new Subscriptions($provider, $store, Log::write(...)),
    ],
];
