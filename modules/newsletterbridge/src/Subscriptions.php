<?php

declare(strict_types=1);

namespace NewsletterBridge;

use Bfforms\Builder\SyncedForm;
use Bfforms\Submit\Submission;

/** Listens to Bridged Forms: remembers what a saved form subscribes to, and subscribes who agreed. */
final class Subscriptions
{
    /** Control characters, markup and tag brackets, addresses, "word.word" in any script's dot, four digits in a row. */
    private const NO_NAME = '~[\p{Cc}\p{Zl}\p{Zp}<>{}\[\]/\\\\@:]|[\p{L}\p{N}-]{2}[.\x{3002}\x{FF0E}\x{FF61}][\p{L}\p{N}]{2}|(?:\p{N}[ .-]?){4}~u';

    /** Longer than a name, shorter than a message. AcyMailing's column takes 255. */
    private const NAME_LENGTH = 80;

    /** @param \Closure(string, string, array<string, scalar>): void $log level, event, context; never personal data */
    public function __construct(
        private readonly Provider $provider,
        private readonly SettingsStore $store,
        private readonly \Closure $log,
    ) {}

    /** @param SyncedForm $form not a type hint: YOOtheme's container would try to build it */
    public function synced(object $form): void
    {
        $lists = $name = [];
        foreach ($form->fields as $field) {
            // A field changed to another type keeps its hidden settings: only the current type counts.
            if ($field['kind'] === 'consent') {
                $list = $field['props'][FormFieldSettings::LIST] ?? '';
                if (is_string($list) && self::listId($list, $this->provider->id()) !== '') {
                    $lists[$field['ids'][0]] = $list;
                }
            } elseif ($name === [] && in_array($field['kind'], ['text', 'name'], true) && !empty($field['props'][FormFieldSettings::NAME])) {
                $name = $field['ids'];
            }
        }
        $this->store->set("{$form->provider}:{$form->formId}", $lists === [] ? null : new FormSettings($lists, $name));
    }

    /** @param Submission $submission same */
    public function submitted(object $submission): void
    {
        $settings = $this->store->get("{$submission->provider}:{$submission->formId}");
        if ($settings === null) {
            return;
        }

        $lists = [];
        foreach ($settings->lists as $field => $list) {
            if ($submission->consented((string) $field)) {
                $lists[] = self::listId($list, $this->provider->id());
            }
        }
        $lists = array_unique(array_filter($lists, static fn(string $id): bool => $id !== ''));
        $email = self::email($submission);
        if ($lists === [] || $email === '') {
            return;
        }

        $name = self::name($submission, $settings->name);
        foreach ($lists as $list) {
            $context = ['submission' => $submission->id, 'form' => "{$submission->provider}:{$submission->formId}", 'list' => $list];
            // Whatever AcyMailing or an add-on of it prints would end up inside the form's answer and spoil it.
            ob_start();
            try {
                $outcome = $this->provider->available() ? $this->provider->subscribe($email, $name, $list) : Outcome::Unavailable;
            } catch (\Throwable $e) {
                $outcome = Outcome::Failed;
                $context += Log::place($e); // never the message: it may quote the address
            } finally {
                ob_end_clean();
            }
            ($this->log)($outcome->level(), 'subscribe', $context + ['provider' => $this->provider->id(), 'outcome' => $outcome->value]);
        }
    }

    /** "acymailing:3" => "3"; '' for another provider's list or anything else. */
    private static function listId(string $reference, string $provider): string
    {
        [$owner, $id] = explode(':', $reference, 2) + [1 => ''];

        return $owner === $provider ? $id : '';
    }

    /**
     * The form's first email field, as documented. Left empty, nobody is subscribed: the next email field may
     * ask for somebody else's address, and that person ticked nothing.
     *
     * @param Submission $submission
     */
    private static function email(object $submission): string
    {
        foreach ($submission->fields as $field) {
            if ($field->type === 'email') {
                $value = $submission->values[$field->id] ?? '';

                return is_string($value) ? trim($value) : '';
            }
        }

        return '';
    }

    /**
     * AcyMailing greets with the name, in the subject too, and its confirmation email goes to whatever address
     * was typed. So a name that could carry a stranger's message (a link, a tag, a phone number, a line break)
     * is left out; the form entry keeps it.
     *
     * @param Submission $submission
     * @param list<string> $fields
     */
    private static function name(object $submission, array $fields): string
    {
        $parts = array_map(static fn(string $id): string|array => $submission->values[$id] ?? '', $fields);

        $name = trim(implode(' ', array_filter($parts, static fn(string|array $part): bool => is_string($part) && $part !== '')));

        // 0 = looked at and clean. Broken UTF-8 gives false.
        return preg_match(self::NO_NAME, $name) === 0 ? trim(mb_substr($name, 0, self::NAME_LENGTH)) : '';
    }
}
