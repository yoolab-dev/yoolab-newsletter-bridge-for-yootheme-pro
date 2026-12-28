<?php

declare(strict_types=1);

namespace NewsletterBridge\Joomla;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use NewsletterBridge\FormSettings;
use NewsletterBridge\SettingsStore;

/** One row per plugin form (build/joomla/sql). */
final class TableStore implements SettingsStore
{
    private const TABLE = '#__newsletterbridge_forms';

    public function get(string $form): ?FormSettings
    {
        $db = self::db();
        $query = $db->getQuery(true)
            ->select($db->quoteName('settings'))
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('form') . ' = :form')
            ->bind(':form', $form);

        return FormSettings::fromArray(json_decode((string) $db->setQuery($query)->loadResult(), true));
    }

    public function set(string $form, ?FormSettings $settings): void
    {
        $db = self::db();
        $query = $db->getQuery(true)
            ->delete($db->quoteName(self::TABLE))
            ->where($db->quoteName('form') . ' = :form')
            ->bind(':form', $form);
        $db->setQuery($query)->execute();
        if ($settings !== null) {
            $row = (object) ['form' => $form, 'settings' => json_encode($settings->toArray(), JSON_THROW_ON_ERROR)];
            $db->insertObject(self::TABLE, $row);
        }
    }

    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
