<?php

declare(strict_types=1);

/**
 * The minimums a release declares, each in every place that names it. WordPress: the latest stable version on the day
 * of the release (https://api.wordpress.org/core/version-check/1.7/); change it here first, the test then names the
 * places that still say the old one. PHP: a decision of its own. Joomla: JoomlaMinimumTest.
 */
const NB_WORDPRESS = '7.2';
const NB_PHP = '8.4';

function nbFile(string $path): string
{
    return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
}

/** A header of the WordPress entry file, as bin/build.sh reads it for the update file. */
function nbHeader(string $name): string
{
    preg_match('/^ \* ' . preg_quote($name, '/') . ': *(.+)$/m', nbFile('build/wordpress/yoolab-newsletter-bridge-for-yootheme-pro.php'), $found);

    return $found[1] ?? '';
}

it('asks for the same WordPress in the plugin header, the README and the update file', function () {
    expect(nbHeader('Requires at least'))->toBe(NB_WORDPRESS);
    expect(nbFile('README.md'))->toContain('WordPress ' . NB_WORDPRESS . ' or newer');
    // The update file takes "requires" from the header and "tested" from this line: never below the minimum.
    expect(nbFile('bin/build.sh'))->toContain('--arg requires "$(header \'Requires at least\')"');
    preg_match('/^wp_tested="([0-9.]+)"/m', nbFile('bin/build.sh'), $tested);
    expect(version_compare($tested[1], NB_WORDPRESS, '>='))->toBeTrue();
});

it('names no older WordPress as supported anywhere a site owner reads', function (string $file) {
    preg_match_all('/WordPress (\d+\.\d+)(?:\.\d+)? or newer/', nbFile($file), $found);
    expect(array_unique($found[1]))->toBe($file === 'README.md' ? [NB_WORDPRESS] : []);
})->with(['README.md', 'tests/e2e/README.md']);

it('asks for the same PHP in the four places that hold it', function () {
    expect(nbHeader('Requires PHP'))->toBe(NB_PHP);
    expect(json_decode(nbFile('composer.json'), true)['require']['php'])->toBe('>=' . NB_PHP);
    expect(nbFile('phpstan.neon'))->toContain('phpVersion: ' . str_replace('.', '0', NB_PHP) . '00');
    expect(nbFile('build/joomla/script.php'))->toContain('PHP_VERSION_ID < ' . str_replace('.', '0', NB_PHP) . '00')
        ->toContain("self::requirement('PHP', '" . NB_PHP . "', PHP_VERSION)");
    expect(nbFile('README.md'))->toContain('PHP ' . NB_PHP . ' or newer');
});
