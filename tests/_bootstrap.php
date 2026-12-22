<?php

use craft\test\TestSetup;

ini_set('date.timezone', 'UTC');
date_default_timezone_set('UTC');

define('CRAFT_ROOT_PATH', dirname(__DIR__));
define('CRAFT_TESTS_PATH', __DIR__);
define('CRAFT_VENDOR_PATH', CRAFT_ROOT_PATH . '/vendor');

// Craft's Codeception module deletes CRAFT_CONFIG_PATH/project before and after every suite, so
// the test config must never be config/. tests/_craft/config loads the site's own config files
// where tests should use them.
define('CRAFT_CONFIG_PATH', __DIR__ . '/_craft/config');
define('CRAFT_STORAGE_PATH', __DIR__ . '/_craft/storage');

// Both suites render the site's own templates and translations, and apply its content migrations
define('CRAFT_TEMPLATES_PATH', CRAFT_ROOT_PATH . '/templates');
define('CRAFT_TRANSLATIONS_PATH', CRAFT_ROOT_PATH . '/translations');
define('CRAFT_MIGRATIONS_PATH', CRAFT_ROOT_PATH . '/migrations');

/**
 * Sets an environment variable where Craft reads it. App::env() reads $_SERVER before getenv().
 */
$setEnv = static function(string $name, string $value): void {
    putenv("$name=$value");
    $_SERVER[$name] = $value;
    $_ENV[$name] = $value;
};

// Tests don't load .env. The site's base URL is @primarySiteUrl, so pin it, and tests that assert
// URLs pass on every machine and in CI.
$setEnv('PRIMARY_SITE_URL', 'https://site.test');

// Tests run against their own database. A full run drops every table in it.
//
// Craft reads the database from CRAFT_DB_* variables, which override config files, and DDEV sets
// them for the site's own database. So point those variables at the test database: `test` by
// default (DDEV's post-start hook creates it), or CRAFT_TEST_DB_DATABASE, or CRAFT_TEST_DB_DSN.
// CraftWithFixtureReuse::setupDb() refuses to run against a database whose name doesn't contain
// "test".
$setEnv('CRAFT_DB_DATABASE', getenv('CRAFT_TEST_DB_DATABASE') ?: 'test');

if ($testDsn = getenv('CRAFT_TEST_DB_DSN')) {
    $setEnv('CRAFT_DB_DSN', $testDsn);
}

TestSetup::configureCraft();
