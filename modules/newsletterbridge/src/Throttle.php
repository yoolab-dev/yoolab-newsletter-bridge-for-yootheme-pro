<?php

declare(strict_types=1);

namespace NewsletterBridge;

interface Throttle
{
    /** True the first time a key is seen, then false until the seconds have passed. */
    public function allow(string $key, int $seconds): bool;
}
