<?php

declare(strict_types=1);

namespace tests\unit;

use Codeception\Attribute\DataProvider;
use Codeception\Test\Unit;
use Craft;
use craft\web\View;
use UnitTester;

/**
 * Renders the components in templates/_components with given props, without a request.
 */
class ComponentsTest extends Unit
{
    protected UnitTester $tester;

    /**
     * @param array{props: array<string, mixed>, expected: string} $data
     */
    #[DataProvider('buttonProvider')]
    public function testButton(array $data): void
    {
        $this->assertSame($data['expected'], $this->renderComponent('button', 'Button', $data['props']));
    }

    /**
     * @return array<string, array{array{props: array<string, mixed>, expected: string}}>
     */
    public static function buttonProvider(): array
    {
        return [
            'Defaults to a contained button' => [[
                'props' => ['text' => 'Save'],
                'expected' => '<button type="button" class="btn-contained">Save</button>',
            ]],
            'A link when given an href' => [[
                'props' => ['text' => 'About', 'href' => '/about', 'variant' => 'outlined', 'size' => 'sm'],
                'expected' => '<a class="btn-outlined btn-sm" href="/about">About</a>',
            ]],
            'Opens a new tab safely' => [[
                'props' => ['text' => 'Docs', 'href' => 'https://example.com', 'newTab' => true],
                'expected' => '<a class="btn-contained" href="https://example.com" rel="noopener" target="_blank">Docs</a>',
            ]],
            'A disabled link is a disabled button' => [[
                'props' => ['text' => 'Soon', 'href' => '/soon', 'disabled' => true],
                'expected' => '<button type="button" class="btn-contained" disabled>Soon</button>',
            ]],
        ];
    }

    /**
     * Renders a component's macro, with whitespace between tags removed so the expected HTML can
     * be written on one line.
     *
     * @param array<string, mixed> $props
     */
    private function renderComponent(string $component, string $macro, array $props): string
    {
        $html = Craft::$app->getView()->renderString(
            "{% from '_components/$component' import $macro %}{{ $macro(props) }}",
            ['props' => $props],
            View::TEMPLATE_MODE_SITE,
        );

        return trim(preg_replace(['/>\s+/', '/\s+</'], ['>', '<'], $html) ?? '');
    }
}
