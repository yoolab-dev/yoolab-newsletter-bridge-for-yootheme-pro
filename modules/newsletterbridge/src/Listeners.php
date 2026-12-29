<?php

declare(strict_types=1);

namespace NewsletterBridge;

use Bfforms\Builder\SyncedForm;
use Bfforms\Submit\Submission;

use function YOOtheme\app;

/**
 * Where YOOtheme and Bridged Forms call us. A fault stays here: the editor opens without our settings, a saved
 * layout stays saved, a sent form stays sent. Payloads are typed `object`: given a class name, YOOtheme's
 * container would try to build it.
 */
final class Listeners
{
    public static function editor(): void
    {
        Guard::run('translations', static fn() => app(EditorTranslations::class)->handle());
    }

    /**
     * @param array<string, mixed> $type
     * @return array<string, mixed>
     */
    public static function fieldType(array $type): array
    {
        return Guard::run('editor', static fn(): array => app(FormFieldSettings::class)->handle($type), $type);
    }

    /** @param SyncedForm $form */
    public static function synced(object $form): void
    {
        Guard::run('settings', static fn() => app(Subscriptions::class)->synced($form));
    }

    /** @param Submission $submission */
    public static function submitted(object $submission): void
    {
        try {
            app(Subscriptions::class)->submitted($submission);
        } catch (\Throwable $e) {
            // Not Guard: it logs the message, and a message about a submission may quote the address.
            Log::fault('submitted', $e);
        }
    }
}
