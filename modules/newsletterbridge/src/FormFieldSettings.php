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
        if (($type['name'] ?? '') !== self::ELEMENT || !isset($type['fieldset']['default']['fields'][0]['fields'])) {
            return $type;
        }

        $lists = $this->provider->available() ? $this->provider->lists() : [];
        $options = ['None' => ''];
        foreach ($lists as $id => $name) {
            // Names repeat, ids do not.
            $options["{$name} (#{$id})"] = "{$this->provider->id()}:{$id}";
        }

        $type['fields'][self::LIST] = [
            'label' => 'Newsletter',
            'description' => match (true) {
                $lists === [] => 'Activate AcyMailing and create a list to subscribe the visitors who tick this box.',
                !$this->provider->canSend() => 'AcyMailing has no sender address yet, so it cannot send its confirmation email. Set the address in AcyMailing first.',
                default => 'Visitors who tick this box are subscribed to this AcyMailing list. Say so in the label.',
            },
            'type' => 'select',
            'options' => $options,
            'show' => "field_kind == 'consent'",
        ];
        $type['fields'][self::NAME] = [
            'type' => 'checkbox',
            'text' => 'Use as the newsletter subscriber\'s name',
            'show' => "field_kind == 'text' || field_kind == 'name'",
        ];
        array_push($type['fieldset']['default']['fields'][0]['fields'], self::LIST, self::NAME);

        return $type;
    }
}
