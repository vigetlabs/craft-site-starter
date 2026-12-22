<?php

/**
 * The app config for tests.
 *
 * It loads the site's modules from config/app.php, so tests boot what the site boots. Its other
 * components (a Redis cache, a queue, sessions…) stay Craft's defaults. If config/app.php becomes
 * multi-environment ('*' => [...]), read its '*' key here.
 */

use craft\helpers\App;
use yii\caching\ArrayCache;
use yii\caching\FileCache;

$site = require CRAFT_ROOT_PATH . '/config/app.php';

return [
    'modules' => $site['modules'] ?? [],
    'bootstrap' => $site['bootstrap'] ?? [],
    'components' => [
        // A cache that lasts one test. The per-test transaction doesn't roll back the data cache,
        // and `{% cache %}` tags would otherwise keep their output between runs. Every request
        // in a functional test shares one app, and so one cache.
        'cache' => [
            'class' => ArrayCache::class,
        ],
        'db' => function() {
            $config = App::dbConfig();
            // Craft turns the schema cache off when YII_DEBUG is on, and the test setup always
            // defines it. Without it, each test's new connection reads the schema of every table
            // it touches from INFORMATION_SCHEMA. Yii's DDL commands (createTable, addColumn…)
            // refresh the cached schema of the table they change, and
            // CraftWithFixtureReuse::setupDb() refreshes it all on a full run.
            $config['enableSchemaCache'] = true;
            // Its own cache, since the data cache lasts one test
            $config['schemaCache'] = Craft::createObject([
                'class' => FileCache::class,
                'cachePath' => '@runtime/schema-cache',
            ]);
            return Craft::createObject($config);
        },
    ],
];
