<?php

declare(strict_types=1);

namespace tests\functional;

use Closure;
use Codeception\Exception\ModuleException;
use Codeception\Stub;
use FunctionalTester;
use stdClass;
use viget\partskit\Plugin as PartsKit;
use viget\partskit\services\Navigation;

/**
 * `$I->mockService()` and `$I->beforeEachRequest()`, tested on a plugin the starter ships with: the
 * Parts Kit's config action returns what its `navigation` service builds.
 *
 * @see \Helper\MocksServices::mockService()
 */
class MockServiceCest
{
    private const CONFIG_ACTION = '/actions/parts-kit/api/config';

    public function theMockIsUsedInEveryRequest(FunctionalTester $I): void
    {
        $I->mockService(PartsKit::class, 'navigation', Stub::make(Navigation::class, [
            'getNav' => fn() => [['title' => 'Mocked']],
        ]));

        $I->assertSame([['title' => 'Mocked']], PartsKit::getInstance()->getNavigation()->getNav());

        foreach ([1, 2] as $request) {
            $I->amOnPage(self::CONFIG_ACTION);
            $I->assertSame([['title' => 'Mocked']], $this->_nav($I), "Request $request");
        }
    }

    public function theMockEndsWithTheTest(FunctionalTester $I): void
    {
        $I->amOnPage(self::CONFIG_ACTION);

        $I->assertNotSame([['title' => 'Mocked']], $this->_nav($I));
    }

    public function aClosureBuildsTheMockOnceForEachRequest(FunctionalTester $I): void
    {
        $built = 0;
        $I->mockService(PartsKit::class, 'navigation', function() use (&$built): Navigation {
            $built++;

            return Stub::make(Navigation::class, ['getNav' => fn() => []]);
        });

        $I->amOnPage(self::CONFIG_ACTION);
        $I->amOnPage(self::CONFIG_ACTION);

        $I->assertSame(2, $built);
    }

    public function aServiceThatDoesntExistCantBeMocked(FunctionalTester $I): void
    {
        $error = $this->_grabError(fn() => $I->mockService(PartsKit::class, 'nav', new stdClass()));

        $I->assertStringContainsString("has no 'nav' service. Its services are: ", $error);
        $I->assertStringContainsString('navigation', $error);
    }

    public function aMockOfAnotherClassIsRejected(FunctionalTester $I): void
    {
        $error = $this->_grabError(fn() => $I->mockService(PartsKit::class, 'navigation', new stdClass()));

        $I->assertStringContainsString('must be a ' . Navigation::class . ', not a stdClass', $error);
    }

    public function beforeEachRequestRunsBeforeEveryRequest(FunctionalTester $I): void
    {
        $calls = 0;
        $I->beforeEachRequest(function() use (&$calls): void {
            $calls++;
        });

        $I->amOnPage(self::CONFIG_ACTION);
        $I->amOnPage(self::CONFIG_ACTION);

        $I->assertSame(2, $calls);
    }

    /**
     * @return array<mixed>
     */
    private function _nav(FunctionalTester $I): array
    {
        return json_decode($I->grabPageSource(), true, flags: JSON_THROW_ON_ERROR)['nav'];
    }

    private function _grabError(Closure $mock): string
    {
        try {
            $mock();
        } catch (ModuleException $e) {
            return $e->getMessage();
        }

        return 'No error';
    }
}
