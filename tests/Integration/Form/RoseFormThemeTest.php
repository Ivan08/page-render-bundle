<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Form;

use PageRender\Action\Action;
use PageRender\Block\FormBlock;
use PageRender\Block\TabbedFormBlock;
use PageRender\Form\Field;
use PageRender\Form\Tab;
use PageRender\Form\VerticalTab;
use PageRender\Tests\Fixtures\Form\FilterType;
use PageRender\Tests\Fixtures\Form\ItemType;
use PageRender\Tests\Fixtures\Form\ProfileType;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\PercentType;

/**
 * Form markup of the Rose UI theme (the default theme, no #[PinnedTheme]): Rose UI field rows and controls, the
 * attribute-driven invalid state, the single-input switch, input groups, choice buttons with their real inputs, the
 * card footer next to the card body and the filter bar.
 */
final class RoseFormThemeTest extends FormTestCase
{
    protected function setUp(): void
    {
        $this->boot();
    }

    public function testTheDefaultThemeUsesTheRoseFormTheme(): void
    {
        self::assertSame(Theme::Rose, PinnedTheme::current($this));
        $path = $this->twig()->load('@PageRender/form/theme.html.twig')->getSourceContext()->getPath();
        self::assertStringEndsWith('/themes/rose/templates/form/theme.html.twig', $path);
    }

    public function testFieldRowsAreRoseFields(): void
    {
        $crawler = $this->render(FormBlock::create($this->createForm(ItemType::class))->rows('title', 'description', 'priority', 'status', 'active'));

        // .field > .label + .input + .hint
        $row = $crawler->filter('#item_title')->ancestors()->first();
        self::assertSame(['field'], self::classes($row));
        self::assertSame(['label', 'input', 'hint'], $row->children()->each(static fn (Crawler $child): string => array_values(array_intersect(['label', 'input', 'hint'], self::classes($child)))[0] ?? ''));
        self::assertSame(['input', 'js-title'], self::classes($crawler->filter('#item_title')));
        self::assertSame(['help-text', 'hint'], self::classes($crawler->filter('#item_title_help')));
        self::assertSame(['textarea'], self::classes($crawler->filter('textarea#item_description')));
        self::assertSame(['select'], self::classes($crawler->filter('select#item_priority')));

        // Expanded choice: a .field fieldset, legend .label, every option a .choice with its .radio.
        $fieldset = $crawler->filter('fieldset')->reduce(static fn (Crawler $f): bool => 1 === $f->filter('#item_status')->count());
        self::assertSame(['field'], self::classes($fieldset));
        self::assertContains('label', self::classes($fieldset->filter('legend')));
        self::assertCount(3, $fieldset->filter('.choice > input.radio[type="radio"] + label'));

        // Checkbox row: .field > .choice > input.checkbox + label
        self::assertCount(1, $crawler->filter('.field > .choice > input#item_active.checkbox + label[for="item_active"]'));
    }

    public function testRequiredFieldsHaveASingleMarker(): void
    {
        $form = $this->formFactory()->createNamedBuilder('item', ItemType::class)
            ->add('agree', CheckboxType::class, ['label' => 'I agree'])
            ->getForm();
        $crawler = $this->render(FormBlock::create($form));

        // Labels and legends: Rose UI draws the marker (.label-required::after), the label has no marker element.
        $title = $crawler->filter('label[for="item_title"]');
        self::assertContains('label-required', self::classes($title));
        self::assertCount(0, $title->children());
        self::assertSame('Title', trim($title->text()));
        $legend = $crawler->filter('fieldset')->reduce(static fn (Crawler $f): bool => 1 === $f->filter('#item_status')->count())->filter('legend');
        self::assertContains('label-required', self::classes($legend));
        self::assertCount(0, $legend->children());

        // Optional fields: no marker.
        self::assertNotContains('label-required', self::classes($crawler->filter('label[for="item_description"]')));

        // A label after a required checkbox has no Rose UI rule: exactly one hidden marker element.
        $agree = $crawler->filter('label[for="item_agree"]');
        self::assertNotContains('label-required', self::classes($agree));
        $marker = $agree->filter('span[aria-hidden="true"]');
        self::assertCount(1, $marker);
        self::assertSame('*', $marker->text());
    }

    public function testInvalidStateComesFromAriaInvalid(): void
    {
        $valid = $this->render(FormBlock::create($this->createForm(ItemType::class))->rows('title'));
        $validClasses = self::classes($valid->filter('#item_title'));

        $form = $this->createForm(ItemType::class);
        $form->submit(['title' => '']);
        $crawler = $this->render(FormBlock::create($form)->rows('title'));

        $title = $crawler->filter('#item_title');
        self::assertSame('true', $title->attr('aria-invalid'));
        self::assertSame($validClasses, self::classes($title), 'Rose UI styles the invalid control from aria-invalid, not from a class.');
        self::assertSame('item_title_help item_title_error1', $title->attr('aria-describedby'));
        $errors = $crawler->filter('.field > #item_title + ul');
        self::assertSame(['hint', 'hint-error'], self::classes($errors));
        self::assertCount(1, $errors->filter('li#item_title_error1'));
    }

    public function testSwitchIsASingleInput(): void
    {
        $crawler = $this->render(FormBlock::create($this->createForm(ItemType::class, ['active' => true]))->rows(Field::create('active')->widget('switch')->help('Visible on the site')));

        $input = $crawler->filter('input#item_active');
        self::assertSame('checkbox', $input->attr('type'));
        self::assertSame('switch', $input->attr('role'));
        self::assertSame('checked', $input->attr('checked'));
        self::assertSame(['switch'], self::classes($input));
        self::assertSame('item_active_help', $input->attr('aria-describedby'));
        // No wrapper and no track: the input is a direct child of the .choice row, its label follows it.
        self::assertCount(1, $crawler->filter('.field > .choice > input#item_active + label[for="item_active"]'));
        self::assertCount(0, $crawler->filter('.choice span'));
        self::assertCount(1, $crawler->filter('.field > .choice + #item_active_help.hint'));
    }

    public function testMoneyAndPercentAreRoseInputGroups(): void
    {
        $form = $this->formFactory()->createNamedBuilder('price', FormType::class, null, ['csrf_protection' => false])
            ->add('amount', MoneyType::class, ['currency' => 'EUR'])
            ->add('rate', PercentType::class, ['required' => false])
            ->getForm();
        $crawler = $this->render(FormBlock::create($form));

        // The currency goes before or after the amount depending on the locale (with ext-intl "ru" puts it after).
        self::assertCount(1, $crawler->filter('.field > .input-group > input#price_amount.input'));
        self::assertSame('€', $crawler->filter('#price_amount')->siblings()->filter('span.input-addon')->text());
        self::assertCount(1, $crawler->filter('.input-group > input#price_rate.input + span.input-addon:last-child'));
        self::assertSame('%', $crawler->filter('#price_rate')->nextAll()->text());
        // The input is not right after the label: the required marker comes from the label class.
        self::assertContains('label-required', self::classes($crawler->filter('label[for="price_amount"]')));
    }

    public function testChoiceButtonsKeepTheRealInputs(): void
    {
        $crawler = $this->render(FormBlock::create($this->createForm(ItemType::class, ['tags' => ['twig']]))->rows(
            Field::create('status')->widget('choice_buttons'),
            Field::create('tags')->widget('choice_buttons'),
        ));

        $groups = $crawler->filter('.btn-group.pr-choice-buttons');
        self::assertCount(2, $groups);
        $options = $groups->eq(0)->children();
        self::assertCount(3, $options);
        foreach ($options->each(static fn (Crawler $option): Crawler => $option) as $option) {
            $input = $option->filter('input[type="radio"]');
            self::assertCount(1, $input);
            self::assertSame(['sr-only'], self::classes($input));
            // The visually hidden input stays focusable and comes right before its label (the CSS state of the label).
            self::assertNull($input->attr('tabindex'));
            self::assertCount(1, $option->filter('input + label.btn[for="'.$input->attr('id').'"]'));
        }

        self::assertNotNull($crawler->filter('#item_tags')->attr('data-pr-check-group'));
        self::assertCount(6, $groups->eq(1)->filter('input[type="checkbox"].sr-only + label.btn'));
        self::assertSame('checked', $crawler->filter('#item_tags_1')->attr('checked'));
    }

    public function testFooterIsACardFooterNextToTheCardBody(): void
    {
        $block = FormBlock::create($this->createForm(ProfileType::class))
            ->title('Profile')
            ->secondary(Action::delete('test_form_delete', ['id' => 5]))
            ->cancel(Action::cancel('test_form_index'));
        $html = $this->renderBlock($block);
        $crawler = $this->crawler($html);

        $form = $crawler->filter('section.card > form[name="profile"]');
        self::assertCount(1, $form);
        // Rose UI card: .card-body, then .card-footer as the last child of the <form>, never inside the body.
        self::assertSame(['card-body', 'card-footer'], $form->children()->each(static fn (Crawler $child): string => (string) $child->attr('class')));
        self::assertCount(0, $crawler->filter('.card-body .card-footer'));
        self::assertCount(1, $crawler->filter('.card-footer button[type="submit"]:not([form])'));

        // Secondary POST actions: a button[form] in the footer, its standalone form after the main form.
        self::assertCount(1, $crawler->filter('.card-footer button[form]'));
        self::assertNoNestedForms($html);
        self::assertFormButtonsPointOutside($crawler);
        self::assertCount(1, $crawler->filter('section.card > form[name="profile"] + form[hidden]'));
    }

    public function testFilterIsARoseFilterBar(): void
    {
        $this->boot([], '/test-form', ['filter' => ['q' => 'abc', 'status' => 'draft'], 'sort' => 'title']);
        $form = $this->createForm(FilterType::class, null, [], 'filter');
        \assert(null !== $this->request);
        $form->handleRequest($this->request);
        $crawler = $this->render(FormBlock::filter($form)->id('items-filter'));

        // A Rose UI card with an accordion trigger and the active filters counter.
        $details = $crawler->filter('details#items-filter');
        self::assertSame(['accordion-item', 'card', 'overflow-clip', 'pr-filter'], self::classes($details));
        self::assertNotNull($details->attr('open'));
        self::assertSame(['accordion-trigger'], self::classes($details->filter('summary')));
        self::assertStringContainsString('2', $details->filter('summary .filter-badge')->text());

        // Fields: .filter-field > .filter-field-label + small control, items of the .filter-bar with the footer.
        $bar = $details->filter('form > .filter-bar');
        self::assertCount(1, $bar);
        self::assertCount(1, $bar->filter('.filter-field > label.filter-field-label[for="filter_q"] + input#filter_q.input.input-sm'));
        self::assertCount(1, $bar->filter('.filter-field > select#filter_status.select.input-sm'));
        self::assertCount(1, $bar->filter('.filter-field > .choice > input#filter_active.checkbox'));
        self::assertCount(0, $bar->filter('.col-span-12, .form-grid'));
        $footer = $bar->children()->last();
        self::assertContains('pr-filter-actions', self::classes($footer));
        self::assertCount(1, $footer->filter('button[type="submit"]'));
        self::assertSame('/test-form?sort=title', $footer->filter('a')->attr('href'));

        // Hidden query fields of the other parameters are kept.
        self::assertCount(1, $details->filter('form > input[type="hidden"][name="sort"][value="title"]'));
    }

    public function testTabbedFormUsesRoseTabsAndNav(): void
    {
        $form = $this->createForm(ProfileType::class);
        $form->submit(['name' => '']);
        $block = TabbedFormBlock::create($form)->tab(
            Tab::create('main', 'Main')->tabs(
                VerticalTab::create('general', 'General')->rows('name', 'email'),
                VerticalTab::create('address', 'Address')->rows('address'),
            ),
            Tab::create('seo', 'SEO')->rows('seoTitle'),
        );
        $crawler = $this->render($block);

        $tabs = $crawler->filter('[data-pr-tabs]')->first();
        self::assertSame(['tabs'], self::classes($tabs));
        self::assertCount(2, $tabs->filter('[role="tabpanel"].tab-panel.form-grid')->reduce(static fn (Crawler $panel): bool => $panel->ancestors()->eq(1)->attr('id') === $tabs->attr('id')));
        $nav = $crawler->filter('[role="tablist"][aria-orientation="vertical"]');
        self::assertCount(1, $nav);
        self::assertContains('nav', self::classes($nav));
        // The tab with an invalid field is marked.
        self::assertCount(1, $crawler->filter('[role="tab"][data-pr-tab="general"][data-pr-tab-error]'));
    }

    /**
     * Sorted classes of the single element of a crawler.
     *
     * @return list<string>
     */
    private static function classes(Crawler $element): array
    {
        self::assertCount(1, $element);
        $classes = preg_split('/\s+/', (string) $element->attr('class'), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        sort($classes);

        return $classes;
    }
}
