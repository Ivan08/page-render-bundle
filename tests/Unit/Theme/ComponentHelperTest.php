<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Theme;

use PageRender\Action\Icon;
use PageRender\Exception\LogicException;
use PageRender\Twig\ComponentHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class ComponentHelperTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string, mixed, bool, ?string}>
     */
    public static function rels(): iterable
    {
        // [target, url, attr rel, noreferrer, expected]
        yield 'no target' => [null, 'https://example.com/', null, true, null];
        yield 'empty target' => ['', 'https://example.com/', null, true, null];
        yield '_self' => ['_self', 'https://example.com/', null, true, null];
        yield '_parent' => ['_parent', '//example.com/', null, true, null];
        yield '_top, any case' => ['_TOP', 'https://example.com/', null, true, null];
        yield '_blank, relative' => ['_blank', '/items', null, true, 'noopener noreferrer'];
        yield '_blank, any case' => ['_Blank', '/items', null, true, 'noopener noreferrer'];
        yield 'named, relative: window stays reusable' => ['preview', '/items/1', null, true, null];
        yield 'named, query only' => ['preview', '?page=2', null, true, null];
        yield 'named, absolute' => ['site_preview', 'https://user-site.example/', null, true, 'noopener noreferrer'];
        yield 'named, absolute, upper-case scheme' => ['site_preview', 'HTTP://user-site.example/', null, true, 'noopener noreferrer'];
        yield 'named, protocol-relative' => ['site_preview', '//user-site.example/', null, true, 'noopener noreferrer'];
        yield 'named, backslashes count as slashes' => ['site_preview', '/\\user-site.example/', null, true, 'noopener noreferrer'];
        yield 'named, tab inside the slashes' => ['site_preview', "/\t/user-site.example/", null, true, 'noopener noreferrer'];
        yield 'named, leading space' => ['site_preview', ' https://user-site.example/', null, true, 'noopener noreferrer'];
        yield 'named, mailto' => ['site_preview', 'mailto:a@example.com', null, true, 'noopener noreferrer'];
        yield 'form: noopener only' => ['site_preview', 'https://user-site.example/', null, false, 'noopener'];
        yield 'form, _blank' => ['_blank', '/items', null, false, 'noopener'];
        yield 'app rel kept without target' => [null, '/items', 'nofollow', true, 'nofollow'];
        yield 'app rel merged' => ['_blank', '/items', 'nofollow  external', true, 'nofollow external noopener noreferrer'];
        yield 'app rel deduplicated' => ['_blank', '/items', 'NoOpener', true, 'noopener noreferrer'];
        yield 'opener opts out' => ['_blank', 'https://user-site.example/', 'opener', true, 'opener'];
        yield 'non-string rel ignored' => ['_blank', '/items', true, true, 'noopener noreferrer'];
        yield 'null url' => ['preview', null, null, true, null];
    }

    #[DataProvider('rels')]
    public function testLinkRel(?string $target, ?string $url, mixed $rel, bool $noreferrer, ?string $expected): void
    {
        self::assertSame($expected, ComponentHelper::linkRel($target, $url, $rel, $noreferrer));
    }

    public function testIconTemplateFindsApplicationIcons(): void
    {
        $twig = $this->twig(debug: true);

        self::assertSame('@PageRender/icons/app-star.svg.twig', ComponentHelper::iconTemplate($twig, 'app-star'));
        self::assertNull(ComponentHelper::iconTemplate($twig, null));
        self::assertNull(ComponentHelper::iconTemplate($twig, ''));
    }

    public function testIconTemplateIsNullForUnknownIconsWithoutDebug(): void
    {
        $twig = $this->twig(debug: false);

        self::assertNull(ComponentHelper::iconTemplate($twig, 'history'));
        self::assertNull(ComponentHelper::iconTemplate($twig, '../../etc/passwd'), 'Invalid names never reach the loader.');
        self::assertNull(ComponentHelper::iconTemplate($twig, ['x']));
    }

    public function testUnknownIconThrowsInDebugModeWithTheBuiltInNamesAndTheOverridePath(): void
    {
        try {
            ComponentHelper::iconTemplate($this->twig(debug: true), 'history');
            self::fail('An unknown icon must throw in debug mode.');
        } catch (LogicException $e) {
            self::assertStringContainsString('Unknown icon "history"', $e->getMessage());
            self::assertStringContainsString('templates/bundles/PageRenderBundle/icons/history.svg.twig', $e->getMessage());
            foreach (Icon::cases() as $icon) {
                self::assertStringContainsString($icon->value, $e->getMessage());
            }
        }
    }

    public function testInvalidIconNameThrowsInDebugMode(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Invalid icon name "../x"');

        ComponentHelper::iconTemplate($this->twig(debug: true), '../x');
    }

    public function testIconNameWithTrailingNewlineIsInvalid(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Invalid icon name');

        ComponentHelper::iconTemplate($this->twig(debug: true), "plus\n");
    }

    private function twig(bool $debug): Environment
    {
        return new Environment(new ArrayLoader(['@PageRender/icons/app-star.svg.twig' => '<svg class="{{ class }}"></svg>']), ['debug' => $debug]);
    }
}
