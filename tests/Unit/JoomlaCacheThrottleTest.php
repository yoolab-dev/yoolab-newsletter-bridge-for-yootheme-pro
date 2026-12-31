<?php

declare(strict_types=1);

use Joomla\CMS\Cache\CacheController;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use Joomla\DI\Container;
use NewsletterBridge\Joomla\CacheThrottle;

require_once dirname(__DIR__) . '/Support/joomla.php';

/** The resend limit on Joomla's cache: what Joomla is asked for, what is kept, and no guess when Joomla answers oddly. */
function nbCacheFactory(CacheController $cache): CacheControllerFactoryInterface
{
    return new class ($cache) implements CacheControllerFactoryInterface {
        /** @var list<array{string, array<string, mixed>}> */
        public array $asked = [];

        public function __construct(private readonly CacheController $cache) {}

        public function createCacheController(string $type = 'output', array $options = []): CacheController
        {
            $this->asked[] = [$type, $options];

            return $this->cache;
        }
    };
}

beforeEach(function () {
    Factory::$container = new Container();
    Factory::$secret = 'the-site-secret';
    $this->log = (string) tempnam(sys_get_temp_dir(), 'newsletterbridge');
    ini_set('error_log', $this->log);
});
afterEach(fn() => unlink($this->log));

it('lets a key through once, and keeps a keyed hash of it, never the address', function () {
    $cache = new OutputController();
    $factory = nbCacheFactory($cache);
    Factory::getContainer()->set(CacheControllerFactoryInterface::class, $factory);
    $throttle = new CacheThrottle();

    expect($throttle->allow('confirmation:ada@x.test', 900))->toBeTrue()
        ->and($throttle->allow('confirmation:ada@x.test', 900))->toBeFalse()
        ->and($throttle->allow('confirmation:bob@x.test', 900))->toBeTrue();
    expect($cache->stored)->toBe([
        hash_hmac('sha256', 'confirmation:ada@x.test', 'the-site-secret') => '1',
        hash_hmac('sha256', 'confirmation:bob@x.test', 'the-site-secret') => '1',
    ]);
    // Its own group, forced on even when the site's caching is off, for the minutes the seconds need.
    expect($factory->asked[0])->toBe(['output', ['defaultgroup' => 'newsletterbridge', 'caching' => true, 'lifetime' => 15]]);
    expect(file_get_contents($this->log))->toBe('');
});

it('rounds the time up to whole minutes', function (int $seconds, int $minutes) {
    $factory = nbCacheFactory(new OutputController());
    Factory::getContainer()->set(CacheControllerFactoryInterface::class, $factory);
    (new CacheThrottle())->allow('k', $seconds);

    expect($factory->asked[0][1]['lifetime'])->toBe($minutes);
})->with([[60, 1], [61, 2], [900, 15], [1, 1]]);

it('lets nothing through, and says so, when Joomla hands out another kind of cache', function () {
    Factory::getContainer()->set(CacheControllerFactoryInterface::class, nbCacheFactory(new CacheController()));

    expect((new CacheThrottle())->allow('confirmation:ada@x.test', 900))->toBeFalse();
    expect(file_get_contents($this->log))->toContain('"event":"throttle_unavailable"', '"cache":"Joomla\\\\CMS\\\\Cache\\\\CacheController"')
        ->not->toContain('ada@x.test');
});

it('stops, instead of going on with something else, when Joomla has no cache factory', function (mixed $registered) {
    Factory::getContainer()->set(CacheControllerFactoryInterface::class, $registered);

    expect(fn() => (new CacheThrottle())->allow('confirmation:ada@x.test', 900))
        ->toThrow(UnexpectedValueException::class, 'Joomla has no cache controller factory');
})->with([null, 'a string', new stdClass()]);
