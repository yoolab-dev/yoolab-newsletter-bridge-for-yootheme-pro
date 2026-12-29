<?php

declare(strict_types=1);

use NewsletterBridge\Listeners;

require_once dirname(__DIR__) . '/Support/fakes.php';

// Nothing in the container: every service fails to build, with an address in the message.
beforeEach(function () {
    unset($GLOBALS['nb_services']);
    $this->log = (string) tempnam(sys_get_temp_dir(), 'newsletterbridge');
    ini_set('error_log', $this->log);
});
afterEach(fn() => unlink($this->log));

it('gives the editor its element back unchanged', function () {
    $type = ['name' => 'bfforms_input', 'fields' => ['label' => []]];
    expect(Listeners::fieldType($type))->toBe($type)
        ->and(file_get_contents($this->log))->toContain('"where":"editor"');
});

it('lets the save and the other listeners go on', function () {
    Listeners::synced((object) []);
    Listeners::editor();
    expect(file_get_contents($this->log))->toContain('"where":"settings"', '"where":"translations"');
});

it('lets the form go on, and logs the place without the message', function () {
    Listeners::submitted((object) []);
    expect(file_get_contents($this->log))->toContain('"event":"failed"', '"where":"submitted"', 'fakes.php:')->not->toContain('ada@x.test', 'not found');
});
