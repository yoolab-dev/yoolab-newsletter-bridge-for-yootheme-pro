<?php

declare(strict_types=1);

namespace NewsletterBridge;

/** What the builder says about one plugin form: which consent subscribes to which list. */
final class FormSettings
{
    /**
     * @param array<int|string, string> $lists Submission id of a Consent field => list reference ("acymailing:3").
     * @param list<string> $name Submission ids of the field used as the subscriber's name (two for first and last).
     */
    public function __construct(
        public readonly array $lists,
        public readonly array $name = [],
    ) {}

    /** @return array{lists: array<int|string, string>, name: list<string>} */
    public function toArray(): array
    {
        return ['lists' => $this->lists, 'name' => $this->name];
    }

    /** Null when the stored value is not ours or subscribes to nothing. */
    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data) || !is_array($data['lists'] ?? null)) {
            return null;
        }
        $lists = array_filter($data['lists'], is_string(...));
        $name = array_values(array_filter((array) ($data['name'] ?? []), is_string(...)));

        return $lists === [] ? null : new self($lists, $name);
    }
}
