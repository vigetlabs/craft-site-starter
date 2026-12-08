<?php

declare(strict_types=1);

namespace tests\functional;

use Craft;
use craft\elements\Entry;
use FunctionalTester;

/**
 * The site's own pages render. Functional tests render the site's templates and routes.
 *
 * Codeception keeps one app for all the requests in a test, and the app remembers the element its
 * first request matched. So each test loads one page.
 */
class PagesCest
{
    public function homePageRenders(FunctionalTester $I): void
    {
        $I->amOnPage('/');

        $I->seeResponseCodeIs(200);
        $I->seeElement('main#content');
    }

    public function homePageRendersItsBlocks(FunctionalTester $I): void
    {
        // The per-test transaction rolls this save back
        $home = $this->_single('home');
        $home->setFieldValue('pageBlocks', [
            'new1' => [
                'type' => 'richText',
                'fields' => ['richText' => '<p>Rendered from a block</p>'],
            ],
        ]);
        $I->assertTrue(Craft::$app->getElements()->saveElement($home), implode(' ', $home->getFirstErrors()));

        $I->amOnPage('/');

        $I->see('Rendered from a block', 'main .rich-text');
    }

    public function llmsTxtServesTheAiSettingsContent(FunctionalTester $I): void
    {
        $aiSettings = $this->_single('aiSettings');
        $aiSettings->setFieldValue('llmsTxtContent', '# Example site');
        $I->assertTrue(Craft::$app->getElements()->saveElement($aiSettings));

        $I->amOnPage('/llms.txt');

        $I->seeResponseCodeIs(200);
        // Plain text, with no layout around it
        $I->assertSame('# Example site', $I->grabPageSource());
    }

    public function llmsTxtIsNotFoundWithoutContent(FunctionalTester $I): void
    {
        $I->seePageNotFound('/llms.txt');
    }

    public function unknownPageIsNotFound(FunctionalTester $I): void
    {
        $I->seePageNotFound('/no-such-page');
    }

    private function _single(string $section): Entry
    {
        $entry = Entry::find()->section($section)->status(null)->one();

        if (!$entry instanceof Entry) {
            throw new \RuntimeException("Project config should have created the $section single.");
        }

        return $entry;
    }
}
