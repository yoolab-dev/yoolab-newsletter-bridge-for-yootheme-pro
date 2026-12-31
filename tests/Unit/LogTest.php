<?php

declare(strict_types=1);

use NewsletterBridge\Log;

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'newsletterbridge');
    ini_set('error_log', $this->log);
});
afterEach(fn() => unlink($this->log));

/** @return list<string> the lines without PHP's date in front */
function nbLogged(string $file): array
{
    return array_map(fn(string $line): string => (string) preg_replace('/^\[[^\]]*\] /', '', $line), file($file, FILE_IGNORE_NEW_LINES) ?: []);
}

it('writes one JSON line per event: the plugin, the level, the event, then the rest', function () {
    Log::write('info', 'subscribe', ['form' => 'gf:17', 'list' => '3']);
    Log::write('error', 'throttle_unavailable');

    expect(nbLogged($this->log))->toBe([
        '{"plugin":"newsletterbridge","level":"info","event":"subscribe","form":"gf:17","list":"3"}',
        '{"plugin":"newsletterbridge","level":"error","event":"throttle_unavailable"}',
    ]);
});

it('says where a fault happened, file and line, and never what it said', function () {
    $fault = new RuntimeException('Duplicate entry ada@x.test');
    $line = $fault->getLine();
    Log::fault('submitted', $fault);

    expect(nbLogged($this->log))->toBe([
        '{"plugin":"newsletterbridge","level":"error","event":"failed","where":"submitted","error":"RuntimeException","at":"LogTest.php:' . $line . '"}',
    ])->and(Log::place($fault))->toBe(['error' => 'RuntimeException', 'at' => 'LogTest.php:' . $line]);
});
