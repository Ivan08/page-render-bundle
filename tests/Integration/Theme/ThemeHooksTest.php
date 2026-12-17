<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Action\Action;
use PageRender\Block\AlertBlock;
use PageRender\Block\FormBlock;
use PageRender\Block\SectionBlock;
use PageRender\Block\TableBlock;
use PageRender\Block\TabPanel;
use PageRender\Block\TabsBlock;
use PageRender\Form\Field;
use PageRender\Pagination\Pagination;
use PageRender\Table\Sort;
use PageRender\Tests\Fixtures\Form\FilterType;
use PageRender\Tests\Fixtures\Form\ItemType;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Integration\Form\FormTestCase;
use PageRender\Theme\Theme;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\PercentType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The hooks the base templates give a theme: every place gets its own theme macro (with the context arguments the
 * macros document) and the markup a theme cannot change through classes alone is neutral. The base templates are
 * rendered with a theme macro file whose macros of interest print their name and arguments
 * (a copy of templates/components/_theme.html.twig placed first in the "@PageRender" lookup).
 */
final class ThemeHooksTest extends FormTestCase
{
    /** Macro name => new body (Twig) of the probe theme. */
    private const array PROBES = [
        'icon_class' => "{{- 'probe-icon-' ~ context -}}",
        'dropdown' => "{{- 'probe-dropdown' -}}",
        'action_form' => "{{- 'probe-action-form' ~ (menu ? '-menu' : '') -}}",
        'alert_content' => "{{- 'probe-alert-content' -}}",
        'alert_text' => "{{- has_title ? 'probe-alert-text-titled' : '' -}}",
        'card_actions' => "{{- 'probe-card-actions' -}}",
        'tabs' => "{{- 'probe-tabs' -}}",
        'tab_label' => "{{- 'probe-tab-label' ~ (vertical ? '-vertical' : '') -}}",
        'page_breadcrumbs_separator' => '<i data-probe-separator></i>',
        'table_row_actions' => "{{- 'probe-row-actions' -}}",
        'table_sort_indicator' => '<i data-probe-sort="{{ direction ?? \'none\' }}"></i>',
        'table_empty_content' => "{{- 'probe-empty' -}}",
        'table_pagination' => "{{- 'probe-pagination' -}}",
        'form_card' => "{{- 'probe-form' -}}",
        'form_grid' => "{{- 'probe-grid-' ~ context -}}",
        'form_col' => "{{- context == 'filter' ? '' : 'probe-col-' ~ context -}}",
        'form_row' => "{{- 'probe-row-' ~ context ~ '-' ~ width -}}",
        'label' => "{{- 'probe-label-' ~ context ~ (required ? '-required' : '') -}}",
        'form_check_label' => "{{- 'probe-check-label' ~ (required ? '-required' : '') -}}",
        'form_legend' => "{{- 'probe-legend' ~ (required ? '-required' : '') -}}",
        'form_required' => '<i data-probe-required="{{ kind }}"></i>',
        'input' => "{{- 'probe-input-' ~ context -}}",
        'form_select' => "{{- 'probe-select-' ~ context -}}",
        'form_textarea' => "{{- 'probe-textarea-' ~ context -}}",
        'form_input_group' => "{{- 'probe-input-group' -}}",
        'form_addon' => "{{- 'probe-addon' -}}",
        'form_choice_button_item' => "{{- 'probe-choice-button-item' -}}",
        'form_choice_button_input' => "{{- 'probe-choice-button-input' -}}",
        'form_filter' => "{{- 'probe-filter' -}}",
        'form_filter_heading' => "{{- 'probe-filter-heading' -}}",
        'form_filter_counter' => "{{- 'probe-filter-counter' -}}",
        'form_filter_description' => "{{- 'probe-filter-description' -}}",
    ];

    protected function boot(array $config = [], string $uri = '/test-form', array $query = []): void
    {
        parent::boot($config, $uri, $query);
        $loader = $this->twig()->getLoader();
        $loaders = $loader instanceof ChainLoader ? $loader->getLoaders() : [$loader];
        foreach ($loaders as $filesystem) {
            if ($filesystem instanceof FilesystemLoader && [] !== $filesystem->getPaths('PageRender')) {
                $filesystem->prependPath(self::probeTheme(), 'PageRender');

                return;
            }
        }
        self::fail('No filesystem loader with the "@PageRender" namespace.');
    }

    public function testFieldsOfAFilterFormGetTheFilterContext(): void
    {
        $this->boot([], '/test-form', ['filter' => ['q' => 'abc']]);
        $form = $this->createForm(FilterType::class, null, [], 'filter');
        \assert(null !== $this->request);
        $form->handleRequest($this->request);
        $crawler = $this->render(FormBlock::filter($form)->id('items-filter')->description('Narrow the list'));

        $details = $crawler->filter('details#items-filter');
        self::assertSame('probe-filter', $details->attr('class'));
        self::assertSame('probe-filter-heading', $details->filter('summary > span')->attr('class'));
        self::assertCount(1, $details->filter('summary .probe-filter-counter'));
        self::assertSame(['probe-icon-filter', 'probe-icon-filter_caret'], $details->filter('summary svg')->each(static fn (Crawler $svg): string => (string) $svg->attr('class')));
        self::assertSame('probe-filter-description', $details->filter('p')->first()->attr('class'));

        // form_col('...', 'filter') is '': no grid cell, the rows of the fields are the children of the grid.
        $grid = $crawler->filter('.probe-grid-filter');
        self::assertCount(1, $grid);
        self::assertSame(['probe-row-filter-third', 'probe-row-filter-third', 'probe-row-filter-third'], $grid->children()->each(static fn (Crawler $row): string => (string) $row->attr('class')));
        self::assertCount(0, $crawler->filter('[class*="probe-col-"], [class*="-form"]'));
        self::assertSame('probe-input-filter', $crawler->filter('#filter_q')->attr('class'));
        self::assertSame('probe-select-filter', $crawler->filter('#filter_status')->attr('class'));
        self::assertSame('probe-label-filter', $crawler->filter('label[for="filter_q"]')->attr('class'));
        self::assertStringContainsString('probe-check-label', (string) $crawler->filter('label[for="filter_active"]')->attr('class'));
    }

    public function testFieldsOfAFormGetTheFormContextAndTheirOwnControlMacros(): void
    {
        $this->boot();
        $crawler = $this->render(FormBlock::create($this->createForm(ItemType::class))->id('item'));

        self::assertGreaterThan(0, $crawler->filter('.probe-grid-form')->count());
        self::assertCount(0, $crawler->filter('[class*="-filter"]'));
        self::assertSame('probe-input-form js-title', $crawler->filter('#item_title')->attr('class'), 'the theme class, then the FormType class');
        self::assertSame('probe-textarea-form', $crawler->filter('#item_description')->attr('class'));
        self::assertSame('probe-select-form', $crawler->filter('#item_priority')->attr('class'));
        self::assertStringStartsWith('probe-row-form-', (string) $crawler->filter('#item_title')->ancestors()->first()->attr('class'));
        self::assertStringStartsWith('probe-col-form', (string) $crawler->filter('#item_title')->ancestors()->eq(1)->attr('class'));
    }

    public function testRequiredLabelsGetTheFlagAndTheMarkerOfTheirKind(): void
    {
        $this->boot();
        $form = $this->formFactory()->createNamedBuilder('req', FormType::class, null, ['csrf_protection' => false])
            ->add('name', TextType::class)
            ->add('optional', TextType::class, ['required' => false])
            ->add('terms', CheckboxType::class)
            ->add('price', MoneyType::class, ['currency' => 'EUR'])
            ->getForm();
        $crawler = $this->render(FormBlock::create($form)->noSubmit());

        $name = $crawler->filter('label[for="req_name"]');
        self::assertSame('probe-label-form-required required', $name->attr('class'));
        self::assertCount(1, $name->filter('i[data-probe-required="label"]'));
        $optional = $crawler->filter('label[for="req_optional"]');
        self::assertSame('probe-label-form', $optional->attr('class'));
        self::assertCount(0, $optional->filter('i'));
        $terms = $crawler->filter('label[for="req_terms"]');
        self::assertSame('probe-check-label-required required', $terms->attr('class'));
        self::assertCount(1, $terms->filter('i[data-probe-required="check"]'));
    }

    public function testMoneyAndPercentAddonsAreSiblingsOfTheInput(): void
    {
        $this->boot();
        $form = $this->formFactory()->createNamedBuilder('addons', FormType::class, null, ['csrf_protection' => false])
            ->add('price', MoneyType::class, ['currency' => 'EUR'])
            ->add('free', MoneyType::class, ['currency' => false])
            ->add('rate', PercentType::class)
            ->add('plain', PercentType::class, ['symbol' => false])
            ->getForm();
        $crawler = $this->render(FormBlock::create($form)->noSubmit());

        $price = $crawler->filter('#addons_price')->ancestors()->first();
        self::assertSame('probe-input-group', $price->attr('class'));
        // The currency is before or after the input, depending on the locale (money_pattern).
        self::assertContains(implode(',', $price->children()->each(static fn (Crawler $child): string => $child->nodeName())), ['input,span', 'span,input']);
        self::assertSame('probe-addon', $price->filter('span')->attr('class'));
        self::assertSame('€', $price->filter('span')->text());

        self::assertSame(['input'], $crawler->filter('#addons_free')->ancestors()->first()->children()->each(static fn (Crawler $child): string => $child->nodeName()));

        $rate = $crawler->filter('#addons_rate')->ancestors()->first();
        self::assertSame('probe-input-group', $rate->attr('class'));
        self::assertSame('%', $rate->filter('span.probe-addon')->text());
        self::assertCount(0, $crawler->filter('#addons_plain')->ancestors()->first()->filter('span'));
    }

    public function testFormFooterIsASiblingOfTheCardBodyInsideTheForm(): void
    {
        $this->boot();
        $crawler = $this->render(FormBlock::create($this->createForm(ItemType::class))->id('item'));

        $form = $crawler->filter('section#item > form');
        self::assertCount(1, $form);
        self::assertSame('probe-form', $form->attr('class'));
        $children = $form->children();
        self::assertSame(['div', 'div'], $children->each(static fn (Crawler $child): string => $child->nodeName()));
        self::assertCount(1, $children->eq(0)->filter('#item_title'), 'the first child is the card body with the fields');
        self::assertCount(1, $children->eq(1)->filter('button[type="submit"]'), 'the second child is the footer');
    }

    public function testChoiceButtonsUseTheirOwnMacros(): void
    {
        $this->boot();
        $crawler = $this->render(FormBlock::create($this->createForm(ItemType::class))->rows(Field::create('status')->widget('choice_buttons')));

        $items = $crawler->filter('.probe-choice-button-item');
        self::assertCount(3, $items);
        self::assertSame(['input', 'label'], $items->first()->children()->each(static fn (Crawler $child): string => $child->nodeName()));
        self::assertSame('probe-choice-button-input', $items->first()->filter('input')->attr('class'));
    }

    public function testAlertChildrenAreDirectChildrenOfTheAlert(): void
    {
        $this->boot();
        $crawler = $this->render(AlertBlock::warning('Disk almost full', 'Storage')->dismissible()->id('disk'));

        $alert = $crawler->filter('#disk');
        self::assertSame(['svg', 'div', 'button'], $alert->children()->each(static fn (Crawler $child): string => $child->nodeName()));
        self::assertSame('probe-icon-alert', $alert->children()->eq(0)->attr('class'));
        self::assertSame('probe-alert-content', $alert->children()->eq(1)->attr('class'));
        self::assertSame('probe-alert-text-titled', $alert->filter('p')->eq(1)->attr('class'));
        self::assertSame('probe-icon-dismiss', $alert->filter('button svg')->attr('class'));

        $plain = $this->render(AlertBlock::info('Note')->id('note'))->filter('#note p');
        self::assertNull($plain->attr('class'), 'an empty class string prints no class attribute');
    }

    public function testTablePaginationSortAndEmptyHooks(): void
    {
        $this->boot();
        $block = TableBlock::create([new Item(1, 'A')])
            ->sort(new Sort(['name' => 'i.name', 'created' => 'i.createdAt'], 'name', Sort::DESC))
            ->pagination(new Pagination(2, 1, 3))
            ->column('Name', 'name')->sortable()
            ->column('Created', 'createdAt')->sortable('created')
            ->rowActions(Action::link('Edit', url: '/edit'));
        $crawler = $this->render($block);

        self::assertCount(1, $crawler->filter('th[aria-sort="descending"] i[data-probe-sort="desc"]'));
        self::assertCount(1, $crawler->filter('th:not([aria-sort]) i[data-probe-sort="none"]'));
        self::assertCount(1, $crawler->filter('td .probe-row-actions'));

        $nav = $crawler->filter('nav.probe-pagination');
        self::assertCount(1, $nav);
        self::assertCount(0, $nav->filter('ul, li'));
        self::assertSame(['a', 'a', 'a', 'a', 'a'], $nav->children()->each(static fn (Crawler $child): string => $child->nodeName()), 'previous, 1, 2, 3, next');
        self::assertSame(['probe-icon-pagination', 'probe-icon-pagination'], $nav->filter('svg')->each(static fn (Crawler $svg): string => (string) $svg->attr('class')));

        $empty = $this->render(TableBlock::create([])->column('Name', 'name'));
        self::assertSame('probe-empty', $empty->filter('tbody td > div')->attr('class'));
    }

    public function testTabsAndCardActionsHooks(): void
    {
        $this->boot();
        $tabs = $this->render(TabsBlock::create()->id('t')->tab(TabPanel::create('a', 'A'), TabPanel::create('b', 'B')));
        self::assertSame('probe-tabs', $tabs->filter('#t')->attr('class'));
        self::assertSame(['probe-tab-label', 'probe-tab-label'], $tabs->filter('[role="tab"] > span')->each(static fn (Crawler $span): string => (string) $span->attr('class')));

        $section = $this->render(SectionBlock::create('Title')->id('s')->actions(Action::link('Open', url: '/open')));
        self::assertCount(1, $section->filter('#s header .probe-card-actions > a'));
    }

    /**
     * Directory with the probe components/_theme.html.twig (the base macros, PROBES bodies replaced).
     */
    private static function probeTheme(): string
    {
        $source = (string) file_get_contents(Theme::baseTemplatesDir().'/components/_theme.html.twig');
        foreach (self::PROBES as $macro => $body) {
            $count = 0;
            $source = (string) preg_replace_callback(
                '/(\{%-\s*macro\s+'.$macro.'\(.*?\)\s*-%\}).*?(\{%-\s*endmacro\s*-%\})/s',
                static fn (array $match): string => $match[1].$body.$match[2],
                $source,
                1,
                $count,
            );
            self::assertSame(1, $count, 'Macro '.$macro.' not found in the base theme macros.');
        }

        $dir = sys_get_temp_dir().'/page-render-probe-theme-'.md5($source);
        if (!is_file($dir.'/components/_theme.html.twig')) {
            if (!is_dir($dir.'/components')) {
                mkdir($dir.'/components', 0o777, true);
            }
            file_put_contents($dir.'/components/_theme.html.twig', $source);
        }

        return $dir;
    }
}
