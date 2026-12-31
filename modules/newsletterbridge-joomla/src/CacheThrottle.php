<?php

declare(strict_types=1);

namespace NewsletterBridge\Joomla;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use NewsletterBridge\Log;
use NewsletterBridge\Throttle;

/** On Joomla's cache, forced on even when the site's caching is off. Clearing the cache restarts the count. */
final class CacheThrottle implements Throttle
{
    public function allow(string $key, int $seconds): bool
    {
        // Joomla's container promises nothing about what it returns: checked here.
        $factory = Factory::getContainer()->get(CacheControllerFactoryInterface::class);
        $factory instanceof CacheControllerFactoryInterface || throw new \UnexpectedValueException('Joomla has no cache controller factory');
        $cache = $factory->createCacheController('output', [
            'defaultgroup' => 'newsletterbridge',
            'caching' => true,
            'lifetime' => (int) ceil($seconds / 60), // minutes
        ]);
        if (!$cache instanceof OutputController) {
            Log::write('warning', 'throttle_unavailable', ['cache' => get_debug_type($cache)]);

            return false; // rather one email too few than an open tap
        }
        $id = KeyedHash::of($key);
        if ($cache->get($id) !== false) {
            return false;
        }
        $cache->store('1', $id);

        return true;
    }
}
