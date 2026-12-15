<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Rendering;

use PageRender\Tests\KernelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every template of the rendering area compiles, and the components work with a minimal context (strict_variables).
 */
final class TemplatesTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function templates(): iterable
    {
        foreach ([
            '@PageRender/layout.html.twig',
            '@PageRender/page.html.twig',
            '@PageRender/frame.html.twig',
            '@PageRender/_page_content.html.twig',
            '@PageRender/components/breadcrumbs.html.twig',
            '@PageRender/components/page_header.html.twig',
            '@PageRender/components/flashes.html.twig',
        ] as $template) {
            yield $template => [$template];
        }
    }

    #[DataProvider('templates')]
    public function testTemplateCompiles(string $template): void
    {
        $this->bootKernel();

        self::assertSame($template, $this->twig()->load($template)->getTemplateName());
    }

    public function testLayoutRendersStandalone(): void
    {
        $this->bootKernel();

        $crawler = $this->crawler($this->twig()->render('@PageRender/layout.html.twig'));

        self::assertCount(1, $crawler->filter('html > body > main#main'));
        self::assertSame('', $crawler->filter('title')->text());
    }

    public function testComponentsRenderEmptyWithoutData(): void
    {
        $this->bootKernel();

        self::assertSame('', trim($this->twig()->render('@PageRender/components/breadcrumbs.html.twig')));
        self::assertSame('', trim($this->twig()->render('@PageRender/components/breadcrumbs.html.twig', ['breadcrumbs' => []])));
        self::assertSame('', trim($this->twig()->render('@PageRender/components/flashes.html.twig')));
        self::assertSame('', trim($this->twig()->render('@PageRender/components/flashes.html.twig', ['flashes' => ['success' => []]])));
    }

    public function testFlashesComponentAcceptsExplicitMessages(): void
    {
        $this->bootKernel();

        $crawler = $this->crawler($this->twig()->render('@PageRender/components/flashes.html.twig', ['flashes' => ['warning' => ['<b>Low</b> disk']]]));

        self::assertSame('<b>Low</b> disk', $crawler->filter('[data-pr-dismissible][role="alert"]')->text());
    }
}
