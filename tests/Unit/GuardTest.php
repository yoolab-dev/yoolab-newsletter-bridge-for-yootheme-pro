<?php

declare(strict_types=1);

use NewsletterBridge\Guard;

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'newsletterbridge');
    ini_set('error_log', $this->log);
});
afterEach(fn() => unlink($this->log));

it('returns the result and logs nothing', function () {
    expect(Guard::run('page', fn(): string => 'new', 'old'))->toBe('new');
    expect(file_get_contents($this->log))->toBe('');
});

it('returns the fallback and logs one line', function (Closure $fault, string $class) {
    expect(Guard::run('page', $fault, 'old'))->toBe('old');
    $line = (string) file_get_contents($this->log);
    expect(substr_count($line, "\n"))->toBe(1);
    $fields = json_decode(substr($line, (int) strpos($line, '{')), true);
    expect($fields)->toMatchArray(['event' => 'failed', 'level' => 'error', 'where' => 'page', 'error' => $class]);
    expect($fields['at'])->toStartWith('GuardTest.php:');
})->with([
    'an exception' => [fn() => throw new RuntimeException('database is gone'), RuntimeException::class],
    'a type error' => [fn() => (fn(int $n): int => $n)('x'), TypeError::class],
    'a message that is not UTF-8, longer than the limit' => [fn() => throw new LogicException(str_repeat("\xff\n", 400)), LogicException::class],
]);

it('writes the plugin\'s name, then JSON: the place, and the first 300 bytes of the message, kept readable', function () {
    $fault = new RuntimeException(str_repeat('a', 296) . "/\xffbcd"); // 301 bytes, one of them not UTF-8
    expect(Guard::run('page', fn() => throw $fault, 'old'))->toBe('old');

    $line = (string) preg_replace('/^\[[^\]]*\] /', '', (string) file_get_contents($this->log)); // without PHP's date
    expect($line)->toBe('newsletterbridge {"event":"failed","level":"error","where":"page","error":"RuntimeException","message":"'
        . str_repeat('a', 296) . '/\ufffdbc","at":"GuardTest.php:' . $fault->getLine() . "\"}\n");
});
