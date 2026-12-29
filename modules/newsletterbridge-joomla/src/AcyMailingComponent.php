<?php

declare(strict_types=1);

namespace NewsletterBridge\Joomla;

use Joomla\CMS\Component\ComponentHelper;
use NewsletterBridge\AcyMailing;

final class AcyMailingComponent
{
    public static function provider(): AcyMailing
    {
        return new AcyMailing(self::init(...), new CacheThrottle(), new DatabaseLock());
    }

    /** AcyMailing's init.php when the component is installed and enabled, else ''. */
    public static function init(): string
    {
        return ComponentHelper::isEnabled('com_acym') ? JPATH_ADMINISTRATOR . '/components/com_acym/Core/init.php' : '';
    }
}
