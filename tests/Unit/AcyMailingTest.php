<?php

declare(strict_types=1);

use AcyMailing\Classes\FakeAcyMailing as Acy;
use NewsletterBridge\AcyMailing;
use NewsletterBridge\Outcome;
use NewsletterBridge\Tests\Support\MemoryLock;
use NewsletterBridge\Tests\Support\MemoryThrottle;

require_once dirname(__DIR__) . '/Support/fakes.php';

beforeEach(function () {
    Acy::reset();
    $this->throttle = new MemoryThrottle();
    $this->lock = new MemoryLock();
    $this->acy = new AcyMailing(fn(): string => __FILE__, $this->throttle, $this->lock);
});

it('is unavailable once the plugin is switched off, even with its classes loaded', function () {
    expect($this->acy->available())->toBeTrue()
        ->and((new AcyMailing(fn(): string => '', $this->throttle, $this->lock))->available())->toBeFalse();
});

it('offers active lists only, not the ones AcyMailing makes for itself', function () {
    Acy::$lists[2] = (object) ['id' => '2', 'name' => 'Off', 'type' => 'standard', 'active' => '0'];
    Acy::$lists[3] = (object) ['id' => '3', 'name' => 'Follow-up', 'type' => 'followup', 'active' => '1'];

    expect($this->acy->lists())->toBe([1 => 'News']);
});

it('cannot send without a sender address', function () {
    expect($this->acy->canSend())->toBeTrue();
    Acy::$config['from_email'] = ' ';
    expect($this->acy->canSend())->toBeFalse();
    unset(Acy::$config['from_email']); // never set: AcyMailing's first-run screen was not finished
    expect($this->acy->canSend())->toBeFalse();
});

it('creates an unconfirmed subscriber with one email', function () {
    expect($this->acy->subscribe('ada@x.test', 'Ada', '1'))->toBe(Outcome::Created)
        ->and(Acy::$users['ada@x.test'])->name->toBe('Ada')->confirmed->toBe(0)->lists->toBe([1])->source->toBe('Yoolab Newsletter Bridge')
        ->and(Acy::$mails)->toBe(['ada@x.test']);
});

it('neither creates nor mails anyone for a deleted list', function () {
    expect($this->acy->subscribe('ada@x.test', 'Ada', '9'))->toBe(Outcome::ListMissing)
        ->and(Acy::$users)->toBe([])->and(Acy::$mails)->toBe([]);
});

it('does not let repeated forms flood an inbox, and keeps the first name', function () {
    $this->acy->subscribe('ada@x.test', 'Ada', '1');
    expect($this->acy->subscribe('ada@x.test', 'Mallory', '1'))->toBe(Outcome::Unchanged)
        ->and($this->acy->subscribe('ada@x.test', 'Mallory', '1'))->toBe(Outcome::Unchanged)
        ->and(Acy::$mails)->toHaveCount(1)
        ->and(Acy::$users['ada@x.test']->name)->toBe('Ada');

    $this->throttle->seen = [];
    $this->acy->subscribe('ada@x.test', 'Mallory', '1');
    expect(Acy::$mails)->toHaveCount(2)
        ->and($this->throttle->kept)->toBe(['confirmation:ada@x.test' => 900]); // one email in 15 minutes, as the README says
});

it('counts one address, however it is written', function () {
    $this->acy->subscribe('ada@x.test', 'Ada', '1');
    expect($this->throttle->allow('confirmation:ada@x.test', 1))->toBeFalse();
    Acy::$users['ADA@x.test'] = Acy::$users['ada@x.test'];
    $this->acy->subscribe('ADA@x.test', 'Ada', '1');
    expect(Acy::$mails)->toHaveCount(1);
});

it('counts one address for the resend limit, however it was typed the first time', function () {
    $this->acy->subscribe('ADA@x.test', 'Ada', '1');
    // The stored address need not be written as it was typed: AcyMailing finds it either way.
    Acy::$users['ada@x.test'] = Acy::$users['ADA@x.test'];
    Acy::$users['ada@x.test']->email = 'ada@x.test';
    $this->acy->subscribe('ada@x.test', 'Ada', '1');

    expect(Acy::$mails)->toHaveCount(1)->and($this->throttle->seen)->toBe(['confirmation:ada@x.test']);
});

it('in a later request, mails again who still waits and never left, and adds another list', function () {
    Acy::$lists[2] = (object) ['id' => '2', 'name' => 'Offers', 'type' => 'standard', 'active' => '1'];
    $this->acy->subscribe('ada@x.test', 'Ada', '1');
    Acy::$users['ada@x.test']->id = '1'; // as AcyMailing reads it from its table: text, like the status of each list
    $this->throttle->seen = [];
    $later = new AcyMailing(fn(): string => __FILE__, $this->throttle, $this->lock);

    // AcyMailing lets nobody change a subscription here (its default): only "still waiting, never left" opens the way.
    expect($later->subscribe('ada@x.test', 'Mallory', '1'))->toBe(Outcome::Unchanged)
        ->and(Acy::$mails)->toBe(['ada@x.test', 'ada@x.test'])
        ->and($later->subscribe('ada@x.test', 'Mallory', '2'))->toBe(Outcome::Subscribed)
        ->and(Acy::$users['ada@x.test']->lists)->toBe([1, 2])
        ->and(Acy::$mails)->toHaveCount(2)
        ->and(Acy::$users['ada@x.test']->name)->toBe('Ada');
});

it('leaves a confirmed subscriber alone unless AcyMailing allows changes', function () {
    Acy::$users['ada@x.test'] = (object) ['id' => 1, 'email' => 'ada@x.test', 'name' => 'Ada', 'confirmed' => '1', 'lists' => []];
    expect($this->acy->subscribe('ada@x.test', 'Mallory', '1'))->toBe(Outcome::Refused)
        ->and(Acy::$users['ada@x.test']->lists)->toBe([]);

    Acy::$config['allow_modif'] = 'data';
    expect($this->acy->subscribe('ada@x.test', 'Mallory', '1'))->toBe(Outcome::Subscribed)
        ->and($this->acy->subscribe('ada@x.test', 'Mallory', '1'))->toBe(Outcome::Unchanged)
        ->and(Acy::$users['ada@x.test']->name)->toBe('Ada')
        ->and(Acy::$mails)->toBe([]);
});

it('says when the confirmation email did not go out', function () {
    Acy::$mailWorks = false;
    expect($this->acy->subscribe('ada@x.test', 'Ada', '1'))->toBe(Outcome::ConfirmationFailed);
    $this->throttle->seen = [];
    expect($this->acy->subscribe('ada@x.test', 'Ada', '1'))->toBe(Outcome::ConfirmationFailed);
});

it('needs no email when the site asks for no confirmation', function () {
    Acy::$config['require_confirmation'] = 0;
    expect($this->acy->subscribe('ada@x.test', 'Ada', '1'))->toBe(Outcome::Created)->and(Acy::$mails)->toBe([]);
});

it('takes every list ticked in one form, also without confirmation', function () {
    Acy::$config['require_confirmation'] = 0;
    Acy::$lists[2] = (object) ['id' => '2', 'name' => 'Offers', 'type' => 'standard', 'active' => '1'];
    $this->acy->subscribe('ada@x.test', 'Ada', '1');
    expect($this->acy->subscribe('ada@x.test', 'Ada', '2'))->toBe(Outcome::Subscribed)
        ->and(Acy::$users['ada@x.test']->lists)->toBe([1, 2]);

    $later = new AcyMailing(fn(): string => __FILE__, $this->throttle, $this->lock);
    expect($later->subscribe('ada@x.test', 'Ada', '1'))->toBe(Outcome::Refused);
});

it('reports a subscriber AcyMailing did not save', function () {
    Acy::$saves = false;
    expect($this->acy->subscribe('ada@x.test', 'Ada', '1'))->toBe(Outcome::Failed);
});

it('leaves alone who left a list, or was switched off, before confirming', function (array $state) {
    $this->acy->subscribe('ada@x.test', 'Ada', '1');
    foreach ($state as $key => $value) {
        Acy::$users['ada@x.test']->{$key} = $value;
    }
    $this->throttle->seen = [];
    $lists = Acy::$users['ada@x.test']->lists;
    $this->acy = new AcyMailing(fn(): string => __FILE__, $this->throttle, $this->lock); // a later request

    expect($this->acy->subscribe('ada@x.test', 'Mallory', '1'))->toBe(Outcome::Refused)
        ->and(Acy::$users['ada@x.test']->lists)->toBe($lists)
        ->and(Acy::$mails)->toHaveCount(1);

    Acy::$config['allow_modif'] = 'data';
    expect($this->acy->subscribe('ada@x.test', 'Mallory', '1'))->not->toBe(Outcome::Refused);
})->with(['left' => [['lists' => [], 'left' => [1]]], 'left another list' => [['left' => [2]]], 'switched off' => [['active' => 0]]]);

it('handles one address at a time, however it is written', function () {
    $this->acy->subscribe('ada@x.test', 'Ada', '1');
    $this->acy->subscribe('ADA@x.test', 'Ada', '1');
    expect($this->lock->held)->toBe(['subscriber:ada@x.test', 'subscriber:ada@x.test']);
});
