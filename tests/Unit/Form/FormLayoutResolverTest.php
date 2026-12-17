<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Form;

use PageRender\Action\Action;
use PageRender\Action\ActionResolver;
use PageRender\Block\FormBlock;
use PageRender\Block\TabbedFormBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\Field;
use PageRender\Form\Layout\FieldLayout;
use PageRender\Form\Layout\FormLayoutResolver;
use PageRender\Form\Layout\RowLayout;
use PageRender\Form\Layout\TabGroupLayout;
use PageRender\Form\Layout\TabLayout;
use PageRender\Form\LinkTab;
use PageRender\Form\Row;
use PageRender\Form\Tab;
use PageRender\Form\TemplateTab;
use PageRender\Form\VerticalTab;
use PageRender\Form\WidgetRegistry;
use PageRender\Form\Width;
use PageRender\Security\CsrfTokenProvider;
use PageRender\Value\ValueRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\TranslatableMessage;

final class FormLayoutResolverTest extends TestCase
{
    private function resolver(): FormLayoutResolver
    {
        $values = new ValueRenderer(new IdentityTranslator());

        return new FormLayoutResolver(
            new WidgetRegistry(['rating' => ['template' => 'rating.html.twig']]),
            $values,
            new ActionResolver($values, new CsrfTokenProvider()),
        );
    }

    /**
     * @return FormInterface<covariant mixed>
     */
    private function form(): FormInterface
    {
        $address = Forms::createFormFactory()->createNamedBuilder('address', FormType::class, null, ['auto_initialize' => false])
            ->add('street', TextType::class)
            ->add('city', TextType::class);

        return Forms::createFormFactory()->createNamedBuilder('item', FormType::class)
            ->add('title', TextType::class, ['attr' => ['class' => 'js-title', 'data-a' => 'a']])
            ->add('body', TextareaType::class)
            ->add('active', CheckboxType::class)
            ->add('status', ChoiceType::class, ['choices' => ['A' => 'a', 'B' => 'b'], 'expanded' => true])
            ->add('kind', ChoiceType::class, ['choices' => ['A' => 'a']])
            ->add('tags', CollectionType::class, ['entry_type' => TextType::class, 'allow_add' => true])
            ->add($address)
            ->add('secret', HiddenType::class)
            ->getForm();
    }

    /**
     * @return list<string>
     */
    private static function names(RowLayout $row): array
    {
        return array_map(static fn (FieldLayout $field): string => $field->config->name, $row->fields);
    }

    public function testDefaultLayoutIsOneVisibleFieldPerRow(): void
    {
        $layout = $this->resolver()->resolve(FormBlock::create($this->form()));

        self::assertSame(['title', 'body', 'active', 'status', 'kind', 'tags', 'address'], array_map(static fn (RowLayout $row): string => self::names($row)[0], $layout->rows));
        foreach ($layout->rows as $row) {
            self::assertCount(1, $row->fields);
            self::assertSame(Width::Full, $row->fields[0]->width);
        }
        self::assertSame([], $layout->rest);
        self::assertNull($layout->tabs);
    }

    public function testFilterLayoutIsOneCompactRow(): void
    {
        $layout = $this->resolver()->resolve(FormBlock::filter($this->form()));

        self::assertCount(1, $layout->rows);
        self::assertCount(7, $layout->rows[0]->fields);
        self::assertSame(Width::Quarter, $layout->rows[0]->fields[0]->width);
    }

    public function testRowWidths(): void
    {
        $block = FormBlock::create($this->form())->rows(
            Row::create('title', 'body'),
            Row::create('active', 'status', 'kind'),
            Row::create(Field::create('tags')->width(Width::TwoThirds), 'address.city'),
            Row::create(Field::create('address.street')->width(Width::Full)),
        );
        $rows = $this->resolver()->resolve($block)->rows;

        self::assertSame([Width::Half, Width::Half], array_map(static fn (FieldLayout $f): Width => $f->width, $rows[0]->fields));
        self::assertSame([Width::Third, Width::Third, Width::Third], array_map(static fn (FieldLayout $f): Width => $f->width, $rows[1]->fields));
        self::assertSame([Width::TwoThirds, Width::Third], array_map(static fn (FieldLayout $f): Width => $f->width, $rows[2]->fields));
        self::assertSame([Width::Full], array_map(static fn (FieldLayout $f): Width => $f->width, $rows[3]->fields));
    }

    public function testFieldWithoutRoomLeftIsFullWidth(): void
    {
        $rows = $this->resolver()->resolve(FormBlock::create($this->form())->rows(Row::create(Field::create('title')->width(Width::Full), 'body')))->rows;

        self::assertSame(Width::Full, $rows[0]->fields[1]->width);
    }

    public function testUnknownFieldListsAvailableFields(): void
    {
        $block = FormBlock::create($this->form())->rows('titel');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown form field "titel" in rows(): form "item" has no child "titel". Available fields: "title", "body", "active", "status", "kind", "tags", "address", "secret".');
        $this->resolver()->resolve($block);
    }

    public function testUnknownNestedFieldListsChildrenOfItsParent(): void
    {
        $block = TabbedFormBlock::create($this->form())->tab(Tab::create('main', 'Main')->rows('address.zip'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown form field "address.zip" in tab "main": field "address" has no child "zip". Available fields: "street", "city".');
        $this->resolver()->resolve($block);
    }

    public function testUnknownFieldConfiguredWithFieldIsRejected(): void
    {
        $block = FormBlock::create($this->form())->field(Field::create('nope'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown form field "nope" in field()');
        $this->resolver()->resolve($block);
    }

    public function testFieldPlacedTwiceIsRejected(): void
    {
        $block = TabbedFormBlock::create($this->form())
            ->header('title')
            ->tab(Tab::create('main', 'Main')->rows('body'), Tab::create('other', 'Other')->rows(Row::create('kind', 'title')));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Form field "title" is placed twice: in the header and in tab "other"');
        $this->resolver()->resolve($block);
    }

    public function testFieldPlacedTwiceInVerticalTabsIsRejected(): void
    {
        $block = TabbedFormBlock::create($this->form())->tab(
            Tab::create('main', 'Main')->tabs(VerticalTab::create('a', 'A')->rows('title'), VerticalTab::create('b', 'B')->rows('title')),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('placed twice: in tab "main" > "a" and in tab "main" > "b"');
        $this->resolver()->resolve($block);
    }

    public function testParentAndChildCannotBothBePlaced(): void
    {
        $block = FormBlock::create($this->form())->rows('address', 'address.city');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Form field "address.city" (rows()) is inside "address"');
        $this->resolver()->resolve($block);
    }

    public function testChildAndThenParentCannotBothBePlaced(): void
    {
        $block = FormBlock::create($this->form())->rows('address.city', 'address');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Form field "address" (rows()) contains "address.city"');
        $this->resolver()->resolve($block);
    }

    public function testFieldConfigurationAppliesToNamedRowsAndUnplacedFields(): void
    {
        $block = FormBlock::create($this->form())
            ->field('title', Field::create('title')->label('Name'))
            ->field(Field::create('body')->widget('code'))
            ->rows('title');
        $layout = $this->resolver()->resolve($block);

        self::assertSame('Name', $layout->rows[0]->fields[0]->label);
        self::assertCount(1, $layout->rest);
        self::assertSame('body', $layout->rest[0]->fields[0]->config->name);
        self::assertSame(WidgetRegistry::BUILTIN['code'], $layout->rest[0]->fields[0]->template);
    }

    public function testFieldConfiguredInRowAndWithFieldIsRejected(): void
    {
        $block = FormBlock::create($this->form())
            ->field(Field::create('title')->label('Name'))
            ->rows(Field::create('title')->help('Help'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Form field "title" is configured twice');
        $this->resolver()->resolve($block);
    }

    public function testFieldVarsAppendClassesAndTranslateLabels(): void
    {
        $block = FormBlock::create($this->form())->rows(
            Field::create('title')
                ->label(new TranslatableMessage('Item title'))
                ->help('Help text')
                ->attr(['class' => 'extra', 'data-a' => null, 'data-b' => 'b'])
                ->rowAttr(['class' => 'row-x']),
            Field::create('body')->label(false),
        );
        $rows = $this->resolver()->resolve($block)->rows;
        $title = $rows[0]->fields[0];

        self::assertSame('Item title', $title->label);
        self::assertSame('Help text', $title->help);
        self::assertSame(['class' => 'js-title extra', 'data-a' => false, 'data-b' => 'b'], $title->vars['attr']);
        self::assertSame(['class' => 'row-x'], $title->vars['row_attr']);
        self::assertSame('Item title', $title->vars['label']);
        self::assertSame('Item title', $title->vars['pr_label']);
        self::assertSame('Help text', $title->vars['pr_help']);
        self::assertFalse($rows[1]->fields[0]->vars['label']);
        self::assertFalse($rows[1]->fields[0]->label);
        self::assertArrayNotHasKey('attr', $rows[1]->fields[0]->vars);
    }

    public function testMergeAttributes(): void
    {
        self::assertSame(['class' => 'a b', 'x' => 'y'], FormLayoutResolver::mergeAttributes(['class' => 'a'], ['class' => 'b', 'x' => 'y']));
        self::assertSame(['class' => 'b'], FormLayoutResolver::mergeAttributes([], ['class' => 'b']));
        self::assertSame(['class' => false], FormLayoutResolver::mergeAttributes(['class' => 'a'], ['class' => null]));
        self::assertSame(['class' => 'a', 'id' => 'x'], FormLayoutResolver::mergeAttributes(['class' => 'a'], ['id' => 'x']));
    }

    public function testHiddenFieldsAreMarked(): void
    {
        $rows = $this->resolver()->resolve(FormBlock::create($this->form())->rows(Row::create('title', 'secret')))->rows;

        self::assertFalse($rows[0]->fields[0]->hidden);
        self::assertTrue($rows[0]->fields[1]->hidden);
    }

    public function testUnknownWidgetListsKnownWidgets(): void
    {
        $block = FormBlock::create($this->form())->rows(Field::create('title')->widget('editorjs'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown form widget "editorjs". Known widgets: "auto", "switch", "code", "choice_buttons", "collection", "rating"');
        $this->resolver()->resolve($block);
    }

    public function testApplicationWidgetTemplate(): void
    {
        $rows = $this->resolver()->resolve(FormBlock::create($this->form())->rows(Field::create('title')->widget('rating')))->rows;

        self::assertSame('rating.html.twig', $rows[0]->fields[0]->template);
    }

    public function testFieldTemplateWinsOverWidget(): void
    {
        $rows = $this->resolver()->resolve(FormBlock::create($this->form())->rows(Field::create('title')->widget('rating')->template('custom.html.twig')))->rows;

        self::assertSame('custom.html.twig', $rows[0]->fields[0]->template);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function widgetMismatches(): iterable
    {
        yield 'switch on text' => ['title', 'switch', 'needs a CheckboxType field'];
        yield 'code on compound' => ['address', 'code', 'needs a single-value field'];
        yield 'choice_buttons on collapsed choice' => ['kind', 'choice_buttons', '"expanded" => true'];
        yield 'collection on text' => ['body', 'collection', 'needs a CollectionType field'];
    }

    #[DataProvider('widgetMismatches')]
    public function testWidgetMustFitTheField(string $name, string $widget, string $message): void
    {
        $block = FormBlock::create($this->form())->rows(Field::create($name)->widget($widget));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $this->resolver()->resolve($block);
    }

    public function testBuiltinWidgetsFitTheirFields(): void
    {
        $rows = $this->resolver()->resolve(FormBlock::create($this->form())->rows(
            Field::create('active')->widget('switch'),
            Field::create('body')->widget('code'),
            Field::create('status')->widget('choice_buttons'),
            Field::create('tags')->widget('collection'),
        ))->rows;

        self::assertSame(WidgetRegistry::BUILTIN['switch'], $rows[0]->fields[0]->template);
        self::assertSame(WidgetRegistry::BUILTIN['collection'], $rows[3]->fields[0]->template);
    }

    /**
     * @param FormInterface<covariant mixed> $form
     */
    private function tabbedBlock(FormInterface $form): TabbedFormBlock
    {
        return TabbedFormBlock::create($form)
            ->id('profile')
            ->title('Profile')
            ->header('title')
            ->tab(
                Tab::create('main', 'Main')->rows('body'),
                Tab::create('more', 'More')->tabs(
                    VerticalTab::create('a', 'A')->rows('kind'),
                    VerticalTab::create('b', 'B')->rows('address.city'),
                ),
                TemplateTab::create('preview', 'Preview', 'preview.html.twig', ['x' => 1]),
                LinkTab::create('history', 'History', '/history'),
                LinkTab::create('hidden', 'Hidden', Action::link('Hidden', url: '/hidden')->visibleIf(static fn (): bool => false)),
            );
    }

    public function testTabsLayout(): void
    {
        $layout = $this->resolver()->resolve($this->tabbedBlock($this->form()));
        $group = $layout->tabs;

        self::assertInstanceOf(TabGroupLayout::class, $group);
        self::assertSame('profile-tabs', $group->id);
        self::assertSame(TabGroupLayout::HORIZONTAL, $group->orientation);
        self::assertTrue($group->hash);
        self::assertSame('Profile', $group->label);
        self::assertSame(['main', 'more', 'preview', 'history'], array_map(static fn (TabLayout $tab): string => $tab->id, $group->tabs));
        self::assertSame(['main', 'more', 'preview'], array_map(static fn (TabLayout $tab): string => $tab->id, $group->panels()));
        self::assertSame('profile-tabs-tab-main', $group->tabs[0]->tabDomId);
        self::assertSame('profile-tabs-panel-main', $group->tabs[0]->panelDomId);
        self::assertSame(TabLayout::KIND_TABS, $group->tabs[1]->kind);
        self::assertSame(TabLayout::KIND_TEMPLATE, $group->tabs[2]->kind);
        self::assertSame(['x' => 1], $group->tabs[2]->vars);
        self::assertSame('/history', $group->tabs[3]->url);
        self::assertTrue($group->tabs[3]->isLink());

        $sub = $group->tabs[1]->group;
        self::assertInstanceOf(TabGroupLayout::class, $sub);
        self::assertSame('profile-tabs-sub-more', $sub->id);
        self::assertSame(TabGroupLayout::VERTICAL, $sub->orientation);
        self::assertFalse($sub->hash);
        self::assertSame('profile-tabs-sub-more-tab-b', $sub->tabs[1]->tabDomId);

        self::assertSame('main', $group->selected()?->id);
        self::assertSame(['title'], self::names($layout->rows[0]));
    }

    public function testTabWithErrorsIsSelected(): void
    {
        $form = $this->form();
        $form->submit([]);
        $form->get('address')->get('city')->addError(new FormError('Required'));

        $group = $this->resolver()->resolve($this->tabbedBlock($form)->active('preview'))->tabs;
        self::assertInstanceOf(TabGroupLayout::class, $group);

        self::assertFalse($group->tabs[0]->hasErrors);
        self::assertTrue($group->tabs[1]->hasErrors);
        self::assertSame('more', $group->selected()?->id);
        $sub = $group->tabs[1]->group;
        self::assertInstanceOf(TabGroupLayout::class, $sub);
        self::assertSame('b', $sub->selected()?->id);
    }

    public function testActiveTabIsSelectedWithoutErrors(): void
    {
        $group = $this->resolver()->resolve($this->tabbedBlock($this->form())->active('preview'))->tabs;
        self::assertInstanceOf(TabGroupLayout::class, $group);
        self::assertSame('preview', $group->selected()?->id);

        $main = $group->tabs[0];
        $main->markErrors();
        self::assertSame($main, $group->selected());
    }

    public function testUnknownActiveTabIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('TabbedFormBlock::active("nope"): there is no such tab. Tabs with a panel: "main", "more", "preview".');
        $this->resolver()->resolve($this->tabbedBlock($this->form())->active('nope'));
    }

    public function testLinkTabCannotBeActive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a LinkTab has no panel');
        $this->resolver()->resolve($this->tabbedBlock($this->form())->active('history'));
    }

    public function testCollidingDomIdsAreRejected(): void
    {
        $block = TabbedFormBlock::create($this->form())->id('f')->tab(
            Tab::create('a', 'A')->tabs(VerticalTab::create('b', 'B')),
            Tab::create('a-tab-b', 'Other')->tabs(VerticalTab::create('c', 'C')),
        );
        // "f-tabs-sub-a" + "-tab-b" equals the sub-group id of nothing, but "f-tabs-sub-a-tab-b" is the group of tab "a-tab-b".

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('produces the DOM id');
        $this->resolver()->resolve($block);
    }

    public function testTabbedFormWithoutTabs(): void
    {
        $layout = $this->resolver()->resolve(TabbedFormBlock::create($this->form())->header('title'));

        self::assertNull($layout->tabs);
        self::assertCount(1, $layout->rows);
    }
}
