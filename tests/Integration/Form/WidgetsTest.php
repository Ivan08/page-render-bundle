<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Form;

use PageRender\Block\FormBlock;
use PageRender\Block\TabbedFormBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\Field;
use PageRender\Form\Tab;
use PageRender\Form\WidgetRegistry;
use PageRender\Tests\Fixtures\Form\ItemType;
use PageRender\Tests\Fixtures\Form\TeamType;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Error\RuntimeError;

final class WidgetsTest extends FormTestCase
{
    #[PinnedTheme(Theme::TailAdmin)]
    public function testSwitch(): void
    {
        $this->boot();
        $crawler = $this->render(FormBlock::create($this->createForm(ItemType::class, ['active' => true]))->rows(Field::create('active')->widget('switch')->help('Visible on the site')));

        $input = $crawler->filter('input#item_active');
        self::assertSame('checkbox', $input->attr('type'));
        self::assertSame('switch', $input->attr('role'));
        self::assertSame('checked', $input->attr('checked'));
        self::assertSame('item_active_help', $input->attr('aria-describedby'));
        self::assertContains('peer', explode(' ', (string) $input->attr('class')));
        self::assertCount(1, $crawler->filter('label[for="item_active"]'));
        self::assertCount(1, $crawler->filter('#item_active + span[aria-hidden="true"]'));
        self::assertSame('Visible on the site', $crawler->filter('#item_active_help')->text());
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testCode(): void
    {
        $this->boot();
        $crawler = $this->render(FormBlock::create($this->createForm(ItemType::class))->rows(
            Field::create('description')->widget('code'),
            Field::create('title')->widget('code')->attr(['rows' => 3]),
        ));

        $textarea = $crawler->filter('textarea#item_description');
        self::assertSame('false', $textarea->attr('spellcheck'));
        self::assertSame('off', $textarea->attr('autocapitalize'));
        self::assertSame('off', $textarea->attr('autocomplete'));
        self::assertSame('12', $textarea->attr('rows'));
        self::assertStringContainsString('font-mono', (string) $textarea->attr('class'));
        self::assertCount(1, $crawler->filter('label[for="item_description"]'));

        $input = $crawler->filter('input#item_title');
        self::assertSame('false', $input->attr('spellcheck'));
        self::assertStringContainsString('font-mono', (string) $input->attr('class'));
        self::assertContains('js-title', explode(' ', (string) $input->attr('class')));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testChoiceButtons(): void
    {
        $this->boot();
        $crawler = $this->render(FormBlock::create($this->createForm(ItemType::class, ['tags' => ['twig']]))->rows(
            Field::create('status')->widget('choice_buttons'),
            Field::create('tags')->widget('choice_buttons'),
        ));

        $fieldset = $crawler->filter('fieldset')->eq(0);
        self::assertStringContainsString('Status', $fieldset->filter('legend')->text());
        $radios = $fieldset->filter('input[type="radio"]');
        self::assertCount(3, $radios);
        foreach ($radios as $radio) {
            \assert($radio instanceof \DOMElement);
            self::assertStringContainsString('sr-only', $radio->getAttribute('class'));
            $label = $crawler->filter('label[for="'.$radio->getAttribute('id').'"]');
            self::assertCount(1, $label);
            self::assertStringContainsString('peer-checked:', (string) $label->attr('class'));
            self::assertStringContainsString('peer-focus-visible:', (string) $label->attr('class'));
        }

        $tags = $crawler->filter('#item_tags');
        self::assertNotNull($tags->attr('data-pr-check-group'));
        self::assertCount(6, $tags->filter('input[type="checkbox"]'));
        self::assertSame('checked', $crawler->filter('#item_tags_1')->attr('checked'));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testCollection(): void
    {
        $this->boot();
        $form = $this->createForm(TeamType::class, ['tags' => [0 => 'php', 3 => 'twig<script>alert(1)</script>']], [], 'team');
        $crawler = $this->render(FormBlock::create($form)->rows('tags'));

        $collection = $crawler->filter('#team_tags');
        self::assertCount(1, $collection);
        self::assertNotNull($collection->attr('data-pr-collection'));
        self::assertSame('__name__', $collection->attr('data-prototype-name'));
        self::assertSame('4', $collection->attr('data-index'));
        self::assertCount(1, $collection->filter('[data-pr-collection-items]'));
        $items = $collection->filter('[data-pr-collection-items] > [data-pr-collection-item]');
        self::assertCount(2, $items);
        self::assertSame('twig<script>alert(1)</script>', $items->eq(1)->filter('input#team_tags_3')->attr('value'));
        self::assertCount(0, $crawler->filter('script'));

        $remove = $items->eq(0)->filter('button[type="button"][data-pr-collection-remove]');
        self::assertCount(1, $remove);
        self::assertNotSame('', trim($remove->filter('.sr-only')->text()));
        self::assertCount(1, $collection->filter('button[type="button"][data-pr-collection-add]'));
        $empty = $collection->filter('[data-pr-collection-items] > [data-pr-collection-empty]');
        self::assertCount(1, $empty);
        self::assertNotNull($empty->attr('hidden'));

        // The prototype is a <template> child of the collection holding one item, never an attribute (page-render.js
        // reads no HTML from attributes); the add button follows it.
        self::assertNull($collection->attr('data-prototype'));
        $item = self::prototypeOf($collection);
        self::assertCount(1, $item->filter('[data-pr-collection-item]'));
        self::assertCount(1, $item->filter('input[name="team[tags][__name__]"]'));
        self::assertCount(1, $item->filter('[data-pr-collection-remove]'));
        self::assertStringContainsString('Tag', $item->filter('label')->text());
        self::assertSame('template', $collection->filter('[data-pr-collection-add]')->previousAll()->first()->nodeName());
    }

    /**
     * The content of the <template data-pr-collection-prototype> that is a direct child of the collection.
     */
    private static function prototypeOf(Crawler $collection): Crawler
    {
        $template = $collection->children('template[data-pr-collection-prototype]');
        self::assertCount(1, $template);

        return new Crawler($template->html());
    }

    public function testReadOnlyCollectionKeepsTheDefaultMarkupUnlessTheWidgetIsUsed(): void
    {
        $this->boot();
        $form = $this->createForm(TeamType::class, ['labels' => ['a', 'b']], [], 'team');

        $crawler = $this->render(FormBlock::create($form)->rows('labels'));
        self::assertNull($crawler->filter('#team_labels')->attr('data-pr-collection'));
        self::assertCount(2, $crawler->filter('#team_labels input'));

        $crawler = $this->render(FormBlock::create($this->createForm(TeamType::class, ['labels' => ['a', 'b']], [], 'team'))->rows(Field::create('labels')->widget('collection')));
        $collection = $crawler->filter('#team_labels');
        self::assertNotNull($collection->attr('data-pr-collection'));
        self::assertNull($collection->attr('data-prototype'));
        self::assertCount(0, $collection->filter('template'));
        self::assertCount(2, $collection->filter('[data-pr-collection-item]'));
        self::assertCount(0, $collection->filter('[data-pr-collection-add], [data-pr-collection-remove]'));

        // An empty collection shows the empty text.
        $crawler = $this->render(FormBlock::create($this->createForm(TeamType::class, null, [], 'team'))->rows('tags'));
        $empty = $crawler->filter('#team_tags [data-pr-collection-empty]');
        self::assertCount(1, $empty);
        self::assertNull($empty->attr('hidden'));
        self::assertCount(0, $crawler->filter('#team_tags [data-pr-collection-items] > [data-pr-collection-item]'));
    }

    public function testNestedCollectionPrototypes(): void
    {
        $this->boot();
        $form = $this->createForm(TeamType::class, ['members' => [['name' => 'Ann', 'phones' => ['1', '2']]]], [], 'team');
        $crawler = $this->render(FormBlock::create($form)->rows(Field::create('members')->widget('collection')));

        $members = $crawler->filter('#team_members');
        self::assertSame('__member__', $members->attr('data-prototype-name'));
        self::assertSame('1', $members->attr('data-index'));
        $phones = $crawler->filter('#team_members_0_phones');
        self::assertNotNull($phones->attr('data-pr-collection'));
        self::assertSame('__phone__', $phones->attr('data-prototype-name'));
        self::assertSame('2', $phones->attr('data-index'));
        self::assertCount(2, $phones->filter('[data-pr-collection-items] > [data-pr-collection-item]'));

        // The nested prototype is a <template> inside the outer one: page-render.js replaces the outer name in it.
        $memberPrototype = self::prototypeOf($members);
        $nested = $memberPrototype->filter('#team_members___member___phones');
        self::assertCount(1, $nested);
        self::assertSame('__phone__', $nested->attr('data-prototype-name'));
        $phonePrototype = self::prototypeOf($nested);
        self::assertCount(1, $phonePrototype->filter('input[name="team[members][__member__][phones][__phone__]"]'));
        // Without an entry label Symfony labels prototypes "{name}label__": page-render.js turns it into the index.
        self::assertStringContainsString('__member__label__', $memberPrototype->filter('legend')->first()->text());
        self::assertStringContainsString('__phone__label__', $phonePrototype->filter('label')->first()->text());
    }

    public function testApplicationWidgetFromConfiguration(): void
    {
        $this->boot(['form' => ['widgets' => ['rating' => ['template' => 'form/rating_widget.html.twig', 'scripts' => ['js/rating.js']]]]]);

        $registry = $this->service('page_render.widget_registry');
        \assert($registry instanceof WidgetRegistry);
        self::assertContains('rating', $registry->names());

        $block = FormBlock::create($this->createForm(ItemType::class))
            ->id('item-form')
            ->rows(Field::create('title')->widget('rating')->label('Score <b>')->help('From 1 to 5'));
        self::assertSame(['rating'], $block->getWidgets());

        $crawler = $this->render($block);
        $widget = $crawler->filter('div.rating-widget');
        self::assertCount(1, $widget);
        self::assertSame('title', $widget->attr('data-rating-widget'));
        self::assertSame('item-form', $widget->attr('data-block'));
        self::assertSame('on', $widget->filter('input#item_title')->attr('data-rating'));
        self::assertContains('js-title', explode(' ', (string) $widget->filter('input#item_title')->attr('class')));
        self::assertSame('From 1 to 5', $widget->filter('.rating-help')->text());
        self::assertSame('Score <b>', $widget->filter('.rating-label')->text());
        self::assertStringContainsString('Score <b>', $widget->filter('label[for="item_title"]')->text());
        self::assertSame('From 1 to 5', $widget->filter('#item_title_help')->text());
    }

    public function testUnknownWidgetListsTheKnownOnes(): void
    {
        $this->boot();
        $block = TabbedFormBlock::create($this->createForm(ItemType::class))->tab(Tab::create('main', 'Main')->rows(Field::create('title')->widget('rating')));

        try {
            $this->renderBlock($block);
            self::fail('An exception was expected.');
        } catch (RuntimeError $error) {
            $previous = $error->getPrevious();
            self::assertInstanceOf(InvalidArgumentException::class, $previous);
            self::assertStringContainsString('Unknown form widget "rating"', $previous->getMessage());
            self::assertStringContainsString('"switch", "code", "choice_buttons", "collection"', $previous->getMessage());
        }
    }
}
