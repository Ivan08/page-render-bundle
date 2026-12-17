<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Form;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Action\Variant;
use PageRender\Block\FormBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\Field;
use PageRender\Form\Row;
use PageRender\Form\Width;
use PageRender\Tests\Fixtures\Form\ItemType;
use PageRender\Tests\Fixtures\Form\ProfileType;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use Symfony\Component\Form\FormInterface;
use Twig\Error\RuntimeError;

final class FormBlockRenderingTest extends FormTestCase
{
    protected function setUp(): void
    {
        $this->boot();
    }

    /**
     * @param FormInterface<covariant mixed> $form
     */
    private function csrfToken(FormInterface $form): string
    {
        $value = $form->createView()->children['_token']->vars['value'];
        self::assertIsString($value);

        return $value;
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testVerticalFormMarkup(): void
    {
        $block = FormBlock::create($this->createForm(ItemType::class, ['title' => 'Hello', 'tags' => ['php']]))
            ->id('item-form')
            ->title('Edit item')
            ->description('All fields');
        $crawler = $this->render($block);

        $section = $crawler->filter('section#item-form');
        self::assertCount(1, $section);
        self::assertSame('item-form-title', $section->attr('aria-labelledby'));
        self::assertSame('Edit item', $crawler->filter('h2#item-form-title')->text());
        self::assertSame('All fields', $crawler->filter('section p')->first()->text());

        $form = $crawler->filter('form[name="item"]');
        self::assertCount(1, $form);
        self::assertSame('post', $form->attr('method'));

        // Label with the required marker, help linked with aria-describedby, FormType classes kept.
        $label = $crawler->filter('label[for="item_title"]');
        self::assertCount(1, $label);
        self::assertStringContainsString('Title', $label->text());
        self::assertCount(1, $label->filter('span[aria-hidden="true"]'));
        self::assertSame('*', $label->filter('span[aria-hidden="true"]')->text());
        $input = $crawler->filter('input#item_title');
        self::assertSame('Hello', $input->attr('value'));
        self::assertSame('item_title_help', $input->attr('aria-describedby'));
        self::assertNull($input->attr('aria-invalid'));
        $classes = explode(' ', (string) $input->attr('class'));
        self::assertContains('js-title', $classes);
        self::assertContains('rounded-lg', $classes);
        self::assertSame('Item title', $input->attr('placeholder'));
        self::assertSame('Shown in lists', $crawler->filter('#item_title_help')->text());

        // Optional fields have no marker.
        self::assertCount(0, $crawler->filter('label[for="item_description"] span[aria-hidden="true"]'));

        // Expanded choice: fieldset + legend, radio list with one label per option.
        $fieldset = $crawler->filter('fieldset')->reduce(static fn ($node): bool => str_contains($node->filter('legend')->text(''), 'Status'));
        self::assertCount(1, $fieldset);
        self::assertCount(3, $fieldset->filter('input[type="radio"][name="item[status]"]'));
        self::assertCount(1, $crawler->filter('label[for="item_status_1"]'));

        // Checkbox: input first, label once.
        self::assertCount(1, $crawler->filter('label[for="item_active"]'));
        self::assertCount(1, $crawler->filter('input[type="checkbox"]#item_active'));
        self::assertSame('Active', $crawler->filter('label[for="item_active"]')->text());

        // 6 checkboxes: "select all / none" buttons.
        $group = $crawler->filter('[data-pr-check-group]');
        self::assertCount(1, $group);
        self::assertSame('item_tags', $group->attr('id'));
        self::assertCount(1, $group->filter('button[type="button"][data-pr-check-all]'));
        self::assertCount(1, $group->filter('button[type="button"][data-pr-check-none]'));
        self::assertSame('checked', $crawler->filter('#item_tags_0')->attr('checked'));

        // Date input and hidden field (no grid cell).
        self::assertCount(1, $crawler->filter('input[type="date"]#item_publishedAt'));
        self::assertCount(1, $crawler->filter('input[type="hidden"]#item_ref'));
        self::assertCount(0, $crawler->filter('div.col-span-12 > input#item_ref'));

        // Every field in its own full-width row by default.
        self::assertCount(7, $crawler->filter('form .grid.grid-cols-12'));

        // Footer.
        $submit = $crawler->filter('form button[type="submit"]');
        self::assertCount(1, $submit);
        self::assertSame($this->trans('action.save'), $submit->text());
        self::assertStringContainsString('bg-brand-500', (string) $submit->attr('class'));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testRowsWidthsAndRowAttributes(): void
    {
        $block = FormBlock::create($this->createForm(ItemType::class))
            ->rows(
                Row::create('title', Field::create('priority')->width(Width::Third))->attr(['class' => 'items-end', 'data-controller' => 'item']),
                Row::create('description'),
            );
        $crawler = $this->render($block);

        $row = $crawler->filter('div[data-controller="item"]');
        self::assertCount(1, $row);
        self::assertStringContainsString('grid-cols-12', (string) $row->attr('class'));
        self::assertStringContainsString('items-end', (string) $row->attr('class'));
        $cells = $row->children();
        self::assertCount(2, $cells);
        self::assertStringContainsString('md:col-span-8', (string) $cells->eq(0)->attr('class'));
        self::assertStringContainsString('md:col-span-4', (string) $cells->eq(1)->attr('class'));
        self::assertStringContainsString('col-span-12', (string) $cells->eq(0)->attr('class'));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testFieldConfigurationOverridesFormTypeOptions(): void
    {
        $block = FormBlock::create($this->createForm(ItemType::class))
            ->rows(
                Field::create('title')->label('Name')->help('Visible name')->attr(['class' => 'extra', 'data-x' => 'y'])->rowAttr(['class' => 'title-row']),
                Field::create('description')->label(false)->attr(['aria-label' => 'Description']),
            );
        $crawler = $this->render($block);

        self::assertStringContainsString('Name', $crawler->filter('label[for="item_title"]')->text());
        self::assertSame('Visible name', $crawler->filter('#item_title_help')->text());
        $classes = explode(' ', (string) $crawler->filter('#item_title')->attr('class'));
        self::assertContains('js-title', $classes);
        self::assertContains('extra', $classes);
        self::assertContains('rounded-lg', $classes);
        self::assertSame('y', $crawler->filter('#item_title')->attr('data-x'));
        self::assertCount(1, $crawler->filter('div.title-row label[for="item_title"]'));
        self::assertCount(0, $crawler->filter('label[for="item_description"]'));
        self::assertSame('Description', $crawler->filter('#item_description')->attr('aria-label'));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testInvalidSubmitShowsFieldAndRootErrors(): void
    {
        $form = $this->createForm(ProfileType::class);
        $form->submit(['name' => '', 'email' => 'not-an-email', '_token' => 'forged']);
        self::assertFalse($form->isValid());

        $crawler = $this->render(FormBlock::create($form));

        $alert = $crawler->filter('form [role="alert"]');
        self::assertCount(1, $alert);
        self::assertStringContainsString($this->trans('form.errors_title'), $alert->text());
        // CSRF error of the root form, with an id.
        self::assertCount(1, $alert->filter('li#profile_error1'));

        $name = $crawler->filter('#profile_name');
        self::assertSame('true', $name->attr('aria-invalid'));
        self::assertSame('profile_name_error1', $name->attr('aria-describedby'));
        self::assertCount(1, $crawler->filter('li#profile_name_error1'));
        self::assertStringContainsString('border-error-300', (string) $name->attr('class'));

        $email = $crawler->filter('#profile_email');
        self::assertSame('true', $email->attr('aria-invalid'));
        self::assertCount(1, $crawler->filter('li#profile_email_error1'));

        // Nested compound field.
        self::assertSame('true', $crawler->filter('#profile_address_city')->attr('aria-invalid'));
    }

    public function testInvalidSubmitWithoutRootErrorsStillShowsTheAlert(): void
    {
        $token = $this->csrfToken($this->createForm(ProfileType::class));
        $form = $this->createForm(ProfileType::class);
        $form->submit(['name' => '', '_token' => $token, 'address' => ['city' => 'Paris'], 'seoTitle' => 'x', 'notes' => 'x']);
        self::assertTrue($form->isSubmitted());
        self::assertCount(0, $form->getErrors());
        self::assertFalse($form->isValid());

        $crawler = $this->render(FormBlock::create($form));
        $alert = $crawler->filter('[role="alert"]');
        self::assertCount(1, $alert);
        self::assertCount(0, $alert->filter('li'));
    }

    public function testValidFormHasNoAlert(): void
    {
        $crawler = $this->render(FormBlock::create($this->createForm(ProfileType::class)));
        self::assertCount(0, $crawler->filter('[role="alert"]'));
    }

    public function testUnplacedFieldsAreRenderedAtTheEndWithTheToken(): void
    {
        $block = FormBlock::create($this->createForm(ProfileType::class))
            ->field(Field::create('bio')->label('Biography'))
            ->rows(Row::create('name', 'email'));
        $html = $this->renderBlock($block);
        $crawler = $this->crawler($html);

        self::assertCount(1, $crawler->filter('input[name="profile[_token]"]'));
        self::assertCount(1, $crawler->filter('input[name="profile[internal]"]'));
        foreach (['name', 'email', 'bio', 'active', 'address_street', 'address_city', 'seoTitle', 'seoDescription', 'notes'] as $id) {
            self::assertCount(1, $crawler->filter('#profile_'.$id), $id);
        }
        self::assertStringContainsString('Biography', $crawler->filter('label[for="profile_bio"]')->text());
        // Order: rows, configured fields, form_rest().
        self::assertLessThan(strpos($html, 'id="profile_bio"'), strpos($html, 'id="profile_email"'));
        self::assertLessThan(strpos($html, 'id="profile_active"'), strpos($html, 'id="profile_bio"'));
        self::assertLessThan(strpos($html, 'name="profile[_token]"'), strpos($html, 'id="profile_seoTitle"'));
    }

    public function testFieldTemplate(): void
    {
        $block = FormBlock::create($this->createForm(ItemType::class))->rows(Field::create('title')->template('form/custom_field.html.twig'));
        $crawler = $this->render($block);

        self::assertCount(1, $crawler->filter('div.custom-field[data-field="title"] input#item_title'));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testSubmitConfiguration(): void
    {
        $crawler = $this->render(FormBlock::create($this->createForm(ItemType::class))->submit('Publish', Variant::Success));
        $submit = $crawler->filter('button[type="submit"]');
        self::assertSame('Publish', $submit->text());
        self::assertStringContainsString('bg-success-500', (string) $submit->attr('class'));

        $crawler = $this->render(FormBlock::create($this->createForm(ItemType::class))->noSubmit());
        self::assertCount(0, $crawler->filter('button[type="submit"]'));
    }

    public function testFooterActionsAreNeverNestedForms(): void
    {
        $block = FormBlock::create($this->createForm(ProfileType::class))
            ->secondary(Action::delete('test_form_delete', ['id' => 5])->confirm('Delete?'))
            ->secondary(Dropdown::create('More')->add(Action::link('History', 'test_form_history', ['id' => 5])))
            ->cancel(Action::cancel('test_form_index'));
        $html = $this->renderBlock($block);
        $crawler = $this->crawler($html);

        self::assertNoNestedForms($html);
        self::assertFormButtonsPointOutside($crawler);
        self::assertCount(2, $crawler->filter('form'));

        $deleteButton = $crawler->filter('form[name="profile"] button[form]');
        self::assertCount(1, $deleteButton);
        $deleteForm = $crawler->filter('form#'.$deleteButton->attr('form'));
        self::assertSame('post', strtolower((string) $deleteForm->attr('method')));
        self::assertSame('/test-form/5/delete', $deleteForm->attr('action'));
        self::assertCount(1, $deleteForm->filter('input[type="hidden"][name="_token"]'));
        // The standalone form comes after the main form.
        self::assertLessThan(strpos($html, 'id="'.$deleteButton->attr('form').'"'), strpos($html, '</form>'));

        // GET actions are links inside the form.
        self::assertCount(1, $crawler->filter('form[name="profile"] a[href="/test-form"]'));
        self::assertCount(1, $crawler->filter('form[name="profile"] a[href="/test-form/5/history"]'));

        // Exactly one CSRF token of the form.
        self::assertCount(1, $crawler->filter('input[name="profile[_token]"]'));
    }

    public function testFormViewIsCreatedOnce(): void
    {
        $block = FormBlock::create($this->createForm(ItemType::class));
        $view = $block->getFormView();
        $this->renderBlock($block);

        self::assertSame($view, $block->getFormView());
        self::assertTrue($view->isRendered());
    }

    public function testFormBuiltFromAView(): void
    {
        $view = $this->createForm(ItemType::class)->createView();
        $crawler = $this->render(FormBlock::create($view));

        self::assertCount(1, $crawler->filter('form[name="item"] #item_title'));
    }

    public function testUnknownFieldIsReportedWithTheAvailableFields(): void
    {
        $block = FormBlock::create($this->createForm(ItemType::class))->rows('titel');

        try {
            $this->renderBlock($block);
            self::fail('An exception was expected.');
        } catch (RuntimeError $error) {
            $previous = $error->getPrevious();
            self::assertInstanceOf(InvalidArgumentException::class, $previous);
            self::assertStringContainsString('Unknown form field "titel"', $previous->getMessage());
            self::assertStringContainsString('"title", "description", "status"', $previous->getMessage());
        }
    }

    private function trans(string $key): string
    {
        $translator = $this->service('translator');
        \assert($translator instanceof \Symfony\Contracts\Translation\TranslatorInterface);

        return $translator->trans($key, [], 'PageRenderBundle');
    }
}
