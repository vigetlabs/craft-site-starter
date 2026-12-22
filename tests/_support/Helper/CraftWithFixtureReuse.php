<?php

declare(strict_types=1);

namespace Helper;

use Codeception\Exception\ModuleException;
use Codeception\Lib\Connector\Yii2\ConnectionWatcher;
use Codeception\Lib\Connector\Yii2\FixturesStore;
use Codeception\Test\Cest;
use Codeception\Test\TestCaseWrapper;
use Codeception\TestInterface;
use Craft;
use craft\behaviors\CustomFieldBehavior;
use craft\test\Craft as CraftModule;
use craft\test\CraftConnector;
use Illuminate\Support\Collection;

/**
 * \craft\test\Craft, but fixtures declared in `_fixtures()` stay loaded while
 * consecutive tests declare the same set.
 *
 * The stock module unloads and reloads `_fixtures()` around every test. The
 * fixtures load before the per-test transaction opens, so rolling it back
 * already restores them. On a large suite, reloading can be most of the run
 * time.
 *
 * The data cache is outside the transaction, so element caches are invalidated
 * before each test that reuses fixtures.
 *
 * Fixtures are still unloaded and loaded again when:
 * - the next test declares a different set, or none (a bare class name and
 *   `['class' => ...]` count as the same; see declaredFixtures())
 * - the per-test transaction ended during the test (TRUNCATE and DDL commit it
 *   implicitly), because the rollback can't restore the fixtures then
 *
 * Fixtures that a test loads itself with haveFixtures() are unloaded after that
 * test, as before.
 *
 * Set `reuseFixtures: false` in codeception.yml to get the stock behavior.
 *
 * It also fails the suite when a data provider builds an element. See
 * failIfCustomFieldBehaviorLoadedEarly().
 *
 * And before every suite, it stops unless the database is a test database, and
 * refreshes the schema cache on a clean install. See setupDb().
 */
class CraftWithFixtureReuse extends CraftModule
{
    /**
     * The test method that first loaded CustomFieldBehavior, e.g.
     * `tests\unit\ArticleTest::summaryProvider()`.
     */
    private ?string $customFieldBehaviorLoadedBy = null;

    /**
     * The `_fixtures()` definition that the first $sharedStoreCount entries of
     * $loadedFixtures were loaded from.
     *
     * @var array<array-key, mixed>|null
     */
    private ?array $sharedFixtures = null;

    private int $sharedStoreCount = 0;

    /**
     * Stores from a previous fixture set. There's no app to unload them with
     * until the next test boots one.
     *
     * @var FixturesStore[]
     */
    private array $staleStores = [];

    /**
     * @inheritdoc
     */
    public function _initialize(): void
    {
        // Prepended, so it runs before Craft's autoloader generates the class
        spl_autoload_register($this->recordCustomFieldBehaviorLoad(...), prepend: true);

        parent::_initialize();
    }

    /**
     * @inheritdoc
     */
    public function _beforeSuite($settings = []): void
    {
        $this->failIfCustomFieldBehaviorLoadedEarly();

        parent::_beforeSuite($settings);
    }

    /**
     * @inheritdoc
     *
     * Stops unless the database's name contains "test". A full run drops every
     * table in it, and fixtures load outside the per-test transaction, so even an
     * `--env fast` run writes to it. tests/_bootstrap.php points Craft at the test
     * database.
     *
     * Refreshes the table schema cache on a clean install. It lives in
     * tests/_craft/storage and outlives the DB it describes (see
     * tests/_craft/config/app.php).
     *
     * @throws ModuleException
     */
    public function setupDb(): void
    {
        $this->failUnlessTestDatabase();

        if (!empty($this->_getConfig('dbSetup')['clean'])) {
            Craft::$app->getDb()->getSchema()->refresh();
        }

        parent::setupDb();
    }

    /**
     * @inheritdoc
     */
    public function _before(TestInterface $test): void
    {
        $this->sharedStoreCount = 0;
        $reusing = false;

        if ($this->reuseFixtures()) {
            $fixtures = $this->declaredFixtures($test);

            if ($fixtures === null || $fixtures !== $this->sharedFixtures) {
                $this->staleStores = [...$this->staleStores, ...$this->loadedFixtures];
                $this->loadedFixtures = [];
                $this->sharedFixtures = $fixtures;
            } elseif ($this->loadedFixtures !== []) {
                $this->debugSection('Fixtures', 'Reusing fixtures from the previous test');
                $reusing = true;
            }
        }

        // Loads `_fixtures()` only when $loadedFixtures is empty
        parent::_before($test);

        if ($reusing) {
            // The rollback doesn't reach the data cache, so the previous test may
            // have cached a state of these elements that's gone now. Reloading
            // cleared this by saving the elements again.
            Craft::$app->getElements()->invalidateAllCaches();
        }
    }

    /**
     * @inheritdoc
     */
    public function _after(TestInterface $test): void
    {
        if (!$this->reuseFixtures()) {
            parent::_after($test);
            return;
        }

        $shared = [];

        if ($this->rollbackRestoresFixtures()) {
            // Hide the shared set from the parent's cleanup
            $shared = array_splice($this->loadedFixtures, 0, $this->sharedStoreCount);
        } elseif ($this->sharedStoreCount > 0) {
            $this->debugSection('Fixtures', 'The transaction ended during the test, so its fixtures will be reloaded');
        }

        try {
            parent::_after($test);
        } finally {
            $this->loadedFixtures = [...$shared, ...$this->loadedFixtures];
        }
    }

    /**
     * @inheritdoc
     */
    public function _afterSuite(): void
    {
        $this->unloadRemainingFixtures();

        parent::_afterSuite();
    }

    /**
     * @inheritdoc
     */
    public function haveFixtures($fixtures): void
    {
        // Free up the previous set (and its unique keys) before loading the next one
        $this->unloadStaleStores();

        parent::haveFixtures($fixtures);
    }

    /**
     * @inheritdoc
     */
    protected function startTransactions(): void
    {
        // For tests that declare no fixtures, haveFixtures() didn't run
        $this->unloadStaleStores();
        $this->sharedStoreCount = count($this->loadedFixtures);

        parent::startTransactions();
    }

    /**
     * Fails the suite if CustomFieldBehavior was loaded while Codeception loaded
     * the tests.
     *
     * Codeception calls data providers before _beforeSuite(), while the app that
     * _initialize() warmed up says Craft isn't installed. An element built then
     * loads a CustomFieldBehavior with no field handles, and PHP keeps that class
     * for the whole run. A full run adds the handles back as it applies the
     * project config. `--env fast` doesn't, so every fixture that sets a custom
     * field fails with "Setting unknown property: CustomFieldBehavior::<field>".
     *
     * @throws ModuleException
     */
    private function failIfCustomFieldBehaviorLoadedEarly(): void
    {
        // A suite that ran earlier in this process loaded it with its handles
        if (!class_exists(CustomFieldBehavior::class, false) || CustomFieldBehavior::$fieldHandles !== []) {
            return;
        }

        $loadedBy = $this->customFieldBehaviorLoadedBy ?? 'A data provider';

        throw new ModuleException(
            $this,
            "$loadedBy built an element while Codeception loaded the tests, before Craft was installed. " .
            'That leaves CustomFieldBehavior without field handles, which breaks `--env fast` runs. ' .
            'Return a closure from the provider instead (`fn() => new Entry([...])`) and call it in the test.',
        );
    }

    /**
     * @throws ModuleException
     */
    private function failUnlessTestDatabase(): void
    {
        $db = Craft::$app->getDb();
        $database = (string)$db->createCommand($db->getIsMysql() ? 'SELECT DATABASE()' : 'SELECT current_database()')
            ->queryScalar();

        if (str_contains(strtolower($database), 'test')) {
            return;
        }

        throw new ModuleException(
            $this,
            "The tests are connected to the `$database` database, and a full run drops every table in it. " .
            'Point them at a database whose name contains "test": set CRAFT_TEST_DB_DATABASE, or ' .
            'CRAFT_TEST_DB_DSN if CRAFT_DB_DSN is set. A db.php in config/ applies to tests too, ' .
            'so a project that has one needs its own tests/_craft/config/db.php.',
        );
    }

    private function recordCustomFieldBehaviorLoad(string $class): void
    {
        if ($class !== CustomFieldBehavior::class) {
            return;
        }

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $frameClass = $frame['class'] ?? '';

            if (preg_match('/(Test|Cest)$/', $frameClass)) {
                $this->customFieldBehaviorLoadedBy = "$frameClass::{$frame['function']}()";
                return;
            }
        }
    }

    private function reuseFixtures(): bool
    {
        // The per-test transaction is what undoes each test's changes to the fixtures
        return ($this->config['reuseFixtures'] ?? true)
            && $this->config['cleanup']
            && $this->config['transaction'];
    }

    /**
     * The test's `_fixtures()` definition, in the form it's compared in.
     *
     * A bare class name is shorthand for `['class' => ...]`, so
     * `'users' => UserFixture::class` and `'users' => ['class' => UserFixture::class]`
     * count as the same set. This only changes the comparison: the parent still
     * loads `_fixtures()` as written.
     *
     * @return array<array-key, mixed>|null
     */
    private function declaredFixtures(TestInterface $test): ?array
    {
        $instance = match (true) {
            $test instanceof Cest => $test->getTestInstance(),
            $test instanceof TestCaseWrapper => $test->getTestCase(),
            default => $test,
        };
        $method = $this->config['fixturesMethod'];

        if (!method_exists($instance, $method)) {
            return null;
        }

        // Compared with ===, so a definition holding closures or objects never matches
        return Collection::make($instance->$method())
            ->map(fn(mixed $fixture) => is_string($fixture) ? ['class' => $fixture] : $fixture)
            ->all() ?: null;
    }

    /**
     * Whether the forced transaction is still open, so rolling it back undoes
     * everything the test did.
     *
     * A statement like TRUNCATE commits it implicitly: Yii still thinks it's
     * open, but MySQL doesn't. And if the test reconnects, the transaction
     * forcer doesn't start a new one.
     */
    private function rollbackRestoresFixtures(): bool
    {
        $db = Craft::$app?->getDb();

        return $db?->getTransaction() !== null && $db->pdo->inTransaction();
    }

    private function unloadStaleStores(): void
    {
        if ($this->staleStores === []) {
            return;
        }

        // The transaction forcer only starts a transaction on a connection that
        // opens after it, so close what the unload opens
        $watcher = new ConnectionWatcher();
        $watcher->start();

        try {
            foreach ($this->staleStores as $store) {
                $store->unloadFixtures();
            }
        } finally {
            $this->staleStores = [];
            $watcher->stop();
            $watcher->closeAll();
        }
    }

    private function unloadRemainingFixtures(): void
    {
        $stores = [...$this->staleStores, ...$this->loadedFixtures];
        $this->staleStores = [];
        $this->loadedFixtures = [];
        $this->sharedFixtures = null;

        if ($stores === []) {
            return;
        }

        // The last test's app was reset in _after()
        $this->recreateClient();

        if (!$this->client instanceof CraftConnector) {
            return;
        }

        $this->client->startApp();

        try {
            foreach ($stores as $store) {
                $store->unloadFixtures();
            }
        } finally {
            $this->client->resetApplication();
        }
    }
}
