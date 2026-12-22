<?php

declare(strict_types=1);

namespace Helper;

use Closure;
use Codeception\Exception\ModuleException;
use craft\web\Application;
use ReflectionMethod;
use ReflectionNamedType;
use Yii;
use yii\base\Event;
use yii\base\Module as YiiModule;

/**
 * Adds `mockService()` to the Unit and Functional helpers. Each calls `forgetMockedServices()` in
 * `_after()`.
 */
trait MocksServices
{
    /**
     * The class each service mocked in this test must be, keyed by module class and service ID. It's
     * found on the first call for a service, because after that the module's definition is the mock.
     *
     * @var array<string, class-string|null>
     */
    private array $mockedServiceClasses = [];

    /**
     * Swaps a module's or plugin's service for the rest of the test: in the test itself, and in every
     * request a functional test makes.
     *
     * ```php
     * // Unit test
     * $this->tester->mockService(\modules\inventory\Module::class, 'stock', $this->make(Stock::class, [
     *     'getLevel' => fn() => 5,
     * ]));
     *
     * // Functional test
     * $I->mockService(\modules\inventory\Module::class, 'stock', Stub::make(Stock::class, [
     *     'getLevel' => fn() => 5,
     * ]));
     * ```
     *
     * `Module::getInstance()->set()` on its own lasts only until the next request, because the test
     * connector builds new modules and plugins for each one (`CraftConnector::resetRequest()`). This
     * sets the service now, and again before every request.
     *
     * - **An object** is the service everywhere, so the test can check what a request did to it.
     * - **A closure** builds the service the first time it's used, as the app does: in a functional
     *   test, once in each request. Use one when the service needs the request, e.g. its current site,
     *   or when each request should start with a fresh one. Yii's container fills in its parameters,
     *   as for a module's own definitions.
     *
     * Calling it again for the same service replaces the mock. There's nothing to put back in
     * `_after()`: Codeception builds a new app, with new modules and plugins, for every test.
     *
     * So that a renamed or replaced service fails the test rather than going unmocked, every call
     * fails unless the module has a service with that ID and the mock is the service's class. A
     * closure's mock is checked when it's built.
     *
     * Event handlers that a module registers in `init()` keep the real service, e.g. a module's
     * `$this->getNotifications()->handleEntrySave(...)`. Mock what the handler calls instead.
     *
     * @param class-string<YiiModule> $module The module or plugin class, e.g. `Seomatic::class`
     * @param string $id The service's ID, e.g. `stock` for `getStock()`
     * @param object $service The mock, or a closure that returns it
     * @throws ModuleException if the module isn't loaded, it has no such service, or the mock isn't one
     */
    public function mockService(string $module, string $id, object $service): void
    {
        $mock = self::checkedMock($service, $this->mockedServiceClass($module, $id), "$module's '$id' service");

        $swap = static function() use ($module, $id, $mock): void {
            self::loadedModule($module)->set($id, $mock);
        };

        $swap();

        // Unit tests make no requests. The connector calls Event::offAll() after each test, so this
        // needs no cleanup
        Event::on(Application::class, Application::EVENT_BEFORE_REQUEST, $swap);
    }

    private function forgetMockedServices(): void
    {
        $this->mockedServiceClasses = [];
    }

    /**
     * @template T of YiiModule
     * @param class-string<T> $class
     * @return T
     * @throws ModuleException
     */
    private static function loadedModule(string $class): YiiModule
    {
        return $class::getInstance() ?? throw new ModuleException(
            self::class,
            "$class isn't loaded, so its services can't be mocked. Is it a plugin that's disabled in tests?",
        );
    }

    /**
     * The mock, once it's checked against the service's class. A closure is wrapped so that what it
     * builds is checked.
     *
     * @param class-string|null $class
     * @throws ModuleException
     */
    private static function checkedMock(object $mock, ?string $class, string $service): object
    {
        if ($class === null) {
            return $mock;
        }

        $check = static function(object $built) use ($class, $service): object {
            if (!$built instanceof $class) {
                throw new ModuleException(self::class, sprintf(
                    'The mock for %s must be a %s, not a %s.',
                    $service,
                    $class,
                    get_debug_type($built),
                ));
            }

            return $built;
        };

        return $mock instanceof Closure ? static fn() => $check(Yii::$container->invoke($mock)) : $check($mock);
    }

    /**
     * The class a mock of the service must be. The first call in a test finds it, and later calls
     * reuse it.
     *
     * @param class-string<YiiModule> $module
     * @return class-string|null
     * @throws ModuleException if the module isn't loaded or has no such service
     */
    private function mockedServiceClass(string $module, string $id): ?string
    {
        return $this->mockedServiceClasses["$module:$id"] ??= self::serviceClass(self::loadedModule($module), $id);
    }

    /**
     * The class the module builds the service from: the one its definition names, or else the one
     * its getter returns (e.g. `getStock(): Stock`). Null when neither says.
     *
     * @return class-string|null
     * @throws ModuleException if the module has no such service
     */
    private static function serviceClass(YiiModule $module, string $id): ?string
    {
        if (!$module->has($id)) {
            $ids = array_keys($module->getComponents());
            sort($ids);

            throw new ModuleException(
                self::class,
                sprintf("%s has no '%s' service. Its services are: %s.", $module::class, $id, implode(', ', $ids)),
            );
        }

        $definition = $module->getComponents()[$id];

        $class = match (true) {
            is_string($definition) => $definition,
            is_array($definition) => $definition['class'] ?? $definition['__class'] ?? null,
            default => null, // A closure or an object
        };

        if ($class !== null) {
            return $class;
        }

        $getter = 'get' . ucfirst($id);
        $type = method_exists($module, $getter) ? (new ReflectionMethod($module, $getter))->getReturnType() : null;

        return $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
    }
}
