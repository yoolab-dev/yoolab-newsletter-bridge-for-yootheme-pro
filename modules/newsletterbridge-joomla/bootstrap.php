<?php

declare(strict_types=1);

namespace NewsletterBridge\Joomla;

use NewsletterBridge\Provider;
use NewsletterBridge\SettingsStore;

defined('_JEXEC') || exit();

return [
    'services' => [
        Provider::class => fn(): Provider => AcyMailingComponent::provider(),
        SettingsStore::class => fn(): SettingsStore => new TableStore(),
    ],
];
