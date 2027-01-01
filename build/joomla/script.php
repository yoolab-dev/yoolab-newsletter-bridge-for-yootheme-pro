<?php

// Install guard only: Joomla creates and drops the table itself (sql/).

declare(strict_types=1);

\defined('_JEXEC') || exit;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(InstallerScriptInterface::class, new class () implements InstallerScriptInterface {
            public function install(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function update(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function uninstall(InstallerAdapter $adapter): bool
            {
                return true;
            }

            /**
             * The latest patch of every line that Joomla still maintains, on the day of the release: each site is held to
             * the minimum of its own line. The update file names the same lines (bin/build.sh, <targetplatform>).
             */
            public const JOOMLA = [5 => '5.4.12', 6 => '6.2.2'];

            public function preflight(string $type, InstallerAdapter $adapter): bool
            {
                if ($type === 'uninstall') {
                    return true;
                }

                $problems = [];
                // Joomla ignores a minimum PHP in the install manifest; this is the only guard. The plugin's
                // code targets PHP 8.4 and would break every request on older PHP with a parse error.
                if (PHP_VERSION_ID < 80400) {
                    $problems[] = self::requirement('PHP', '8.4', PHP_VERSION);
                }
                $joomla = $this->lacks(JVERSION);
                if ($joomla !== null) {
                    $problems[] = $joomla;
                }
                if ($problems === []) {
                    return true;
                }

                $needed = \count($problems) === 1 ? $problems[0]
                    : self::text('NEEDS_BOTH', '%first% and %second%', ['%first%' => $problems[0], '%second%' => $problems[1]]);
                Factory::getApplication()->enqueueMessage(
                    htmlspecialchars(self::text('NEEDS', 'Yoolab Newsletter Bridge for YOOtheme Pro needs %needed%. Nothing was installed.', ['%needed%' => $needed]), ENT_QUOTES, 'UTF-8'),
                    'error',
                );

                return false;
            }

            /**
             * What a site on this Joomla lacks, or null. A line older than the listed ones needs the oldest of them. A newer
             * line (7) is let in: this is a minimum, the update file is what limits the lines, and a refusal here would lock
             * the plugin out on the day that line comes out.
             */
            public function lacks(string $joomla): ?string
            {
                $line = (int) $joomla;
                $oldest = min(array_keys(self::JOOMLA));
                $minimum = self::JOOMLA[$line] ?? ($line < $oldest ? self::JOOMLA[$oldest] : null);

                return $minimum !== null && version_compare($joomla, $minimum, '<') ? self::requirement('Joomla', $minimum, $joomla) : null;
            }

            private static function requirement(string $product, string $minimum, string $version): string
            {
                return self::text('REQUIREMENT', '%product% %minimum% or newer (this site runs %version%)', ['%product%' => $product, '%minimum%' => $minimum, '%version%' => $version]);
            }

            /**
             * A message in the administrator's language, from the .sys.ini files: Joomla loads the ones in the package before
             * it runs this script. English when they are missing, where Joomla would show the bare key.
             *
             * @param array<string, string> $values
             */
            private static function text(string $key, string $english, array $values): string
            {
                $key = 'PLG_SYSTEM_NEWSLETTERBRIDGE_' . $key;
                $text = Text::_($key);

                return strtr($text === $key ? $english : $text, $values);
            }

            public function postflight(string $type, InstallerAdapter $adapter): bool
            {
                return true;
            }
        });
    }
};
