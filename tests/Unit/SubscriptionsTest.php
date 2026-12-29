<?php

declare(strict_types=1);

use NewsletterBridge\Subscriptions;
use NewsletterBridge\Tests\Support\FakeProvider;
use NewsletterBridge\Tests\Support\FakeSubmission;
use NewsletterBridge\Tests\Support\MemoryStore;

require_once dirname(__DIR__) . '/Support/fakes.php';

function nbForm(array ...$fields): object
{
    return (object) ['provider' => 'gf', 'formId' => '17', 'fields' => array_map(fn(array $f): array => ['kind' => $f[0], 'ids' => (array) $f[1], 'props' => $f[2] ?? []], $fields)];
}

function nbFields(array $types): array
{
    return array_map(fn(string $id, string $type): object => (object) ['id' => $id, 'type' => $type], array_map(strval(...), array_keys($types)), $types);
}

beforeEach(function () {
    $this->provider = new FakeProvider();
    $this->store = new MemoryStore();
    $this->log = [];
    $this->subscriptions = new Subscriptions($this->provider, $this->store, function (string $level, string $event, array $context): void {
        $this->log[] = [$level, $event, $context];
    });
    $this->form = nbForm(['name', ['1.3', '1.6'], ['newsletter_name' => true]], ['email', '2'], ['consent', '3'], ['consent', '4', ['newsletter_list' => 'acymailing:3']]);
    $this->submit = fn(array $consents, array $values = []): FakeSubmission => new FakeSubmission(
        nbFields(['1.3' => 'text', '1.6' => 'text', '2' => 'email', '3' => 'consent', '4' => 'consent']),
        $values + ['1.3' => 'Ada', '1.6' => 'Lovelace', '2' => ' ada@x.test '],
        $consents,
    );
});

it('subscribes who ticked the newsletter box', function () {
    $this->subscriptions->synced($this->form);
    $this->subscriptions->submitted(($this->submit)(['3', '4']));

    expect($this->provider->calls)->toBe([['ada@x.test', 'Ada Lovelace', '3']])
        ->and($this->log)->toBe([['info', 'subscribe', ['submission' => 'abc', 'form' => 'gf:17', 'list' => '3', 'provider' => 'acymailing', 'outcome' => 'created']]]);
});

it('subscribes nobody without that tick, another consent included', function () {
    $this->subscriptions->synced($this->form);
    $this->subscriptions->submitted(($this->submit)(['3']));
    $this->subscriptions->submitted(($this->submit)([]));

    expect($this->provider->calls)->toBe([])->and($this->log)->toBe([]);
});

it('ignores forms it was not told about, and a form without an address', function () {
    $this->subscriptions->submitted(($this->submit)(['4']));
    $this->subscriptions->synced($this->form);
    $this->subscriptions->submitted(($this->submit)(['4'], ['2' => '']));

    expect($this->provider->calls)->toBe([]);
});

it('forgets a form whose option was removed', function () {
    $this->subscriptions->synced($this->form);
    expect($this->store->data)->toHaveKey('gf:17');
    $this->subscriptions->synced(nbForm(['email', '2'], ['consent', '4', ['newsletter_list' => '']]));
    expect($this->store->data)->toBe([]);
});

it('ignores settings left on a field that changed type, and other lists', function () {
    $this->subscriptions->synced(nbForm(
        ['text', '1', ['newsletter_list' => 'acymailing:3']],
        ['consent', '2', ['newsletter_list' => 'other:3']],
        ['consent', '3', ['newsletter_list' => 'acymailing:']],
        ['consent', '4', ['newsletter_list' => ['x']]],
    ));
    expect($this->store->data)->toBe([]);
});

it('asks once per list, for every list that was ticked', function () {
    $list = fn(string $id, string $ref): array => ['consent', $id, ['newsletter_list' => $ref]];
    $this->subscriptions->synced(nbForm(['email', '2'], $list('3', 'acymailing:3'), $list('4', 'acymailing:3'), $list('5', 'acymailing:4')));
    $this->subscriptions->submitted(($this->submit)(['3', '4', '5']));

    expect(array_column($this->provider->calls, 2))->toBe(['3', '4']);
});

it('takes the first email field only: the next one may be somebody else\'s', function () {
    $this->subscriptions->synced(nbForm(['email', '1'], ['email', '2'], ['consent', '4', ['newsletter_list' => 'acymailing:3']]));
    $fields = nbFields(['1' => 'email', '2' => 'email', '4' => 'consent']);
    $this->subscriptions->submitted(new FakeSubmission($fields, ['1' => ' ', '2' => 'friend@x.test'], ['4']));
    expect($this->provider->calls)->toBe([]);
    $this->subscriptions->submitted(new FakeSubmission($fields, ['1' => 'ada@x.test', '2' => 'friend@x.test'], ['4']));
    expect($this->provider->calls)->toBe([['ada@x.test', '', '3']]);
});

it('leaves out a name that could carry a message', function (string $name) {
    $this->subscriptions->synced($this->form);
    $this->subscriptions->submitted(($this->submit)(['4'], ['1.3' => $name, '1.6' => '']));
    expect($this->provider->calls)->toBe([['ada@x.test', '', '3']]);
})->with([
    'https://evil.example/x', 'Look evil.example', 'evil。example now', 'mail me: x', 'x@evil', 'Hi {subscriber:email}', '<b>Ada</b>', '[url]',
    "Ada\r\nBcc", "Ada\u{2028}Bcc", 'Call 555 0199', 'Win 1000 EUR', "Ada\xff",
]);

it('keeps real names', function (string $name) {
    $this->subscriptions->synced($this->form);
    $this->subscriptions->submitted(($this->submit)(['4'], ['1.3' => $name, '1.6' => '']));
    expect($this->provider->calls)->toBe([['ada@x.test', $name, '3']]);
})->with(['Ada Lovelace', 'Dr. Martin Luther King, Jr.', "Siobhán O'Connor-Smith", 'J.R.R. Tolkien', 'J.Smith', 'Louis XIV', 'John Smith 3rd', '李小龙', 'محمد علي', 'Anna (Büro)']);

it('cuts a name that is too long', function () {
    $this->subscriptions->synced($this->form);
    $this->subscriptions->submitted(($this->submit)(['4'], ['1.3' => str_repeat('é', 300), '1.6' => '']));
    expect($this->provider->calls[0][1])->toBe(str_repeat('é', 80));
});

it('works without a name', function () {
    $this->subscriptions->synced(nbForm(['email', '2'], ['consent', '4', ['newsletter_list' => 'acymailing:3']]));
    $this->subscriptions->submitted(($this->submit)(['4']));
    expect($this->provider->calls)->toBe([['ada@x.test', '', '3']]);
});

it('logs a provider that is off or fails, and never what it said', function () {
    $this->subscriptions->synced($this->form);
    $this->provider->available = false;
    $this->subscriptions->submitted(($this->submit)(['4']));
    $this->provider->available = true;
    $this->provider->throws = new RuntimeException('Duplicate entry ada@x.test');
    $this->subscriptions->submitted(($this->submit)(['4']));

    expect($this->log[0][0])->toBe('error')->and($this->log[0][2]['outcome'])->toBe('unavailable')
        ->and($this->log[1][2])->toMatchArray(['outcome' => 'failed', 'error' => 'RuntimeException'])
        ->and(json_encode($this->log))->not->toContain('ada@x.test', 'Lovelace');
});

it('keeps what a newsletter tool prints out of the form\'s answer', function (?Throwable $fault) {
    $this->subscriptions->synced($this->form);
    $this->provider->prints = '<br><b>Warning</b> ada@x.test';
    $this->provider->throws = $fault;
    ob_start();
    $this->subscriptions->submitted(($this->submit)(['4']));
    expect(ob_get_clean())->toBe('')->and($this->provider->calls)->toHaveCount(1);
})->with(['works' => [null], 'fails' => [new Error('x')]]);

it('survives a stored value it did not write', function (mixed $stored) {
    $this->store->data['gf:17'] = $stored;
    $this->subscriptions->submitted(($this->submit)(['4']));
    expect($this->provider->calls)->toBe([]);
})->with([[null], ['x'], [['lists' => 'x']], [['lists' => ['4' => 3]]], [['lists' => ['4' => 'junk']]]]);
