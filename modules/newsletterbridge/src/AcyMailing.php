<?php

declare(strict_types=1);

namespace NewsletterBridge;

use AcyMailing\Classes\ListClass;
use AcyMailing\Classes\UserClass;

/**
 * AcyMailing through its own PHP classes, as its developer page documents ("custom script using our
 * code"). It runs inside the site: no API key, and nothing leaves the server from here.
 */
final class AcyMailing implements Provider
{
    /** One confirmation email per address in this time, however often the form is sent. */
    private const RESEND_SECONDS = 900;

    /** @var array<int, true> subscribers created in this request: theirs is every list ticked in the same form */
    private array $created = [];

    /** @param \Closure(): string $init Path of AcyMailing's init.php, or '' when it is not active. */
    public function __construct(
        private readonly \Closure $init,
        private readonly Throttle $throttle,
        private readonly Lock $lock,
    ) {}

    public function id(): string
    {
        return 'acymailing';
    }

    public function available(): bool
    {
        // Asked every time: the file and the loaded classes outlive the plugin being switched off.
        $init = ($this->init)();
        if ($init === '') {
            return false;
        }
        if (!class_exists(UserClass::class) && is_file($init)) {
            include_once $init;
        }

        return class_exists(UserClass::class);
    }

    public function canSend(): bool
    {
        return trim(self::setting('from_email')) !== '';
    }

    public function lists(): array
    {
        $lists = [];
        foreach ((new ListClass())->getAll() as $list) {
            // The other types ("front", "followup"…) are AcyMailing's own.
            if (($list->type ?? 'standard') === 'standard' && !empty($list->active)) {
                $lists[(string) $list->id] = (string) $list->name;
            }
        }

        return $lists;
    }

    /**
     * Subscribes like AcyMailing's own form does, and stops where it would: its confirmation setting
     * (double opt-in) and "who may change a subscription" stay in charge.
     */
    public function subscribe(string $email, string $name, string $listId): Outcome
    {
        // First: AcyMailing would create the subscriber, and mail them, before noticing.
        if ((new ListClass())->getOneById((int) $listId) === null) {
            return Outcome::ListMissing;
        }

        return $this->lock->hold('subscriber:' . strtolower($email), fn(): Outcome => $this->add($email, $name, (int) $listId));
    }

    private function add(string $email, string $name, int $listId): Outcome
    {
        $users = new UserClass();
        // save() inserts whenever there is no id: look the address up first.
        $user = $users->getOneByEmail($email);
        if ($user === null) {
            $this->mayMail($email);
            // Sends the confirmation email when the site requires it.
            $id = (int) $users->save((object) ['email' => $email, 'name' => $name, 'confirmed' => 0, 'source' => 'Yoolab Newsletter Bridge']);
            if ($id === 0) {
                return Outcome::Failed;
            }
            $this->created[$id] = true;
            $users->subscribe([$id], [$listId]);

            return self::confirmationFailed($users) ? Outcome::ConfirmationFailed : Outcome::Created;
        }

        // Somebody typed this address into a public form: that proves nothing about who they are, so the
        // stored name stays, and AcyMailing's "none may change it" (its default) is obeyed. An address
        // still waiting for its confirmation receives no newsletter before confirming: safe to add, unless
        // its owner already left a list or the site switched it off. Then nobody else may sign it up again.
        $waiting = empty($user->confirmed) && self::setting('require_confirmation', '1') === '1';
        $free = isset($this->created[(int) $user->id])
            || ($waiting && !empty($user->active) && !self::left($users, (int) $user->id));
        if (!$free && !$users->canChangeSubscriptions(null, $email)) {
            return Outcome::Refused;
        }
        $added = $users->subscribe([(int) $user->id], [$listId]);
        // The first email may be lost, so send it again, but never let a form flood somebody's inbox.
        if ($waiting && $this->mayMail((string) $user->email)) {
            $users->sendConfirmation((int) $user->id);
            if (self::confirmationFailed($users)) {
                return Outcome::ConfirmationFailed;
            }
        }

        return $added ? Outcome::Subscribed : Outcome::Unchanged;
    }

    private static function setting(string $name, string $default = ''): string
    {
        $value = acym_config()->get($name, $default);

        return is_scalar($value) ? (string) $value : $default;
    }

    /** Whether this subscriber unsubscribed from any list. */
    private static function left(UserClass $users, int $id): bool
    {
        foreach ($users->getUserSubscriptionById($id) as $list) {
            if ((int) $list->status !== 1) {
                return true;
            }
        }

        return false;
    }

    private function mayMail(string $email): bool
    {
        return $this->throttle->allow('confirmation:' . strtolower($email), self::RESEND_SECONDS);
    }

    /** The error text is set only when AcyMailing tried to send. */
    private static function confirmationFailed(UserClass $users): bool
    {
        return isset($users->confirmationSentError) && !$users->confirmationSentSuccess;
    }
}
