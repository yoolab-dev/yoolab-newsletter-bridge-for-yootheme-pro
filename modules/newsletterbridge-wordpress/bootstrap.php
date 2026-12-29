<?php

declare(strict_types=1);

namespace NewsletterBridge\WordPress;

use NewsletterBridge\AcyMailing;
use NewsletterBridge\Provider;
use NewsletterBridge\SettingsStore;

defined('ABSPATH') || exit();

return [
    'actions' => [
        'admin_notices' => [Notices::class => '@show'],
    ],

    'services' => [
        Provider::class => fn(): Provider => new AcyMailing(AcyMailingPlugin::init(...), new TransientThrottle(), new DatabaseLock()),
        SettingsStore::class => fn(): SettingsStore => new OptionStore(),
        Notices::class => fn(Provider $provider): Notices => new Notices($provider),
    ],
];
