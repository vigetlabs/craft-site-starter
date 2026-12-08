<?php

/**
 * The site's general config, with what tests need on top.
 */

use craft\config\GeneralConfig;

/** @var GeneralConfig $config */
$config = require CRAFT_ROOT_PATH . '/config/general.php';

return $config
    // Full errors in failing tests
    ->devMode(true)
    // Tests don't load .env, so CRAFT_SECURITY_KEY isn't set
    ->securityKey('tests-only-not-a-secret')
    // Lets tests post to controller actions without first fetching a CSRF token
    ->enableCsrfProtection(false);
