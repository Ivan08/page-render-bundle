<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Action\Icon;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use PageRender\Twig\ComponentHelper;
use PageRender\Twig\PageRenderExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;

/**
 * @PageRender/components/icons.html.twig and the icon templates (@PageRender/icons/<name>.svg.twig) in a plain Twig
 * environment with only PageRenderExtension (no runtimes). The built-in icons are the Heroicons of templates/icons/.
 */
#[PinnedTheme(Theme::TailAdmin)]
final class IconsTest extends TestCase
{
    private const string MACRO = "{% import '@PageRender/components/icons.html.twig' as icons %}{{ icons.icon(name, class, label) }}";

    /** Application icons: a new name and a replaced built-in icon, both using the variables of the icon contract. */
    private const array APP_ICONS = [
        '@PageRender/icons/app-star.svg.twig' => '<svg{{ page_render_attrs(attrs) }} viewBox="0 0 20 20"><path d="M0 0"/></svg>',
        '@PageRender/icons/app-class.svg.twig' => '<svg class="{{ class }} app-class" data-name="{{ name }}"></svg>',
    ];

    public function testBuiltInIconsAreTheCasesOfTheIconEnum(): void
    {
        $files = array_map(static fn (string $file): string => basename($file, '.svg.twig'), glob(Theme::baseTemplatesDir().'/icons/*.svg.twig') ?: []);
        sort($files);
        $cases = array_map(static fn (Icon $icon): string => $icon->value, Icon::cases());
        sort($cases);

        self::assertSame($cases, $files, 'templates/icons/ holds one template per case of PageRender\Action\Icon.');
    }

    public function testEveryBuiltInIconRendersADecorativeSvg(): void
    {
        $twig = $this->twig(debug: true);

        foreach (Icon::cases() as $icon) {
            foreach ([$icon, $icon->value] as $name) {
                $html = $this->render($twig, $name, 'size-4');
                self::assertStringStartsWith('<svg class="size-4" data-icon="'.$icon->value.'" aria-hidden="true" focusable="false" ', $html, $icon->value);
                self::assertStringEndsWith('</svg>', $html, $icon->value);
                $svg = $this->svg($html);
                self::assertSame('0 0 24 24', $svg->attr('viewBox'), $icon->value);
                self::assertSame('currentColor', $svg->attr('stroke'), $icon->value);
                self::assertGreaterThan(0, $svg->filter('path')->count(), $icon->value);
            }
        }
    }

    public function testIconWithoutAClassGetsTheDefaultClassOfTheTheme(): void
    {
        self::assertStringStartsWith('<svg class="size-5" data-icon="plus"', $this->render($this->twig(debug: true), 'plus', null));
        self::assertStringStartsWith('<svg data-icon="plus" aria-hidden="true"', $this->render($this->twig(debug: true), 'plus', ''), 'an empty class: no class attribute');
    }

    public function testLabelledIconIsAnImageWithAnAccessibleName(): void
    {
        $svg = $this->svg($this->render($this->twig(debug: true), Icon::Warning, 'size-5', 'Warning <b>"x"</b>'));

        self::assertSame('img', $svg->attr('role'));
        self::assertSame('Warning <b>"x"</b>', $svg->attr('aria-label'));
        self::assertNull($svg->attr('aria-hidden'));
        self::assertSame('warning', $svg->attr('data-icon'));
    }

    public function testApplicationIconsComeFromTheIconsDirectory(): void
    {
        $twig = $this->twig(debug: true);

        self::assertSame('<svg class="size-4" data-icon="app-star" aria-hidden="true" focusable="false" viewBox="0 0 20 20"><path d="M0 0"/></svg>', $this->render($twig, 'app-star', 'size-4'));
        self::assertSame('<svg class="size-4 app-class" data-name="app-class"></svg>', $this->render($twig, 'app-class', 'size-4'));
    }

    public function testApplicationReplacesASingleBuiltInIcon(): void
    {
        $twig = $this->twig(debug: true, icons: ['@PageRender/icons/plus.svg.twig' => '<svg{{ page_render_attrs(attrs) }} data-app></svg>']);

        self::assertSame('<svg class="size-4" data-icon="plus" aria-hidden="true" focusable="false" data-app></svg>', $this->render($twig, Icon::Plus, 'size-4'));
        self::assertStringContainsString('stroke-width="1.5"', $this->render($twig, Icon::Trash, 'size-4'), 'the other icons stay built-in');
    }

    public function testUnknownIconThrowsInDebugModeListingTheAvailableIcons(): void
    {
        try {
            $this->render($this->twig(debug: true), 'pencil', 'size-4');
            self::fail('An unknown icon must throw in debug mode.');
        } catch (RuntimeError $e) {
            self::assertStringContainsString('Unknown icon "pencil"', $e->getMessage());
            self::assertStringContainsString('Available icons: '.implode(', ', ComponentHelper::iconNames($this->twig(debug: true))).'.', $e->getMessage());
        }
    }

    public function testAvailableIconsAreTheIconTemplatesOfEveryTemplateDirectory(): void
    {
        $names = ComponentHelper::iconNames($this->twig(debug: true));
        $cases = array_map(static fn (Icon $icon): string => $icon->value, Icon::cases());
        sort($cases);

        self::assertSame($cases, $names, 'the ArrayLoader icons cannot be listed, the files of the theme lookup can');

        $overlay = PinnedTheme::loader(Theme::TailAdmin);
        $overlay->addPath(\dirname(__DIR__, 2).'/Fixtures/icon-overlay', 'PageRender');
        $twig = new Environment($overlay, ['debug' => true, 'strict_variables' => true, 'cache' => false]);
        $twig->addExtension(new PageRenderExtension());
        self::assertContains('fixture-icon', ComponentHelper::iconNames($twig));
        self::assertStringStartsWith('<svg class="size-4" data-icon="fixture-icon"', $this->render($twig, 'fixture-icon', 'size-4'));
    }

    public function testUnknownOrInvalidIconRendersNothingWithoutDebug(): void
    {
        $twig = $this->twig(debug: false);

        self::assertSame('', $this->render($twig, 'pencil', 'size-4'));
        self::assertSame('', $this->render($twig, '../../secret', 'size-4'));
        self::assertSame('', $this->render($twig, null, 'size-4'));
        self::assertSame('', $this->render($twig, '', 'size-4'));
    }

    private function render(Environment $twig, mixed $name, ?string $class, ?string $label = null): string
    {
        return trim($twig->createTemplate(self::MACRO)->render(['name' => $name, 'class' => $class, 'label' => $label]));
    }

    private function svg(string $html): Crawler
    {
        $svg = new Crawler('<!DOCTYPE html><html><body>'.$html.'</body></html>')->filter('body > svg');
        self::assertCount(1, $svg);

        return $svg;
    }

    /**
     * @param array<string, string> $icons application icon templates (looked up before the theme templates)
     */
    private function twig(bool $debug, array $icons = self::APP_ICONS): Environment
    {
        $twig = new Environment(new ChainLoader([
            new ArrayLoader($icons),
            PinnedTheme::loader(PinnedTheme::current($this)),
        ]), ['debug' => $debug, 'strict_variables' => true, 'cache' => false]);
        $twig->addExtension(new PageRenderExtension());

        return $twig;
    }
}
