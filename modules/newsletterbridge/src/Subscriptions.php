<?php

declare(strict_types=1);

namespace NewsletterBridge;

use Bfforms\Builder\SyncedForm;
use Bfforms\Submit\Submission;

/** Listens to Bridged Forms: remembers what a saved form subscribes to, and subscribes who agreed. */
final class Subscriptions
{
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
            try {
                $outcome = $this->provider->available() ? $this->provider->subscribe($email, $name, $list) : Outcome::Unavailable;
            } catch (\Throwable $e) {
                // Class and place only: the message may quote the address.
                $outcome = Outcome::Failed;
                $context += ['error' => $e::class, 'at' => basename($e->getFile()) . ':' . $e->getLine()];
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
     * The first email field the visitor filled in.
     *
     * @param Submission $submission
     */
    private static function email(object $submission): string
    {
        foreach ($submission->fields as $field) {
            $value = $submission->values[$field->id] ?? '';
            if ($field->type === 'email' && is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }

    /**
     * @param Submission $submission
     * @param list<string> $fields
     */
    private static function name(object $submission, array $fields): string
    {
        $parts = array_map(static fn(string $id): string|array => $submission->values[$id] ?? '', $fields);

        return trim(implode(' ', array_filter($parts, static fn(string|array $part): bool => is_string($part) && $part !== '')));
    }
}
