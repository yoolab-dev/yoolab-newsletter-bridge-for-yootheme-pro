<?php

declare(strict_types=1);

namespace NewsletterBridge\Joomla;

use Joomla\CMS\Factory;

/** Stands for an address where the address itself must not appear: cache keys, lock names. */
final class KeyedHash
{
    public static function of(string $key): string
    {
        $secret = Factory::getApplication()->get('secret');

        return hash_hmac('sha256', $key, is_string($secret) ? $secret : '');
    }
}
