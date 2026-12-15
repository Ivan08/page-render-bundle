<?php

declare(strict_types=1);

namespace PageRender\Tests\Functional;

use PageRender\Tests\Fixtures\Controller\ShowcaseController;
use PageRender\Tests\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A page that uses every block at once: checks the invariants that only hold when all areas work together.
 */
final class ShowcasePageTest extends KernelTestCase
{
    public function testFullPageInvariants(): void
    {
        $client = $this->client();
        $crawler = $client->request('GET', '/test/showcase?filter[q]=x&sort=createdAt&direction=desc&page=2');

        self::assertSame(200, $client->getResponse()->getStatusCode());
        $html = (string) $client->getResponse()->getContent();

        $this->assertNoNestedForms($html);
        $this->assertUniqueIds($crawler);
        $this->assertReferencesExist($crawler);
        $this->assertNoInjection($html);

        // Every POST action form carries the shared CSRF token exactly once.
        $postForms = $crawler->filter('form[method="post"]')->reduce(static fn (Crawler $f): bool => str_contains((string) $f->attr('action'), '/delete'));
        self::assertGreaterThanOrEqual(4, $postForms->count());
        $postForms->each(static function (Crawler $form): void {
            self::assertCount(1, $form->filter('input[name="_token"]'));
        });

        // Bundle script, breadcrumbs, header actions.
        self::assertCount(1, $crawler->filter('script[src$="bundles/pagerender/page-render.js"]'));
        self::assertSame('Витрина', $crawler->filter('nav ol li [aria-current="page"]')->text());
        self::assertSame('Витрина', $crawler->filter('h1')->text());

        // Table: pagination keeps filter and sort, sort header carries aria-sort.
        $pageLinks = $crawler->filter('#items nav a')->each(static fn (Crawler $a): string => (string) $a->attr('href'));
        self::assertNotEmpty($pageLinks);
        foreach ($pageLinks as $href) {
            self::assertStringContainsString('sort=createdAt', $href);
            self::assertStringContainsString('filter%5Bq%5D=x', $href);
        }
        self::assertCount(1, $crawler->filter('#items th[aria-sort="descending"]'));
        self::assertSame('/items/1', $crawler->filter('#items tbody tr')->first()->attr('data-pr-href'));

        // Dates are shown in the Twig timezone (Europe/Moscow).
        self::assertStringContainsString('02.01.2026 00:30', $crawler->filter('#items tbody')->text());

        // Tabs: ARIA wiring per the JS contract, the count badge of 0 is shown.
        self::assertCount(3, $crawler->filter('[role="tab"][id^="item_tabs-tab-"]'));
        self::assertCount(2, $crawler->filter('[role="tabpanel"][hidden][id^="item_tabs-panel-"]'));
        self::assertStringContainsString('0', $crawler->filter('#item_tabs-tab-misc')->text());
    }

    public function testInvalidSubmittedFormGives422AndMarksTheTabs(): void
    {
        $client = $this->client();
        $crawler = $client->request('POST', '/test/showcase', ['item' => ['title' => '', 'status' => 'draft']]);

        self::assertSame(422, $client->getResponse()->getStatusCode());
        $html = (string) $client->getResponse()->getContent();
        $this->assertNoNestedForms($html);
        $this->assertUniqueIds($crawler);

        // The outer tab with the form and the inner tab with the invalid field are marked and selected.
        self::assertSame('true', $crawler->filter('#item_tabs-tab-edit')->attr('aria-selected'));
        self::assertNotNull($crawler->filter('#item_tabs-tab-edit')->attr('data-pr-tab-error'));
        self::assertNotNull($crawler->filter('#item_form-tabs-tab-main')->attr('data-pr-tab-error'));
        self::assertSame('true', $crawler->filter('#item_form-tabs-tab-main')->attr('aria-selected'));
        self::assertCount(1, $crawler->filter('input[name="item[title]"][aria-invalid="true"]'));
    }

    private function client(): KernelBrowser
    {
        $this->bootKernel();
        $client = $this->container()->get('test.client');
        \assert($client instanceof KernelBrowser);

        return $client;
    }

    /**
     * HTML parsers drop nested <form> start tags, so nesting is checked on the raw markup.
     */
    private function assertNoNestedForms(string $html): void
    {
        preg_match_all('#<(/?)form\b#i', $html, $matches, \PREG_SET_ORDER);
        $depth = 0;
        foreach ($matches as $match) {
            $depth += '' === $match[1] ? 1 : -1;
            self::assertLessThanOrEqual(1, $depth, 'A <form> is nested in another <form>.');
            self::assertGreaterThanOrEqual(0, $depth);
        }
        self::assertSame(0, $depth, 'Unbalanced <form> tags.');
    }

    private function assertUniqueIds(Crawler $crawler): void
    {
        $ids = $crawler->filter('[id]')->each(static fn (Crawler $n): string => (string) $n->attr('id'));
        $duplicates = array_keys(array_filter(array_count_values($ids), static fn (int $c): bool => $c > 1));
        self::assertSame([], $duplicates, 'Duplicate DOM ids.');
    }

    private function assertReferencesExist(Crawler $crawler): void
    {
        $ids = array_flip($crawler->filter('[id]')->each(static fn (Crawler $n): string => (string) $n->attr('id')));
        foreach (['form', 'aria-controls', 'aria-labelledby', 'aria-describedby', 'for'] as $attribute) {
            $crawler->filter('['.$attribute.']')->each(static function (Crawler $node) use ($attribute, $ids): void {
                foreach (preg_split('/\s+/', trim((string) $node->attr($attribute))) ?: [] as $ref) {
                    if ('' !== $ref) {
                        self::assertArrayHasKey($ref, $ids, \sprintf('%s="%s" on <%s> points to a missing id.', $attribute, $ref, $node->nodeName()));
                    }
                }
            });
        }
    }

    private function assertNoInjection(string $html): void
    {
        self::assertStringNotContainsString('<script>alert(1)', $html);
        self::assertStringNotContainsString('<svg onload', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringContainsString(htmlspecialchars(ShowcaseController::XSS, \ENT_QUOTES | \ENT_HTML5), $html);
    }
}
