<?php

declare(strict_types=1);

namespace NewsletterBridge;

interface Lock
{
    /**
     * Runs the work while no other request runs work under the same key: two clicks at once must not create
     * the subscriber twice or send two emails. Runs it anyway when a lock is not to be had.
     *
     * @template T
     * @param \Closure(): T $work
     * @return T
     */
    public function hold(string $key, \Closure $work): mixed;
}
