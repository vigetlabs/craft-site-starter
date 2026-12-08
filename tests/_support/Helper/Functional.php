<?php

declare(strict_types=1);

namespace Helper;

use Codeception\Module;
use Codeception\TestInterface;
use craft\web\Application;
use Twig\Error\RuntimeError as TwigRuntimeError;
use yii\base\Event;
use yii\web\HttpException;

/**
 * Actions for functional tests. Every public method here is available on `$I`.
 */
class Functional extends Module
{
    use MocksServices;

    /**
     * $_SERVER as the suite's first test boots Craft with.
     *
     * @var array<string, mixed>
     */
    private array $serverAtSuiteStart = [];

    public function _beforeSuite($settings = []): void
    {
        $this->serverAtSuiteStart = $_SERVER;

        parent::_beforeSuite($settings);
    }

    /**
     * Boots the next test's app the way the first test's was, not from this test's last request.
     *
     * Every request replaces $_SERVER, and the Yii2 module resets the other request globals after
     * a test but not $_SERVER. The next test boots Craft before its first request, so a test that
     * ended on a control panel URL made Craft treat that boot as a CP request, and modules that
     * register CP-only handlers in init() kept them on for the next test.
     */
    public function _after(TestInterface $test): void
    {
        $_SERVER = $this->serverAtSuiteStart;

        $this->forgetMockedServices();

        parent::_after($test);
    }

    /**
     * Calls `$callback` before every request for the rest of the test, once the test connector has
     * built the request's modules and plugins.
     *
     * Use it for request state that isn't a service, e.g. a header. For a service, use
     * `mockService()`.
     */
    public function beforeEachRequest(callable $callback): void
    {
        // The connector calls Event::offAll() after each test, so this needs no cleanup
        Event::on(Application::class, Application::EVENT_BEFORE_REQUEST, $callback);
    }

    /**
     * Status code of the last response, for helpers that branch on it rather than assert it.
     * `$I->seeResponseCodeIs()` can only assert.
     *
     * @see \Codeception\Lib\InnerBrowser::_getResponseStatusCode()
     */
    public function grabResponseCode(): int
    {
        return $this->craft()->_getResponseStatusCode();
    }

    /**
     * Posts to a page or controller action, e.g. `$I->postPage('/actions/users/login', [...])`.
     *
     * @param array<string, mixed> $params
     */
    public function postPage(string $page, array $params = []): void
    {
        $this->craft()->_loadPage('POST', $page, $params);
    }

    /**
     * Loads a page and sees a 404, whether a route or a template's `{% exit 404 %}` gave it.
     */
    public function seePageNotFound(string $page): void
    {
        $this->seeHttpError(404, $page);
    }

    /**
     * Loads a page and sees an HTTP error, whether a controller or a template gave it, e.g.
     * `{% exit 404 %}` or `{% requirePermission %}`'s 403.
     *
     * Twig wraps an error thrown in a template, and Craft's error handler unwraps it to respond with
     * its status code. Codeception only passes HttpExceptions to the error handler and rethrows the
     * rest, so `$I->amOnPage()` throws instead of responding.
     */
    public function seeHttpError(int $statusCode, string $page): void
    {
        $craft = $this->craft();

        try {
            $craft->amOnPage($page);
        } catch (TwigRuntimeError $e) {
            $error = $e->getPrevious();
            $this->assertInstanceOf(HttpException::class, $error, $e->getMessage());
            $this->assertSame($statusCode, $error->statusCode);

            return;
        }

        $craft->seeResponseCodeIs($statusCode);
    }

    private function craft(): CraftWithFixtureReuse
    {
        /** @var CraftWithFixtureReuse */
        return $this->getModule('\\' . CraftWithFixtureReuse::class);
    }
}
