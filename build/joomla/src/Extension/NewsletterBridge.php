<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\NewsletterBridge\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use NewsletterBridge\Guard;
use NewsletterBridge\Joomla\AcyMailingComponent;
use NewsletterBridge\Requirements;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class NewsletterBridge extends CMSPlugin implements SubscriberInterface
{
    /** True once our classes can be loaded. False: the files are incomplete (an interrupted update). */
    private ?bool $ready = null;

    /** @return array<string, string|array{string, int}> */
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
        if (!class_exists(Application::class, false) || !$this->ready()) {
            return;
        }
        Guard::run('boot', static fn() => Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php'));
    }

    /** Says what is missing, on the administrator's dashboard and plugin list. YOOtheme does not start there. */
    public function onAfterDispatch(): void
    {
        $app = $this->getApplication();
        // The plugin gets an interface that knows no document; the web applications have one, set by now.
        if (!$app instanceof CMSApplication
            || !$app->isClient('administrator')
            || !in_array($app->getInput()->getCmd('option'), ['com_cpanel', 'com_plugins'], true)
            || !$app->getIdentity()?->authorise('core.manage', 'com_plugins')
            || $app->getDocument()?->getType() !== 'html') {
            return;
        }

        $problem = $this->ready()
            ? Guard::run('notices', static fn(): string => Requirements::problem(self::bridgedForms(), AcyMailingComponent::provider(), str_replace('-', '_', $app->getLanguage()?->getTag() ?? 'en-GB')), '')
            : $this->notStarted();
        if ($problem !== '') {
            $app->enqueueMessage(htmlspecialchars('Yoolab Newsletter Bridge: ' . $problem, ENT_QUOTES, 'UTF-8'), 'warning');
        }
    }

    /** From Joomla's own language files: no class of ours can be relied on here. English when they are missing too. */
    private function notStarted(): string
    {
        $key = 'PLG_SYSTEM_NEWSLETTERBRIDGE_NOT_STARTED';
        $this->loadLanguage();
        $text = Text::_($key);

        return $text === $key ? 'The plugin could not start, so nobody is subscribed. The PHP error log has the reason; installing it again usually repairs it.' : $text;
    }

    private function ready(): bool
    {
        if ($this->ready === null) {
            $this->ready = false;
            try {
                foreach (['/vendor/autoload.php', '/modules/newsletterbridge/bootstrap.php', '/modules/newsletterbridge-joomla/bootstrap.php'] as $file) {
                    // Requiring a missing file ends the request; no catch would see it.
                    is_file(dirname(__DIR__, 2) . $file) || throw new \RuntimeException('Missing file: ' . $file);
                }
                require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
                $this->ready = class_exists(Guard::class);
            } catch (\Throwable $e) {
                error_log('newsletterbridge ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
            }
        }

        return $this->ready;
    }

    /** The version of the active Bridged Forms; null when it is off or older than its events (0.7.0). */
    private static function bridgedForms(): ?string
    {
        $folder = JPATH_PLUGINS . '/system/bfforms';
        if (!PluginHelper::isEnabled('system', 'bfforms') || !is_file($folder . '/modules/bfforms/src/Events.php')) {
            return null;
        }
        $manifest = simplexml_load_file($folder . '/bfforms.xml');

        return $manifest === false ? null : (string) $manifest->version;
    }
}
