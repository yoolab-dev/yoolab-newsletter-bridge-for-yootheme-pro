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

        $json = $db->setQuery($query)->loadResult();

        return is_string($json) ? FormSettings::fromArray(json_decode($json, true)) : null;
    }

    public function set(string $form, ?FormSettings $settings): void
    {
        $db = self::db();
        if ($settings === null) {
            $query = $db->getQuery(true)
                ->delete($db->quoteName(self::TABLE))
                ->where($db->quoteName('form') . ' = :form')
                ->bind(':form', $form);
            $db->setQuery($query)->execute();

            return;
        }
        // One statement, never delete and insert: a fault or a visitor in between would find no settings.
        $row = (object) ['form' => $form, 'settings' => json_encode($settings->toArray(), JSON_THROW_ON_ERROR)];
        $this->has($form) ? $db->updateObject(self::TABLE, $row, 'form') : $db->insertObject(self::TABLE, $row);
    }

    private function has(string $form): bool
    {
        $db = self::db();
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('form') . ' = :form')
            ->bind(':form', $form);

        return is_numeric($count = $db->setQuery($query)->loadResult()) && (int) $count > 0;
    }

    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
