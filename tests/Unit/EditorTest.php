<?php

declare(strict_types=1);

use NewsletterBridge\EditorTranslations;
use NewsletterBridge\FormFieldSettings;
use NewsletterBridge\I18n;
use NewsletterBridge\Requirements;
use NewsletterBridge\Tests\Support\FakeProvider;

require_once dirname(__DIR__) . '/Support/fakes.php';

const NB_TEXT = 'Install and activate AcyMailing. Until then, nobody is subscribed.';

function nbType(FakeProvider $provider, string $name = 'bfforms_input'): array
{
    return (new FormFieldSettings($provider))->handle(['name' => $name, 'fields' => [], 'fieldset' => ['default' => ['fields' => [['title' => 'Content', 'fields' => ['label']]]]]]);
}

it('adds the two settings to the Form field element only', function () {
    $type = nbType(new FakeProvider());
    expect($type['fieldset']['default']['fields'][0]['fields'])->toBe(['label', 'newsletter_list', 'newsletter_name'])
        ->and($type['fields'])->toBe([
            'newsletter_list' => [
                'label' => 'Newsletter',
                'description' => 'Visitors who tick this box are subscribed to this AcyMailing list. Say so in the label.',
                'type' => 'select',
                'options' => ['None' => '', 'News (#3)' => 'acymailing:3', 'News (#4)' => 'acymailing:4'],
                'show' => "field_kind == 'consent'", // the only kind of field whose list is kept when the form is saved
            ],
            'newsletter_name' => ['type' => 'checkbox', 'text' => 'Use as the newsletter subscriber\'s name', 'show' => "field_kind == 'text' || field_kind == 'name'"],
        ])
        ->and(nbType(new FakeProvider(), 'headline')['fields'])->toBe([]);
});

it('leaves an element it does not recognise untouched', function () {
    $type = ['name' => 'bfforms_input', 'fields' => []];
    expect((new FormFieldSettings(new FakeProvider()))->handle($type))->toBe($type);
});

it('says what to do first', function (bool $available, bool $canSend, string $text) {
    $provider = new FakeProvider();
    [$provider->available, $provider->canSend] = [$available, $canSend];
    expect(nbType($provider)['fields']['newsletter_list']['description'])->toContain($text);
})->with([[false, false, 'Activate AcyMailing'], [true, false, 'no sender address'], [true, true, 'Say so in the label']]);

/** Every text the plugin shows, read from the source, without "Newsletter": YOOtheme translates that one itself. @return list<string> */
function nbTexts(): array
{
    $modules = dirname(__DIR__, 2) . '/modules';
    $code = file_get_contents("{$modules}/newsletterbridge/src/FormFieldSettings.php") . file_get_contents("{$modules}/newsletterbridge/src/Requirements.php");
    $literals = array_filter(token_get_all($code), fn(mixed $t): bool => is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING);
    $texts = array_map(fn(array $t): string => stripslashes(substr($t[1], 1, -1)), $literals);

    // A sentence; not markup.
    return array_values(array_unique(array_filter($texts, fn(string $s): bool => preg_match('/^[A-Z][^<]* /', $s) === 1)));
}

it('translates every text it shows, and nothing else', function (string $locale) {
    $texts = nbTexts();
    $keys = array_keys(I18n::strings($locale));
    sort($texts);
    sort($keys);
    expect($texts)->toHaveCount(8)->and($keys)->toBe($texts);
})->with(['pt_BR', 'de_DE', 'es_ES', 'fr_FR']);

it('names the first thing to fix', function (?string $forms, bool $available, bool $canSend, string $text) {
    $provider = new FakeProvider();
    [$provider->available, $provider->canSend] = [$available, $canSend];
    expect(Requirements::problem($forms, $provider, 'pt_BR'))->toContain($text);
})->with([[null, false, false, 'Instale e ative o Yoolab Bridged Forms 0.7.1'], ['0.7.0', true, true, 'Atualize o Yoolab Bridged Forms'], ['0.7.1', false, false, 'ative o AcyMailing'], ['0.10.0', true, false, 'remetente']]);

it('has nothing to say when all is set', function () {
    expect(Requirements::problem('0.7.1', new FakeProvider(), 'pt_BR'))->toBe('');
});

it('keeps the settings in the editor when AcyMailing breaks, and tells the administrator', function () {
    ini_set('error_log', '/dev/null');
    $provider = new FakeProvider();
    $provider->broken = new Error('Table is gone');
    expect(nbType($provider)['fields'])->toHaveKeys(['newsletter_list', 'newsletter_name'])
        ->and(Requirements::problem('0.7.1', $provider, 'pt_BR'))->toContain('não responde como esperado');
});

it('hands the editor the texts of the admin\'s language, when it has them', function (string $locale, bool $has) {
    $translator = new YOOtheme\Translator();
    $translator->locale = $locale;
    (new EditorTranslations($translator))->handle();

    expect($translator->resources)->toBe($has ? [dirname(__DIR__, 2) . "/modules/newsletterbridge/languages/{$locale}.json"] : []);
})->with([['pt_BR', true], ['de_DE', true], ['en_GB', false], ['../languages/pt_BR', false]]);

it('gives a region without a file the language it has', function (string $locale, string $file) {
    $translator = new YOOtheme\Translator();
    $translator->locale = $locale;
    (new EditorTranslations($translator))->handle();

    expect(array_map(basename(...), $translator->resources))->toBe([$file])
        ->and(I18n::t(NB_TEXT, $locale))->toBe(I18n::t(NB_TEXT, basename($file, '.json')))->not->toBe(NB_TEXT);
})->with([['pt_PT', 'pt_BR.json'], ['es_MX', 'es_ES.json'], ['de_AT', 'de_DE.json'], ['de_DE_formal', 'de_DE.json'], ['fr_CA', 'fr_FR.json']]);

it('leaves a damaged file out of the editor and reads English', function (string $content) {
    $file = dirname(__DIR__, 2) . '/modules/newsletterbridge/languages/zz_ZZ.json';
    file_put_contents($file, $content);
    try {
        $translator = new YOOtheme\Translator();
        $translator->locale = 'zz_ZZ';
        (new EditorTranslations($translator))->handle();

        expect($translator->resources)->toBe([])->and(I18n::t(NB_TEXT, 'zz_ZZ'))->toBe(NB_TEXT);
    } finally {
        unlink($file);
    }
})->with(['cut off' => ['{"' . NB_TEXT . '": "I'], 'a text' => ['"x"'], 'empty' => [''], 'an empty translation' => ['{"' . NB_TEXT . '": ""}']]);

it('takes no hostile locale', function (string $locale) {
    expect(I18n::file($locale))->toBeNull()->and(I18n::t(NB_TEXT, $locale))->toBe(NB_TEXT);
})->with(['*', '', "pt_BR\n", '../../x', 'es_*', 'ja']);

it('falls back to English, and takes plain locale codes only', function () {
    expect(I18n::t(NB_TEXT, 'xx_XX'))->toBe(NB_TEXT)
        ->and(I18n::file('../languages/pt_BR'))->toBeNull();
});
