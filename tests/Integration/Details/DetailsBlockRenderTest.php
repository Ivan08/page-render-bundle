<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Details;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Block\DetailsBlock;
use PageRender\Exception\UnreadablePathException;
use PageRender\Formatter\FormatContext;
use PageRender\Formatter\FormatterInterface;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use PageRender\Value\Html;
use PageRender\Value\Row;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Error\RuntimeError;

final class DetailsBlockRenderTest extends DetailsTestCase
{
    #[PinnedTheme(Theme::TailAdmin)]
    public function testDefinitionListInCard(): void
    {
        $item = new Item(7, 'Widget', null, true, new \DateTimeImmutable('2024-01-02 10:00:00 UTC'), Status::Published, ['a', 'b']);
        $block = DetailsBlock::create($item)->id('item-details')
            ->title('Item')
            ->description('Main data')
            ->field('Id', 'id')
            ->field('Name', 'name')
            ->field('Email', 'email')
            ->field('Active', 'active')
            ->field('Created', 'createdAt')
            ->field('Status', 'status')
            ->field('Tags', 'tags')
            ->field('Published', 'published')
            ->field('Parent name', 'parent.name')
            ->field('Upper', static fn (mixed $i): string => strtoupper(Item::of($i)->name))
            ->row('Explicit', 42);

        $crawler = $this->renderCrawler($block);

        $section = $crawler->filter('section#item-details');
        self::assertCount(1, $section);
        self::assertSame('item-details-title', $section->attr('aria-labelledby'));
        self::assertSame('Item', $section->filter('header h2#item-details-title')->text());
        self::assertSame('Main data', $section->filter('header p')->text());

        $dl = $section->filter('dl');
        self::assertCount(1, $dl);
        self::assertSame(
            ['Id', 'Name', 'Email', 'Active', 'Created', 'Status', 'Tags', 'Published', 'Parent name', 'Upper', 'Explicit'],
            self::texts($dl->filter('dt')),
        );
        self::assertSame(
            ['7', 'Widget', '—', 'Да', '02.01.2024 13:00', 'published', 'a, b', 'Да', '—', 'WIDGET', '42'],
            self::texts($dl->filter('dd')),
        );
        // dt and dd are paired inside one wrapper per item
        self::assertCount(11, $dl->filter('dl > div > dt + dd'));
        self::assertStringNotContainsString('md:grid-cols-2', (string) $dl->attr('class'));
    }

    public function testValuesLabelsAndHeaderAreEscaped(): void
    {
        foreach (self::XSS as $vector) {
            $item = new Item(1, $vector, $vector);
            $block = DetailsBlock::create($item)
                ->title($vector)
                ->description($vector)
                ->field($vector, 'name')->help($vector)
                ->field('Closure', static fn (mixed $i): ?string => Item::of($i)->email)
                ->row('Row', $vector)
                ->row('Translatable', new TranslatableMessage($vector))
                ->row('List', [$vector, $vector]);

            $html = $this->renderBlock($block);
            self::assertNoInjectedMarkup($html);

            $crawler = $this->crawler($html);
            self::assertSame($vector, $crawler->filter('h2')->text('', false));
            self::assertSame($vector, $crawler->filter('header p')->text('', false));
            self::assertSame($vector, $crawler->filter('dt')->first()->text('', false));
            self::assertSame($vector, $crawler->filter('dd')->first()->filter('p')->text('', false), 'Help text');
            $values = $crawler->filter('dd')->each(self::valueText(...));
            self::assertSame([$vector, $vector, $vector, $vector, $vector.', '.$vector], $values);
        }
    }

    public function testEmptyValueAndHelp(): void
    {
        $crawler = $this->renderCrawler(DetailsBlock::create(new Item(1, 'x'))->field('Email', 'email')->help('Used to log in'));

        $dd = $crawler->filter('dd');
        self::assertSame('—', self::valueText($dd));
        self::assertSame('Used to log in', $dd->filter('p')->text());
    }

    public function testFormattersReceiveTheSubjectAsRow(): void
    {
        $formatter = new class implements FormatterInterface {
            public function format(mixed $value, FormatContext $context): mixed
            {
                return \sprintf('%s#%d (%s)', $context->text($value), Item::of($context->row)->id, $context->hasRow ? 'row' : 'no row');
            }
        };
        $crawler = $this->renderCrawler(DetailsBlock::create(new Item(5, 'Name'))
            ->field('Field', 'name', $formatter)
            ->row('Row', 'explicit', $formatter));

        self::assertSame(['Name#5 (row)', 'explicit#5 (row)'], self::texts($crawler->filter('dd')));
    }

    public function testMarkupFromFormatterIsTrustedAndEscapedInside(): void
    {
        $formatter = new class implements FormatterInterface {
            public function format(mixed $value, FormatContext $context): mixed
            {
                return Html::tag('strong', ['class' => 'value'], \is_string($value) ? $value : '');
            }
        };
        $html = $this->renderBlock(DetailsBlock::create(new Item(1, '<script>alert(1)</script>'))->field('Name', 'name', $formatter));

        self::assertNoInjectedMarkup($html);
        $strong = $this->crawler($html)->filter('dd > strong.value');
        self::assertCount(1, $strong);
        self::assertSame('<script>alert(1)</script>', $strong->text());
    }

    public function testUnreadablePathSurfaces(): void
    {
        $block = DetailsBlock::create(new Item(1, 'x'))->field('Typo', 'nmae');

        try {
            $this->renderBlock($block);
            self::fail('A typo in a field path must not render silently.');
        } catch (RuntimeError $e) {
            $previous = $e;
            while (null !== $previous && !$previous instanceof UnreadablePathException) {
                $previous = $previous->getPrevious();
            }
            self::assertInstanceOf(UnreadablePathException::class, $previous);
            self::assertStringContainsString('Cannot read path "nmae"', $previous->getMessage());
        }
    }

    public function testArraySubject(): void
    {
        $crawler = $this->renderCrawler(DetailsBlock::create(['user' => ['name' => 'Ann']])
            ->field('Name', 'user.name')
            ->field('Missing', 'user.email'));

        self::assertSame(['Ann', '—'], self::texts($crawler->filter('dd')));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testTwoColumns(): void
    {
        $crawler = $this->renderCrawler(DetailsBlock::create(new Item(1, 'x'))->columns(2)->field('Name', 'name')->field('Id', 'id'));

        $classes = explode(' ', (string) $crawler->filter('dl')->attr('class'));
        self::assertContains('grid', $classes);
        self::assertContains('grid-cols-1', $classes);
        self::assertContains('md:grid-cols-2', $classes);
    }

    public function testEmptyState(): void
    {
        $crawler = $this->renderCrawler(DetailsBlock::create(new Item(1, 'x'))->id('empty'));

        self::assertCount(0, $crawler->filter('dl'));
        self::assertCount(0, $crawler->filter('header'), 'No header without title, description and actions.');
        self::assertSame('Нет данных', $crawler->filter('section#empty p')->text());

        $html = $this->renderBlock(DetailsBlock::create()->emptyMessage('<script>alert(1)</script>'));
        self::assertNoInjectedMarkup($html);
        self::assertSame('<script>alert(1)</script>', $this->crawler($html)->filter('section p')->text());
    }

    public function testHeaderActionsAreResolvedWithTheSubject(): void
    {
        $this->bootKernel();
        $this->pushRequest('/details/items/7');
        $block = DetailsBlock::create(new Item(7, 'x'))
            ->field('Name', 'name')
            ->actions(
                Action::edit('test_details_item_edit', ['id' => Row::path('id')]),
                Action::delete('test_details_item_delete', ['id' => Row::path('id')]),
                Action::link('Hidden', 'test_details_item_show', ['id' => Row::path('id')])->visibleIf(static fn (mixed $i): bool => 99 === Item::of($i)->id),
                Action::link('Parent', 'test_details_item_show', ['id' => Row::path('parent.id')]),
                Dropdown::create('More')->add(Action::show('test_details_item_show', ['id' => Row::path('id')])),
            );

        $html = $this->renderBlock($block);
        $header = $this->crawler($html)->filter('header');

        self::assertSame('/details/items/7/edit', $header->filter('a:not([role=menuitem])')->first()->attr('href'));
        $form = $header->filter('form');
        self::assertCount(1, $form);
        self::assertSame('/details/items/7/delete', $form->attr('action'));
        self::assertNotEmpty($form->filter('input[name=_token]')->attr('value'));
        self::assertStringNotContainsString('Hidden', $html);
        self::assertStringNotContainsString('Parent', $html, 'An action whose row parameter is null is hidden.');
        $toggle = $header->filter('[data-pr-dropdown] button[data-pr-dropdown-toggle]');
        self::assertSame('More', trim($toggle->text()), 'The dropdown shows its label.');
        self::assertSame('/details/items/7', $header->filter('[role=menu] a[role=menuitem]')->attr('href'));
        self::assertCount(0, $this->crawler($html)->filter('form form'));
    }

    public function testRowActionsOfANullSubjectAreHidden(): void
    {
        // The subject is the row even when it is null: Row::path("id") resolves to null, which hides the action.
        $html = $this->renderBlock(DetailsBlock::create()->row('Name', 'x')->actions(Action::edit('test_details_item_edit', ['id' => Row::path('id')])));

        self::assertCount(0, $this->crawler($html)->filter('a, header'));
    }

    public function testGrantedIfWithoutSecurityFailsLoudly(): void
    {
        try {
            $this->renderBlock(DetailsBlock::create(new Item(1, 'x'))->field('Name', 'name')->grantedIf('ROLE_ADMIN'));
            self::fail('A permission check must never be skipped silently.');
        } catch (RuntimeError $e) {
            $previous = $e->getPrevious();
            self::assertInstanceOf(\PageRender\Exception\LogicException::class, $previous);
            self::assertStringContainsString('symfony/security-bundle', $previous->getMessage());
        }
    }

    /**
     * Text of the value inside <dd> (the first child node), without the help paragraph.
     */
    private static function valueText(Crawler $dd): string
    {
        $node = $dd->getNode(0);
        self::assertNotNull($node);
        $first = $node->firstChild;

        return null === $first ? '' : $first->textContent;
    }
}
