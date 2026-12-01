<?php

use craft\test\TestSetup;
use Helper\SiteConfigFallback;

$config = TestSetup::createTestCraftObjectConfig();

// Read the config files in this folder first, then the site's config/
$configService = new SiteConfigFallback();
$configService->env = 'test';
$configService->configDir = CRAFT_CONFIG_PATH;
$configService->appDefaultsDir = $config['components']['config']->appDefaultsDir;
$configService->siteConfigDir = CRAFT_ROOT_PATH . '/config';
$config['components']['config'] = $configService;

return $config;
