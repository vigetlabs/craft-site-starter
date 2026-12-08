<?php

declare(strict_types=1);

namespace Helper;

use craft\services\Config;

/**
 * Craft's config service, reading each config file from tests/_craft/config when it's there, and
 * otherwise from the site's config/.
 *
 * So tests run with the site's plugin settings and custom config, and tests/_craft/config only
 * holds what tests change. tests/_craft/config/test.php installs it.
 *
 * routes.php doesn't go through this service (Craft reads it from the config path directly), so
 * tests/_craft/config has its own, which loads the site's.
 */
class SiteConfigFallback extends Config
{
    public string $siteConfigDir = '';

    public function getConfigFilePath(string $filename): string
    {
        $path = parent::getConfigFilePath($filename);

        if (file_exists($path) || $this->siteConfigDir === '') {
            return $path;
        }

        return $this->siteConfigDir . DIRECTORY_SEPARATOR . $filename . '.php';
    }
}
