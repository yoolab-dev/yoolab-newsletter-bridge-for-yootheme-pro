<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\NewsletterBridge\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use NewsletterBridge\Joomla\AcyMailingComponent;
use NewsletterBridge\Requirements;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class NewsletterBridge extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            // YOOtheme boots on this event at Priority::HIGH. The dispatcher sorts listeners by
            // priority, so this runs after it whatever the plugin order in the admin.
            'onAfterInitialise' => ['onAfterInitialise', Priority::LOW],
            'onAfterDispatch' => 'onAfterDispatch',
        ];
    }

    public function onAfterInitialise(): void
    {
        // YOOtheme Pro is not installed: stay inert.
        if (!class_exists(Application::class, false)) {
            return;
        }

        require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

        Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php');
    }

    /** Says what is missing, on the administrator's dashboard and plugin list. YOOtheme does not start there. */
    public function onAfterDispatch(): void
    {
        $app = $this->getApplication();
        if (!$app?->isClient('administrator')
            || !in_array($app->getInput()->getCmd('option'), ['com_cpanel', 'com_plugins'], true)
            || !$app->getIdentity()?->authorise('core.manage', 'com_plugins')
            || $app->getDocument()->getType() !== 'html') {
            return;
        }

        require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

        // The events came with this file, in Bridged Forms 0.7.0.
        $events = PluginHelper::isEnabled('system', 'bfforms') && is_file(JPATH_PLUGINS . '/system/bfforms/modules/bfforms/src/Events.php');
        $problem = Requirements::problem($events, AcyMailingComponent::provider(), str_replace('-', '_', $app->getLanguage()->getTag()));
        if ($problem !== '') {
            $app->enqueueMessage(htmlspecialchars('Yoolab Newsletter Bridge: ' . $problem, ENT_QUOTES, 'UTF-8'), 'warning');
        }
    }
}
