<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Action\Icon;
use PageRender\Twig\PageRenderExtension;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * @PageRender/components/icons.html.twig in a plain Twig environment with only PageRenderExtension (no runtimes).
 */
final class IconsTest extends TestCase
{
    private const string MACRO = "{% import '@PageRender/components/icons.html.twig' as icons %}{{ icons.icon(name, 'size-4') }}";

    public function testBuiltInIconsAreTheCasesOfTheIconEnum(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 3).'/templates/components/icons.html.twig');
        preg_match_all("/^\\s*'([a-z0-9-]+)': \\[/m", $source, $matches);

        $cases = array_map(static fn (Icon $icon): string => $icon->value, Icon::cases());
        sort($cases);
        $paths = $matches[1];
        sort($paths);

        self::assertSame($cases, $paths, 'The exception message of unknown icons lists Icon::cases() as the built-in icons.');
    }

    public function testEveryBuiltInIconRendersAnSvg(): void
    {
        $twig = $this->twig(debug: true);

        foreach (Icon::cases() as $icon) {
            self::assertStringStartsWith('<svg class="size-4"', $this->render($twig, $icon), $icon->value);
            self::assertStringStartsWith('<svg class="size-4"', $this->render($twig, $icon->value), $icon->value);
        }
    }

    public function testApplicationIconsComeFromTheIconsDirectory(): void
    {
        self::assertSame('<svg class="size-4 app-star"></svg>', $this->render($this->twig(debug: true), 'app-star'));
    }

    public function testUnknownIconThrowsInDebugMode(): void
    {
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('Unknown icon "pencil"');

        $this->render($this->twig(debug: true), 'pencil');
    }

    public function testUnknownOrInvalidIconRendersNothingWithoutDebug(): void
    {
        $twig = $this->twig(debug: false);

        self::assertSame('', $this->render($twig, 'pencil'));
        self::assertSame('', $this->render($twig, '../../secret'));
        self::assertSame('', $this->render($twig, null));
        self::assertSame('', $this->render($twig, ''));
    }

    private function render(Environment $twig, mixed $name): string
    {
        return trim($twig->createTemplate(self::MACRO)->render(['name' => $name]));
    }

    private function twig(bool $debug): Environment
    {
        $filesystem = new FilesystemLoader();
        $filesystem->addPath(\dirname(__DIR__, 3).'/templates', 'PageRender');
        $twig = new Environment(new ChainLoader([
            new ArrayLoader(['@PageRender/icons/app-star.svg.twig' => '<svg class="{{ class }} app-star"></svg>']),
            $filesystem,
        ]), ['debug' => $debug, 'strict_variables' => true, 'cache' => false]);
        $twig->addExtension(new PageRenderExtension());

        return $twig;
    }
}
