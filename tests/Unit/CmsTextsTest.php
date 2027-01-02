<?php

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\DI\Container;

require_once dirname(__DIR__) . '/Support/joomla.php';

/** The texts the CMSs read themselves: WordPress's .po and .mo, Joomla's .ini. */
const BUILD = __DIR__ . '/../../build';
const SLUG = 'yoolab-newsletter-bridge-for-yootheme-pro';

/** @return list<string> every __() text, and the plugin's description */
function wordPressTexts(): array
{
    $entry = (string) file_get_contents(BUILD . '/wordpress/' . SLUG . '.php');
    $source = $entry;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../modules', FilesystemIterator::SKIP_DOTS)) as $file) {
        $source .= $file->getExtension() === 'php' ? file_get_contents($file->getPathname()) : '';
    }
    preg_match_all("/\\b(?:esc_html__|esc_attr__|__|esc_html_e|esc_attr_e|_e)\\(\\s*'((?:[^'\\\\]|\\\\.)*+)',\\s*'" . SLUG . "'/", $source, $match);
    preg_match('/^ \* Description: (.+)$/m', $entry, $description);

    return array_values(array_unique([$description[1], ...array_map(stripslashes(...), $match[1])]));
}

/** @return array<string, string> a .po file with one line per text */
function poTexts(string $file): array
{
    preg_match_all('/^msgid (".*")\nmsgstr (".*")$/m', (string) file_get_contents($file), $match);
    $texts = array_combine(array_map(json_decode(...), $match[1]), array_map(json_decode(...), $match[2]));
    unset($texts['']); // the header

    return $texts;
}

/** @return array<string, string> a .mo file: a table of lengths and offsets for the English texts, one for the translations */
function moTexts(string $file): array
{
    $mo = (string) file_get_contents($file);
    $head = unpack('Vmagic/Vrevision/Vcount/Venglish/Vtexts', $mo) ?: [];
    $text = static function (int $table, int $i) use ($mo): string {
        $at = unpack('Vlength/Voffset', $mo, $table + 8 * $i) ?: ['length' => 0, 'offset' => 0];

        return substr($mo, $at['offset'], $at['length']);
    };
    $texts = [];
    for ($i = 0; $i < $head['count']; $i++) {
        $texts[$text($head['english'], $i)] = $text($head['texts'], $i);
    }
    unset($texts['']);

    return $texts;
}

/** @return array<string, string> */
function iniTexts(string $tag, string $file): array
{
    return parse_ini_file(BUILD . "/joomla/language/{$tag}/plg_system_newsletterbridge.{$file}", false, INI_SCANNER_RAW) ?: [];
}

/** @return list<string> */
function marks(string $text): array
{
    preg_match_all('/%\w+%|%s|<[^>]+>|https?:\S+/', $text, $match);
    sort($match[0]);

    return $match[0];
}

it('ships every WordPress text translated, in the file WordPress reads', function (string $locale) {
    $file = BUILD . '/wordpress/languages/' . SLUG . "-{$locale}";
    $texts = poTexts("{$file}.po");

    expect(array_keys($texts))->toEqualCanonicalizing(wordPressTexts());
    foreach ($texts as $english => $text) {
        expect(trim($text))->not->toBe('')->and(marks($text))->toBe(marks($english));
    }
    $compiled = moTexts("{$file}.mo"); // another text here: msgfmt -c -o <name>.mo <name>.po
    ksort($texts);
    ksort($compiled);
    expect($compiled)->toBe($texts);
})->with(['pt_BR', 'es_ES', 'de_DE']);

it('tells WordPress where these files are', function () {
    expect((string) file_get_contents(BUILD . '/wordpress/' . SLUG . '.php'))
        ->toContain(' * Text Domain: ' . SLUG . "\n", " * Domain Path: /languages\n");
});

it('has every Joomla text in every language', function (string $tag, string $file) {
    $texts = iniTexts($tag, $file);
    $english = iniTexts('en-GB', $file);

    expect(array_keys($texts))->toBe(array_keys($english))->not->toBe([]);
    foreach ($english as $key => $text) {
        expect(trim($texts[$key]))->not->toBe('', $key)->and(marks($texts[$key]))->toBe(marks($text), $key);
    }
})->with(['en-GB', 'pt-BR', 'es-ES', 'de-DE'])->with(['ini', 'sys.ini']);

it('has every key that the Joomla screens and the manifest ask for', function () {
    $source = file_get_contents(BUILD . '/joomla/newsletterbridge.xml') . file_get_contents(BUILD . '/joomla/src/Extension/NewsletterBridge.php');
    preg_match_all('/PLG_SYSTEM_NEWSLETTERBRIDGE_[A-Z_]+/', $source, $keys);

    expect(array_values(array_diff($keys[0], array_keys(iniTexts('en-GB', 'ini')))))->toBe([]);
    // The fallback in the code is the text of en-GB.
    expect($source)->toContain("'" . iniTexts('en-GB', 'ini')['PLG_SYSTEM_NEWSLETTERBRIDGE_NOT_STARTED'] . "'");
});

it('refuses a site in the administrator\'s language, and in the English of en-GB without a language file', function () {
    $english = iniTexts('en-GB', 'sys.ini');
    preg_match_all("/self::text\\('(\\w+)', '([^']+)'/", (string) file_get_contents(BUILD . '/joomla/script.php'), $calls);
    expect($calls[1])->toHaveCount(3);
    foreach ($calls[1] as $i => $key) {
        expect($english["PLG_SYSTEM_NEWSLETTERBRIDGE_{$key}"] ?? '')->toBe($calls[2][$i]);
    }

    $container = new Container();
    (require BUILD . '/joomla/script.php')->register($container);
    Factory::$messages = [];
    Text::$texts = iniTexts('pt-BR', 'sys.ini');
    try {
        $container->services[InstallerScriptInterface::class]->preflight('install', new InstallerAdapter());
    } finally {
        Text::$texts = [];
    }

    expect(Factory::$messages[0][0])->toBe('O Yoolab Newsletter Bridge for YOOtheme Pro requer Joomla 5.4.12 ou mais recente (este site usa ' . JVERSION . '). Nada foi instalado.');
});
