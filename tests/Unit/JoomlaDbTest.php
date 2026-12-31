<?php

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use Joomla\DI\Container;
use NewsletterBridge\Joomla\Db;

require_once dirname(__DIR__) . '/Support/joomla.php';

/** Joomla's database as the plugin reads it: the same calls on both maintained lines, and no guess when Joomla answers oddly. */
function nbJoomlaDriver(array|string|null $quoted = null): DatabaseDriver
{
    return new class ($quoted) extends DatabaseDriver {
        /** @var list<string> */
        public array $asked = [];

        public function __construct(private readonly array|string|null $quoted) {}

        public function createQuery(): QueryInterface
        {
            $this->asked[] = 'createQuery';

            return new class implements QueryInterface {};
        }

        public function getQuery(bool $new = false): QueryInterface
        {
            $this->asked[] = 'getQuery';

            return new class implements QueryInterface {};
        }

        public function quoteName(mixed $name, mixed $as = null): array|string
        {
            return $this->quoted ?? '`' . $name . '`';
        }
    };
}

beforeEach(function () {
    Factory::$container = new Container();
});

it('hands out the database Joomla registered', function () {
    $db = nbJoomlaDriver();
    Factory::getContainer()->set(DatabaseInterface::class, $db);

    expect(Db::get())->toBe($db);
});

it('stops, instead of going on with something else, when Joomla has no database', function (mixed $registered) {
    Factory::getContainer()->set(DatabaseInterface::class, $registered);

    expect(fn() => Db::get())->toThrow(UnexpectedValueException::class, 'Joomla has no database');
})->with([null, 'a string', new stdClass()]);

it('asks a driver for a new query the way Joomla 6 and 7 keep: createQuery()', function () {
    $db = nbJoomlaDriver();

    expect(Db::query($db))->toBeInstanceOf(QueryInterface::class)
        ->and($db->asked)->toBe(['createQuery']);
});

it('falls back to getQuery(true) for a database that is no driver (Joomla 5.4 declares no more)', function () {
    $db = new class implements DatabaseInterface {
        /** @var list<bool> */
        public array $asked = [];

        public function getQuery(bool $new = false): QueryInterface
        {
            $this->asked[] = $new;

            return new class implements QueryInterface {};
        }

        public function quoteName(mixed $name, mixed $as = null): array|string
        {
            return (string) $name;
        }
    };

    expect(Db::query($db))->toBeInstanceOf(QueryInterface::class)
        ->and($db->asked)->toBe([true]);
});

it('quotes one name into one string', function () {
    expect(Db::name(nbJoomlaDriver(), '#__newsletterbridge_forms'))->toBe('`#__newsletterbridge_forms`');
});

it('stops when quoteName() answers with a list: a query is never built from it', function () {
    expect(fn() => Db::name(nbJoomlaDriver(['`a`', '`b`']), 'a'))
        ->toThrow(UnexpectedValueException::class, 'quoteName() gave no string for a');
});
