# Automated Testing

The project has two kinds of tests:

- **PHP and Twig**: [Codeception](https://codeception.com/docs/Introduction) with Craft's own test module, `craft\test\Craft`. Its tests are in `tests/`.
- **JavaScript**: [Vitest](https://vitest.dev) in [jsdom](https://github.com/jsdom/jsdom). Its tests sit next to the code they test, as `src/**/*.test.js`.

[CI](../.github/workflows/ci.yml) runs both on every pull request, along with PHPStan, ECS, ESLint and Prettier.

## Running the tests

```sh
ddev codecept run                                              # both PHP suites, after reinstalling the test database
ddev codecept run unit --env fast                              # one suite, on the test database as the last full run left it
ddev codecept run functional PagesCest --env fast              # one class
ddev codecept run functional PagesCest:homePageRenders --env fast  # one test
ddev npm test                                                  # Vitest
ddev npm run test:watch                                        # Vitest, again on every change
```

A full run drops every table in the test database and installs Craft from `config/project`, which takes a few seconds per suite. `--env fast` skips that. Run without it after you change project config or add a migration, or when fixtures fail with errors such as `Setting unknown property: CustomFieldBehavior::…`.

`-d` (`--debug`) prints each step, the requests and their responses, and which fixtures loaded.

## How the PHP tests run

### The test database

Tests use their own database, `test`, which DDEV's `post-start` hook creates. `tests/_bootstrap.php` points Craft's `CRAFT_DB_*` variables at it: DDEV sets them for the site's own database, and they override config files.

Before every suite, the tests stop unless the database's name contains "test". To use another database, set `CRAFT_TEST_DB_DATABASE`, or `CRAFT_TEST_DB_DSN` if `CRAFT_DB_DSN` is set. A project with a `config/db.php` needs its own `tests/_craft/config/db.php`, since tests read the site's config files (see below).

Each full run installs Craft with Craft's test admin, `support@craftcms.com`, and runs the content migrations in `migrations/`. Every test runs inside a database transaction that's rolled back after it, so a test can save elements without cleaning up.

### Config, templates and routes

Tests run with the site's own config. `tests/_craft/config/` holds only what tests change, and Craft reads every other config file from `config/`:

| File in `tests/_craft/config/` | Why                                                                                                                                          |
| ------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------- |
| `general.php`                  | The site's, with dev mode on, a security key (tests don't load `.env`) and CSRF protection off, so tests can post to actions                 |
| `app.php`                      | The site's modules, without its other components. The data cache lasts one test, and the DB schema cache is on (Craft turns it off in tests) |
| `routes.php`                   | Loads `config/routes.php`. Craft reads it from the config folder directly, so it doesn't fall back                                           |
| `vite.php`                     | No dev server, and an empty manifest, so templates render without built assets. Asset tags render nothing                                    |
| `test.php`                     | Builds the app. It installs the config service that falls back to `config/`                                                                  |

Never point tests at `config/`: Craft's test module deletes `config/project` in the folder it's given before and after every suite.

Both suites render the site's own templates and translations, and functional tests use its routes. `PRIMARY_SITE_URL` is pinned to `https://site.test` in `tests/_bootstrap.php`, so URLs in assertions are the same on every machine.

### The suites

| Suite        | For                                                                               | Folder              |
| ------------ | --------------------------------------------------------------------------------- | ------------------- |
| `unit`       | Services, helpers, behaviors and Twig components, with no HTTP request            | `tests/unit/`       |
| `functional` | Requests to pages and controller actions, which Craft handles in the test process | `tests/functional/` |

The starter's tests are examples to copy:

- `functional/PagesCest.php`: the home page renders, renders its blocks, and `llms.txt` responds or 404s
- `functional/PartsKitCest.php`: every Parts Kit example renders, and only users with the Parts Kit permission see it. It loads a fixture
- `unit/ComponentsTest.php`: the `Button` component renders the right HTML for its props
- `functional/MockServiceCest.php`: tests for the `mockService()` helper, which also show how to use it

## Writing PHP tests

### Fixtures

Fixtures go in `tests/fixtures/` (namespace `tests\fixtures`), with their data in `tests/fixtures/data/`. Craft has fixture classes for entries, users, assets and more in `craft\test\fixtures\elements`.

Declare them in the class's `_fixtures()`, not with `haveFixtures()` in `_before()` or a test:

```php
public function _fixtures(): array
{
    return [
        'users' => UsersFixture::class,
    ];
}
```

Then consecutive tests that declare the same set share one load, and each test's rollback undoes its changes (see `tests/_support/Helper/CraftWithFixtureReuse.php`). Set `reuseFixtures: false` in `codeception.yml` to reload them for every test, e.g. to check whether reuse causes a failure.

A fixture's elements may come from an earlier test's app, so use their IDs:

```php
$editorId = $I->grabFixture('users')->getElement(UsersFixture::EDITOR)->id;
```

### Data providers

Use Codeception's attribute, `#[\Codeception\Attribute\DataProvider('casesProvider')]`. PHPUnit's attribute doesn't work in Codeception tests.

- **Unit tests:** wrap each case twice, `'Case name' => [['expected' => ..., 'props' => ...]]`. The test gets the inner array as its one argument.
- **Functional tests:** wrap each case once, `'Case name' => ['expected' => ..., 'url' => ...]`, and read it from the `Example` argument. Make the provider `protected`, since Codeception runs every public method of a Cest as a test.

Never build an element in a provider. Codeception calls providers before Craft is installed, and an element built then breaks `--env fast` runs, so the suite stops and names the provider. Return a closure, `'entry' => fn() => new Entry([...])`, and call it in the test.

### Mocking a service

Use `mockService()`, not `Module::getInstance()->set()`. The test connector builds new modules and plugins for every request, so a plain `set()` is lost by the next request. `mockService()` sets the service again before each one, and fails if the module has no such service or the mock isn't the service's class.

```php
// Unit test
$this->tester->mockService(MyModule::class, 'stock', $this->make(Stock::class, [
    'getLevel' => fn() => 5,
]));

// Functional test
$I->mockService(MyModule::class, 'stock', Stub::make(Stock::class, [
    'getLevel' => fn() => 5,
]));
```

Pass a closure that returns the mock to build it the first time each request uses it, e.g. when it needs the request's site. For request state that isn't a service, use `$I->beforeEachRequest(fn() => ...)`.

### Functional tests

- **One page per test.** Codeception keeps one app for every request in a test, and the app remembers the element its first request matched.
- **Twig's strict variables are on**, so a template throws on data the test doesn't give it.
- **Errors that a template throws aren't responses.** A template's `{% exit 404 %}` or `{% requirePermission %}` throws instead of responding. Use `$I->seePageNotFound($url)` or `$I->seeHttpError(403, $url)`.
- **Log in** with `$I->amLoggedInAs($userOrId)`. `User::find()->admin()->one()` is Craft's test admin.
- **Post to actions** with `$I->postPage('/actions/module/controller/action', $data)`. The page has other forms, so give `submitForm()` the form's own selector.

### Assertions

- Assert a whole array with one `assertSame()`, not one assertion per key. The diff shows the wrong key, and it fails on a missing or an extra one. If the order isn't fixed, key both sides first: `->keyBy('id')->sortKeys()->all()`.
- To fix the time, wrap `DateTimeHelper::pause($now)` in `try`/`finally` with `DateTimeHelper::resume()`.

## Writing JavaScript tests

Put a test next to its code, as `name.test.js`. `src/js/alpine/nav.test.js` mounts an Alpine component on markup copied from its template and drives it with clicks and key presses.

jsdom doesn't lay out or show the page, so anything that depends on layout or visibility needs a browser instead. For example, Alpine's `.outside` modifier ignores elements with no size, and jsdom won't focus an element until `x-show` has revealed it.

## Speed

What keeps the PHP suites fast:

- `--env fast` skips reinstalling the test database
- Fixtures stay loaded while tests declare the same set
- The DB schema cache is on. Craft turns it off whenever `YII_DEBUG` is set, which the test setup always does. It lives in `tests/_craft/storage/runtime/schema-cache`, and a full run refreshes it. If you change the test database's tables some other way, e.g. by hand with `ddev mysql`, delete that folder.
- CI turns Xdebug off (`coverage: none`). GitHub's runner image loads it, and it makes the PHP tests about 1.5 times slower

As a suite grows:

- Group unit tests in subfolders of `tests/unit/`, e.g. by module, and run a folder: `ddev codecept run unit search --env fast`.
- Split a slow suite across CI jobs with a matrix and `vendor/bin/codecept run unit --shard 1/2`.

## PhpStorm

Use DDEV as the CLI interpreter (the DDEV Integration plugin sets it up), add a Codeception configuration with `vendor/bin/codecept`, and add `--env fast` to the run configuration's test runner options. PhpStorm can then run a test, a class or a suite from the gutter.
