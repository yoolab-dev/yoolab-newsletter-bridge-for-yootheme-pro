<?php

declare(strict_types=1);

namespace NewsletterBridge;

/**
 * Two settings on Bridged Forms' Form field element: a Consent field picks the list it subscribes to,
 * and one Text or Name field can be the subscriber's name. The address needs no setting: it is the
 * form's first email field.
 */
final class FormFieldSettings
{
    public const ELEMENT = 'bfforms_input';

    /** Stored in layouts: never rename. */
    public const LIST = 'newsletter_list';
    public const NAME = 'newsletter_name';

    public function __construct(private readonly Provider $provider) {}

    /**
     * @param array<string, mixed> $type
     * @return array<string, mixed>
     */
    public function handle(array $type): array
    {
        $settings = $type['fields'] ?? null;
        $shown = self::shown($type);
        if (($type['name'] ?? '') !== self::ELEMENT || !is_array($settings) || $shown === null) {
            return $type;
        }

        // A fault in AcyMailing keeps the settings on screen: without them, a save would look like "no newsletter".
        [$lists, $canSend] = Guard::run('lists', fn(): array => $this->provider->available() ? [$this->provider->lists(), $this->provider->canSend()] : [[], false], [[], false]);
        $options = ['None' => ''];
        foreach ($lists as $id => $name) {
            // Names repeat, ids do not.
            $options["{$name} (#{$id})"] = "{$this->provider->id()}:{$id}";
        }

        $settings[self::LIST] = [
            'label' => 'Newsletter',
            'description' => match (true) {
                $lists === [] => 'Activate AcyMailing and create a list to subscribe the visitors who tick this box.',
                !$canSend => 'AcyMailing has no sender address yet, so it cannot send its confirmation email. Set the address in AcyMailing first.',
                default => 'Visitors who tick this box are subscribed to this AcyMailing list. Say so in the label.',
            },
            'type' => 'select',
            'options' => $options,
            'show' => "field_kind == 'consent'",
        ];
        $settings[self::NAME] = [
            'type' => 'checkbox',
            'text' => 'Use as the newsletter subscriber\'s name',
            'show' => "field_kind == 'text' || field_kind == 'name'",
        ];

        $type['fields'] = $settings;
        $type['fieldset'] = array_replace_recursive((array) $type['fieldset'], ['default' => ['fields' => [['fields' => [...$shown, self::LIST, self::NAME]]]]]);

        return $type;
    }

    /**
     * The names of the settings on the element's first tab; null when the element is not built as expected.
     *
     * @param array<string, mixed> $type
     * @return ?list<mixed>
     */
    private static function shown(array $type): ?array
    {
        $at = $type;
        foreach (['fieldset', 'default', 'fields', 0, 'fields'] as $key) {
            if (!is_array($at) || !isset($at[$key])) {
                return null;
            }
            $at = $at[$key];
        }

        return is_array($at) ? array_values($at) : null;
    }
}
