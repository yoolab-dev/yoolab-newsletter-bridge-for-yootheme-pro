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

    /** @param \Closure(): string $init Path of AcyMailing's init.php, or '' when it is not active. */
    public function __construct(
        private readonly \Closure $init,
        private readonly Throttle $throttle,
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
        return trim((string) acym_config()->get('from_email', '')) !== '';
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
            $users->subscribe([$id], [(int) $listId]);

            return self::confirmationFailed($users) ? Outcome::ConfirmationFailed : Outcome::Created;
        }

        // Somebody typed this address into a public form: that proves nothing about who they are, so the
        // stored name stays, and AcyMailing's "none may change it" (its default) is obeyed. An address
        // still waiting for its confirmation receives no newsletter before confirming: safe to add.
        $waiting = empty($user->confirmed) && (int) acym_config()->get('require_confirmation', 1) === 1;
        if (!$waiting && !$users->canChangeSubscriptions(null, $email)) {
            return Outcome::Refused;
        }
        $added = $users->subscribe([(int) $user->id], [(int) $listId]);
        // The first email may be lost, so send it again, but never let a form flood somebody's inbox.
        if ($waiting && $this->mayMail($email)) {
            $users->sendConfirmation((int) $user->id);
            if (self::confirmationFailed($users)) {
                return Outcome::ConfirmationFailed;
            }
        }

        return $added ? Outcome::Subscribed : Outcome::Unchanged;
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
