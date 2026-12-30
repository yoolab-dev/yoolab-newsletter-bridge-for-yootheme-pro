<?php

// Install guard only: Joomla creates and drops the table itself (sql/).

declare(strict_types=1);

\defined('_JEXEC') || exit;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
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

            public function preflight(string $type, InstallerAdapter $adapter): bool
            {
                if ($type === 'uninstall') {
                    return true;
                }

                $problems = [];
                // Joomla ignores a minimum PHP in the install manifest; this is the only guard. The plugin's
                // code targets PHP 8.4 and would break every request on older PHP with a parse error.
                if (PHP_VERSION_ID < 80400) {
                    $problems[] = 'PHP 8.4 or newer (this site runs ' . PHP_VERSION . ')';
                }
                // The oldest supported branch and the current one, at the releases that fixed the critical
                // 2026 core advisories (CVE-2026-123214, CVE-2026-133347).
                $minimum = version_compare(JVERSION, '6.0', '>=') ? '6.2.2' : '5.4.12';
                if (version_compare(JVERSION, $minimum, '<')) {
                    $problems[] = 'Joomla ' . $minimum . ' or newer (this site runs ' . JVERSION . ')';
                }
                if ($problems === []) {
                    return true;
                }

                Factory::getApplication()->enqueueMessage(
                    htmlspecialchars('Yoolab Newsletter Bridge for YOOtheme Pro needs ' . implode(' and ', $problems) . '. Nothing was installed.', ENT_QUOTES, 'UTF-8'),
                    'error',
                );

                return false;
            }

            public function postflight(string $type, InstallerAdapter $adapter): bool
            {
                return true;
            }
        });
    }
};
