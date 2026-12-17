<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Details;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Action\Icon;
use PageRender\Block\ActionBarBlock;
use PageRender\Block\AlertBlock;
use PageRender\Block\GridBlock;
use PageRender\Block\SectionBlock;
use PageRender\Block\TemplateBlock;
use PageRender\Page\Page;
use PageRender\Tests\PinnedTheme;
use PageRender\Tests\Unit\Details\Fixture\TextBlock;
use PageRender\Theme\Theme;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Error\LoaderError;

/**
 * ActionBarBlock, SectionBlock, GridBlock, TemplateBlock and AlertBlock rendered with the real bundle services.
 */
final class LayoutBlocksRenderTest extends DetailsTestCase
{
    public function testActionBarIsHiddenWhenEmpty(): void
    {
        self::assertSame('', trim($this->renderBlock(ActionBarBlock::create())));

        $allHidden = ActionBarBlock::create()
            ->start(Action::back('test_details_item_index')->visibleIf(static fn (): bool => false))
            ->end(Dropdown::create('More')->add(Action::link('X', 'test_details_item_index')->visibleIf(static fn (): bool => false)));
        self::assertSame('', trim($this->renderBlock($allHidden)), 'Nothing is rendered when every action is hidden.');
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testActionBarGroups(): void
    {
        $this->bootKernel();
        $this->pushRequest('/details/items/5');
        $bar = ActionBarBlock::create()->id('bar')->cssClass('mb-6')
            ->start(Action::back('test_details_item_index'))
            ->end(
                Action::edit('test_details_item_edit', ['id' => 5]),
                Action::delete('test_details_item_delete', ['id' => 5]),
                Dropdown::create('Export', Icon::Download)->add(Action::link('CSV', 'test_details_item_index')),
            );

        $html = $this->renderBlock($bar);
        $crawler = $this->crawler($html);
        $root = $crawler->filter('#bar');
        $classes = explode(' ', (string) $root->attr('class'));
        self::assertContains('justify-between', $classes);
        self::assertContains('mb-6', $classes);

        $groups = $root->children();
        self::assertCount(2, $groups);
        self::assertSame(['/details/items'], $groups->eq(0)->filter('a')->each(static fn (Crawler $a): string => (string) $a->attr('href')));
        self::assertSame('Назад', trim($groups->eq(0)->text()));
        self::assertSame('/details/items/5/edit', $groups->eq(1)->filter('a')->first()->attr('href'));
        self::assertSame('/details/items/5/delete', $groups->eq(1)->filter('form')->attr('action'));
        self::assertSame('Export', trim($groups->eq(1)->filter('[data-pr-dropdown-toggle]')->text()), 'The dropdown title is shown.');
        self::assertCount(0, $crawler->filter('form form'));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testActionBarWithOnlyEndGroupKeepsItOnTheRight(): void
    {
        $crawler = $this->renderCrawler(ActionBarBlock::create()->id('bar')->end(Action::back('test_details_item_index')));

        $groups = $crawler->filter('#bar')->children();
        self::assertCount(2, $groups);
        self::assertSame('', trim($groups->eq(0)->html()));
        self::assertContains('ms-auto', explode(' ', (string) $groups->eq(1)->attr('class')));
    }

    public function testSectionCardWithChildrenInOrder(): void
    {
        $this->bootKernel();
        $section = SectionBlock::create('Billing')->id('billing')
            ->description('Invoices')
            ->actions(Action::link('Export', 'test_details_item_index'))
            ->add(new TextBlock('one'), TemplateBlock::create('details/child.html.twig', ['text' => 'two']), new TextBlock('three'));

        $crawler = $this->renderCrawler($section);
        $root = $crawler->filter('section#billing');
        self::assertSame('billing-title', $root->attr('aria-labelledby'));
        self::assertSame('Billing', $root->filter('header h2#billing-title')->text());
        self::assertSame('Invoices', $root->filter('header p')->text());
        self::assertSame('/details/items', $root->filter('header a')->attr('href'));
        $children = $root->filter('.pr-test-child');
        self::assertSame(['one', 'two', 'three'], $children->each(static fn (Crawler $c): string => (string) $c->attr('data-text')));
        self::assertSame(['yes', 'yes', 'yes'], $children->each(static fn (Crawler $c): string => (string) $c->attr('data-isolated')));
    }

    public function testSectionEscapesHeader(): void
    {
        foreach (self::XSS as $vector) {
            $html = $this->renderBlock(SectionBlock::create($vector)->description(new TranslatableMessage($vector)));
            self::assertNoInjectedMarkup($html);
            $crawler = $this->crawler($html);
            self::assertSame($vector, $crawler->filter('h2')->text('', false));
            self::assertSame($vector, $crawler->filter('header p')->text('', false));
        }
    }

    public function testSectionWithoutTitle(): void
    {
        $crawler = $this->renderCrawler(SectionBlock::create()->id('s')->add(new TextBlock('x')));

        self::assertNull($crawler->filter('section#s')->attr('aria-labelledby'));
        self::assertCount(0, $crawler->filter('header'));
        self::assertCount(1, $crawler->filter('.pr-test-child'));
    }

    /**
     * @return iterable<int, array{int, list<string>}>
     */
    public static function gridColumns(): iterable
    {
        yield [1, ['grid', 'grid-cols-1']];
        yield [2, ['grid', 'grid-cols-1', 'md:grid-cols-2']];
        yield [3, ['grid', 'grid-cols-1', 'md:grid-cols-2', 'xl:grid-cols-3']];
        yield [4, ['grid', 'grid-cols-1', 'md:grid-cols-2', 'xl:grid-cols-4']];
    }

    /**
     * @param list<string> $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('gridColumns')]
    #[PinnedTheme(Theme::TailAdmin)]
    public function testGridColumnClasses(int $columns, array $expected): void
    {
        $classes = explode(' ', (string) $this->renderCrawler(GridBlock::create($columns)->id('g'))->filter('#g')->attr('class'));

        foreach ($expected as $class) {
            self::assertContains($class, $classes);
        }
        self::assertCount(0, array_filter($classes, static fn (string $c): bool => str_contains($c, 'grid-cols-') && !\in_array($c, $expected, true)));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testGridItemsAndSpans(): void
    {
        $crawler = $this->renderCrawler(GridBlock::create(4)->id('g')
            ->add(new TextBlock('one'))
            ->addSpanning(new TextBlock('two'), 2)
            ->addSpanning(new TextBlock('three'), 3)
            ->addSpanning(new TextBlock('four'), 4));

        $cells = $crawler->filter('#g > div');
        self::assertCount(4, $cells);
        self::assertSame(['one', 'two', 'three', 'four'], $cells->each(static fn (Crawler $c): string => (string) $c->filter('.pr-test-child')->attr('data-text')));
        self::assertSame(
            ['min-w-0', 'min-w-0 md:col-span-2', 'min-w-0 md:col-span-2 xl:col-span-3', 'min-w-0 md:col-span-2 xl:col-span-4'],
            $cells->each(static fn (Crawler $c): string => (string) $c->attr('class')),
        );
        self::assertSame(['yes', 'yes', 'yes', 'yes'], $crawler->filter('.pr-test-child')->each(static fn (Crawler $c): string => (string) $c->attr('data-isolated')));
    }

    public function testTemplateBlockReceivesItsVariablesOnly(): void
    {
        $block = TemplateBlock::create('details/template_vars.html.twig', ['title' => '<script>alert(1)</script>'])->id('tpl')->cssClass('custom');

        $html = $this->renderBlock($block);
        self::assertNoInjectedMarkup($html);
        $vars = $this->crawler($html)->filter('#tpl');
        self::assertSame('<script>alert(1)</script>', $vars->attr('data-title'));
        self::assertSame('<script>alert(1)</script>', $vars->text());
        self::assertSame('none', $vars->attr('data-page'));
        self::assertSame('none', $vars->attr('data-page-render'));
        self::assertSame('none', $vars->attr('data-extra'));
        self::assertSame('no', $vars->attr('data-leaked'), 'The caller context does not leak into the application template.');
        self::assertSame('custom', $vars->attr('data-class'));
    }

    public function testTemplateBlockGetsPageAndPageVariables(): void
    {
        $page = Page::create('The page')->with('extra', 'page var')->with('title', 'overridden by block vars');
        $vars = $this->renderCrawler(TemplateBlock::create('details/template_vars.html.twig', ['title' => 'block var']), $page)->filter('.pr-test-vars');

        self::assertSame('The page', $vars->attr('data-page'));
        self::assertSame('page var', $vars->attr('data-extra'));
        self::assertSame('block var', $vars->attr('data-title'), 'Block variables win over page variables.');
    }

    public function testTemplateBlockWithMissingTemplateFails(): void
    {
        $this->expectException(LoaderError::class);
        $this->expectExceptionMessage('Unable to find template "details/missing.html.twig"');
        $this->renderBlock(TemplateBlock::create('details/missing.html.twig'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function alertVariants(): iterable
    {
        yield 'info' => ['info', 'status', 'border-blue-light-500'];
        yield 'success' => ['success', 'status', 'border-success-500'];
        yield 'warning' => ['warning', 'alert', 'border-warning-500'];
        yield 'danger' => ['danger', 'alert', 'border-error-500'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('alertVariants')]
    #[PinnedTheme(Theme::TailAdmin)]
    public function testAlertRolesAndVariants(string $factory, string $role, string $class): void
    {
        $alert = AlertBlock::{$factory}('Message', 'Title');
        \assert($alert instanceof AlertBlock);
        $crawler = $this->renderCrawler($alert->id('alert'));

        $root = $crawler->filter('#alert');
        self::assertSame($role, $root->attr('role'));
        self::assertContains($class, explode(' ', (string) $root->attr('class')));
        self::assertNull($root->attr('data-pr-dismissible'));
        self::assertCount(0, $root->filter('button'));
        self::assertSame(['Title', 'Message'], self::texts($root->filter('p')));
        self::assertCount(1, $root->filter('svg[aria-hidden=true]'));
    }

    public function testDismissibleAlert(): void
    {
        $crawler = $this->renderCrawler(AlertBlock::success('Saved')->id('a')->dismissible()->icon(null));

        $root = $crawler->filter('#a');
        self::assertNotNull($root->attr('data-pr-dismissible'));
        $button = $root->filter('button[data-pr-dismiss]');
        self::assertCount(1, $button);
        self::assertSame('button', $button->attr('type'));
        self::assertSame('Закрыть', $button->attr('aria-label'));
        self::assertCount(1, $button->filter('svg'));
        self::assertCount(1, $root->filter('svg'), 'icon(null) removes the variant icon.');
        self::assertSame(['Saved'], self::texts($root->filter('p')));
    }

    public function testAlertEscapesMessageAndTitle(): void
    {
        foreach (self::XSS as $vector) {
            $html = $this->renderBlock(AlertBlock::danger($vector, new TranslatableMessage($vector)));
            self::assertNoInjectedMarkup($html);
            self::assertSame([$vector, $vector], $this->crawler($html)->filter('p')->each(static fn (Crawler $p): string => $p->text('', false)));
        }
    }

    public function testGridInsideSectionInsideGrid(): void
    {
        $crawler = $this->renderCrawler(GridBlock::create(2)->id('outer')->addSpanning(
            SectionBlock::create('S')->add(GridBlock::create(3)->id('inner')->add(new TextBlock('deep'))),
            2,
        ));

        self::assertSame('deep', $crawler->filter('#outer section #inner .pr-test-child')->attr('data-text'));
    }
}
