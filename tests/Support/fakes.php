<?php

declare(strict_types=1);

// Just enough of AcyMailing, Bridged Forms' payloads and YOOtheme to run the core without them.

namespace AcyMailing\Classes {
    final class FakeAcyMailing
    {
        /** @var array<string, mixed> */
        public static array $config = [];
        /** @var array<int, object> */
        public static array $lists = [];
        /** @var array<string, object> email => subscriber */
        public static array $users = [];
        /** @var list<string> addresses a confirmation email was sent to */
        public static array $mails = [];
        public static bool $mailWorks = true;
        public static bool $saves = true;

        public static function reset(): void
        {
            self::$config = ['require_confirmation' => 1, 'allow_modif' => 'none', 'from_email' => 'news@site.test'];
            self::$lists = [1 => (object) ['id' => '1', 'name' => 'News', 'type' => 'standard', 'active' => '1']];
            self::$users = self::$mails = [];
            self::$mailWorks = self::$saves = true;
        }
    }

    class ListClass
    {
        public function getAll(): array
        {
            return FakeAcyMailing::$lists;
        }

        public function getOneById(int $id): ?object
        {
            return FakeAcyMailing::$lists[$id] ?? null;
        }
    }

    class UserClass
    {
        public $confirmationSentSuccess;
        public $confirmationSentError;

        public function getOneByEmail(string $email): ?object
        {
            return FakeAcyMailing::$users[$email] ?? null;
        }

        public function save(object $user): ?int
        {
            if (!FakeAcyMailing::$saves) {
                return null;
            }
            $user->id = count(FakeAcyMailing::$users) + 1;
            $user->active = 1;
            $user->lists = [];
            FakeAcyMailing::$users[$user->email] = $user;
            $this->sendConfirmation($user->id);

            return $user->id;
        }

        public function subscribe($userIds, array $addLists): bool
        {
            $user = self::byId($userIds[0]);
            $new = array_diff($addLists, $user->lists);
            array_push($user->lists, ...$new);

            return $new !== [];
        }

        public function getUserSubscriptionById(int $userId): array
        {
            $user = self::byId($userId);
            $row = fn(int $status): \Closure => fn(int $id): object => (object) ['id' => (string) $id, 'status' => (string) $status];

            return [...array_map($row(1), $user->lists), ...array_map($row(0), $user->left ?? [])];
        }

        public function sendConfirmation(int $userId): void
        {
            if ((int) FakeAcyMailing::$config['require_confirmation'] !== 1) {
                return;
            }
            FakeAcyMailing::$mails[] = self::byId($userId)->email;
            $this->confirmationSentSuccess = FakeAcyMailing::$mailWorks;
            $this->confirmationSentError = FakeAcyMailing::$mailWorks ? 'sent' : 'not sent';
        }

        public function canChangeSubscriptions(?int $userId, string $email): bool
        {
            return FakeAcyMailing::$config['allow_modif'] !== 'none';
        }

        private static function byId(int $id): object
        {
            return array_values(array_filter(FakeAcyMailing::$users, fn(object $u): bool => (int) $u->id === $id))[0];
        }
    }
}

namespace YOOtheme {
    /** The editor's translator: the admin's language, and the files it was handed. */
    class Translator
    {
        public string $locale = 'en_GB';
        /** @var list<string> */
        public array $resources = [];

        public function getLocale(): string
        {
            return $this->locale;
        }

        public function addResource(string $file): void
        {
            $this->resources[] = $file;
        }
    }

    /** The container: what a test put there, or a fault, as when a file is missing. */
    function app(string $id): object
    {
        return $GLOBALS['nb_services'][$id] ?? throw new \Error("Class \"{$id}\" not found, ada@x.test");
    }
}

namespace {
    function acym_config(): object
    {
        return new class {
            public function get(string $name, mixed $default = ''): mixed
            {
                return AcyMailing\Classes\FakeAcyMailing::$config[$name] ?? $default;
            }
        };
    }
}

namespace NewsletterBridge\Tests\Support {
    use NewsletterBridge\FormSettings;
    use NewsletterBridge\Lock;
    use NewsletterBridge\Outcome;
    use NewsletterBridge\Provider;
    use NewsletterBridge\SettingsStore;
    use NewsletterBridge\Throttle;

    final class MemoryStore implements SettingsStore
    {
        /** @var array<string, mixed> what a database would hold */
        public array $data = [];

        public function get(string $form): ?FormSettings
        {
            return FormSettings::fromArray($this->data[$form] ?? null);
        }

        public function set(string $form, ?FormSettings $settings): void
        {
            unset($this->data[$form]);
            if ($settings !== null) {
                $this->data[$form] = json_decode((string) json_encode($settings->toArray()), true);
            }
        }
    }

    final class MemoryThrottle implements Throttle
    {
        /** @var list<string> */
        public array $seen = [];
        /** @var array<string, int> how long each key was to be kept, in seconds */
        public array $kept = [];

        public function allow(string $key, int $seconds): bool
        {
            $this->kept[$key] = $seconds;
            if (in_array($key, $this->seen, true)) {
                return false;
            }
            $this->seen[] = $key;

            return true;
        }
    }

    final class MemoryLock implements Lock
    {
        /** @var list<string> */
        public array $held = [];

        public function hold(string $key, \Closure $work): mixed
        {
            $this->held[] = $key;

            return $work();
        }
    }

    final class FakeProvider implements Provider
    {
        /** @var list<array{string, string, string}> */
        public array $calls = [];
        public bool $available = true;
        public bool $canSend = true;
        /** @var array<string, string> */
        public array $lists = ['3' => 'News', '4' => 'News'];
        public ?\Throwable $throws = null;
        /** What asking about the lists or the sender throws. */
        public ?\Throwable $broken = null;
        public string $prints = '';

        public function id(): string
        {
            return 'acymailing';
        }

        public function available(): bool
        {
            return $this->available;
        }

        public function canSend(): bool
        {
            return $this->broken === null ? $this->canSend : throw $this->broken;
        }

        public function lists(): array
        {
            return $this->broken === null ? $this->lists : throw $this->broken;
        }

        public function subscribe(string $email, string $name, string $listId): Outcome
        {
            $this->calls[] = [$email, $name, $listId];
            echo $this->prints;
            if ($this->throws !== null) {
                throw $this->throws;
            }

            return Outcome::Created;
        }
    }

    /** Bridged Forms' Submission, as its README describes it. */
    final class FakeSubmission
    {
        /**
         * @param list<object> $fields
         * @param array<string, string|list<string>> $values
         * @param list<string> $consents
         */
        public function __construct(
            public readonly array $fields,
            public readonly array $values,
            private readonly array $consents,
            public readonly string $id = 'abc',
            public readonly string $provider = 'gf',
            public readonly string $formId = '17',
        ) {}

        public function consented(string $fieldId): bool
        {
            return in_array($fieldId, $this->consents, true);
        }
    }
}
