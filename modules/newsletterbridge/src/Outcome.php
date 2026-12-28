<?php

declare(strict_types=1);

namespace NewsletterBridge;

/** What happened to one subscription request. The visitor never sees it; the log does. */
enum Outcome: string
{
    /** New subscriber. */
    case Created = 'created';
    /** Known subscriber, new on this list. */
    case Subscribed = 'subscribed';
    /** Already on the list. */
    case Unchanged = 'unchanged';
    /** The provider does not let a visitor change an existing subscriber. */
    case Refused = 'refused';
    /** Subscribed, but the confirmation email did not go out: this person will not receive anything. */
    case ConfirmationFailed = 'confirmation_failed';
    /** The list was deleted after the form was saved. */
    case ListMissing = 'list_missing';
    /** The provider is not active or not installed. */
    case Unavailable = 'unavailable';
    case Failed = 'failed';

    public function level(): string
    {
        return match ($this) {
            self::Created, self::Subscribed, self::Unchanged => 'info',
            self::Refused, self::ConfirmationFailed => 'warning',
            self::ListMissing, self::Unavailable, self::Failed => 'error',
        };
    }
}
