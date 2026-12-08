<?php

declare(strict_types=1);

namespace tests\functional;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Craft;
use craft\elements\User;
use FunctionalTester;
use tests\fixtures\UsersFixture;

/**
 * Every Parts Kit example renders, so a component that breaks fails here.
 *
 * The examples are found from templates/parts-kit/, so a new one is tested without adding it here.
 */
class PartsKitCest
{
    private const PAGE = '/parts-kit/button/default';

    /**
     * Every test in this class declares the same fixtures, so they load once and each test's
     * transaction rolls back its changes (see CraftWithFixtureReuse).
     */
    public function _fixtures(): array
    {
        return [
            'users' => UsersFixture::class,
        ];
    }

    public function guestsCantSeeThePartsKit(FunctionalTester $I): void
    {
        $I->seeHttpError(403, self::PAGE);
    }

    public function usersNeedThePartsKitPermission(FunctionalTester $I): void
    {
        $I->amLoggedInAs($this->_userId($I, UsersFixture::AUTHOR));

        $I->seeHttpError(403, self::PAGE);
    }

    public function usersWithThePartsKitPermissionCanSeeIt(FunctionalTester $I): void
    {
        $editorId = $this->_userId($I, UsersFixture::EDITOR);
        Craft::$app->getUserPermissions()->saveUserPermissions($editorId, ['parts-kit:view']);
        $I->amLoggedInAs($editorId);

        $I->amOnPage(self::PAGE);

        $I->seeResponseCodeIs(200);
    }

    #[DataProvider('examplesProvider')]
    public function exampleRenders(FunctionalTester $I, Example $example): void
    {
        $I->amLoggedInAs(User::find()->admin()->one());

        $I->amOnPage("/parts-kit/{$example['example']}");

        $I->seeResponseCodeIs(200);
        // The Parts Kit renders the example's template into the body
        $I->seeElement('body *');
    }

    /**
     * A user from UsersFixture, by its key in tests/fixtures/data/users.php.
     *
     * Fixtures that an earlier test loaded hold that test's elements, so use the ID.
     */
    private function _userId(FunctionalTester $I, string $key): int
    {
        /** @var UsersFixture $users */
        $users = $I->grabFixture('users');

        return (int)$users->getElement($key)?->id;
    }

    /**
     * @return array<string, array{example: string}>
     */
    protected function examplesProvider(): array
    {
        $dir = CRAFT_TEMPLATES_PATH . '/parts-kit';
        $examples = [];

        foreach (glob("$dir/*/*.twig") ?: [] as $file) {
            $example = substr($file, strlen($dir) + 1, -strlen('.twig'));
            $examples[$example] = ['example' => $example];
        }

        ksort($examples);

        return $examples;
    }
}
