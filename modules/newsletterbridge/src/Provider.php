<?php

declare(strict_types=1);

namespace NewsletterBridge;

/** A newsletter tool. AcyMailing is the only one so far. */
interface Provider
{
    /** Stored in layouts as the first half of a list reference ("acymailing:3"): never change it. */
    public function id(): string;

    public function available(): bool;

    /** False when the tool cannot send its confirmation email yet. Only meaningful when available. */
    public function canSend(): bool;

    /** @return array<string, string> list id => name */
    public function lists(): array;

    /** Runs while the visitor waits, only after they ticked the box for this list. */
    public function subscribe(string $email, string $name, string $listId): Outcome;
}
