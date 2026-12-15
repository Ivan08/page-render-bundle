<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Details;

use PageRender\Block\BlockInterface;
use PageRender\Page\Page;
use PageRender\Tests\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Renders blocks through page_render_block() with the real bundle services.
 */
abstract class DetailsTestCase extends KernelTestCase
{
    /** XSS vectors that must come out as text. */
    protected const array XSS = [
        '<script>alert(1)</script>',
        '"><svg onload=alert(1)>',
        'javascript:alert(1)',
        '<!--<script>',
        "'><img src=x onerror=alert(1)>",
    ];

    /**
     * Renders the block the way a page does: {{ page_render_block(block) }} from a template that has other variables
     * ("leaked") which must not reach the block templates.
     */
    protected function renderBlock(BlockInterface $block, ?Page $page = null): string
    {
        return $this->renderString('{{ page_render_block(block) }}', ['block' => $block, 'page' => $page, 'leaked' => 'LEAKED']);
    }

    protected function renderCrawler(BlockInterface $block, ?Page $page = null): Crawler
    {
        return $this->crawler($this->renderBlock($block, $page));
    }

    /**
     * Asserts that the HTML contains no active markup injected by the XSS vectors.
     */
    protected static function assertNoInjectedMarkup(string $html): void
    {
        $crawler = new Crawler($html, 'http://localhost/');
        self::assertCount(0, $crawler->filter('script'), 'No <script> element may be injected.');
        self::assertCount(0, $crawler->filter('[onload], [onerror]'), 'No event handler attribute may be injected.');
        self::assertCount(0, $crawler->filter('img'), 'No <img> element may be injected.');
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringNotContainsString('<svg onload', $html);
        self::assertStringNotContainsString('<!--<script>', $html);
        self::assertStringNotContainsString('href="javascript:', $html);
    }

    /**
     * @return list<string>
     */
    protected static function texts(Crawler $crawler): array
    {
        return array_values($crawler->each(static fn (Crawler $node): string => trim((string) preg_replace('/\s+/u', ' ', $node->text('', false)))));
    }
}
