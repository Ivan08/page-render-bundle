<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Form;

use PageRender\Block\FormBlock;
use PageRender\Form\Field;
use PageRender\Tests\Fixtures\Form\ItemType;
use PageRender\Tests\Fixtures\Form\StarsType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\AbstractRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\ButtonType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RangeType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormRenderer;

final class FormThemeTest extends FormTestCase
{
    protected function setUp(): void
    {
        $this->boot();
    }

    /**
     * Simulates "twig.form_themes" of an application: must be called before the first form is rendered.
     *
     * @param list<string> $themes
     */
    private function setGlobalThemes(array $themes): void
    {
        $engine = $this->twig()->getRuntime(FormRenderer::class)->getEngine();
        \assert($engine instanceof AbstractRendererEngine);
        new \ReflectionProperty(AbstractRendererEngine::class, 'defaultThemes')->setValue($engine, $themes);
        $engine->reset();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function globalThemes(): iterable
    {
        yield 'bootstrap 5' => ['bootstrap_5_layout.html.twig'];
        yield 'tailwind 2' => ['tailwind_2_layout.html.twig'];
        yield 'daisyui 5' => ['daisyui_5_layout.html.twig'];
        yield 'form_div_layout' => ['form_div_layout.html.twig'];
    }

    #[DataProvider('globalThemes')]
    public function testWorksOnTopOfGlobalApplicationThemes(string $globalTheme): void
    {
        if (!$this->twig()->getLoader()->exists($globalTheme)) {
            self::markTestSkipped(\sprintf('The installed symfony/twig-bridge does not ship "%s".', $globalTheme));
        }
        $this->setGlobalThemes(['form_div_layout.html.twig', $globalTheme, 'form/app_theme.html.twig']);
        $form = $this->formFactory()->createNamedBuilder('item', ItemType::class)->add('stars', StarsType::class, ['data' => 4])->getForm();
        $crawler = $this->render(FormBlock::create($form));

        // Block of a custom FormType from the application theme.
        self::assertCount(1, $crawler->filter('span.app-stars > input#item_stars[value="4"]'));
        self::assertCount(1, $crawler->filter('label[for="item_stars"]'));

        // Standard types keep the PageRender markup, not the Bootstrap one.
        $title = $crawler->filter('#item_title');
        self::assertStringContainsString('rounded-lg', (string) $title->attr('class'));
        self::assertStringNotContainsString('form-control', (string) $title->attr('class'));
        self::assertCount(1, $crawler->filter('label[for="item_active"]'));
        self::assertStringNotContainsString('form-check-input', (string) $crawler->filter('#item_active')->attr('class'));
        self::assertCount(0, $crawler->filter('.form-check, .form-label, .form-control, .form-select, .form-check-input, .form-text, .checkbox, .input, .select, .fieldset-legend'));
        self::assertCount(1, $crawler->filter('#item_active ~ label[for="item_active"]'));
        self::assertCount(1, $crawler->filter('[data-pr-check-group]'));
        self::assertSame('item_title_help', $title->attr('aria-describedby'));
    }

    public function testCanBeUsedAsTheGlobalTheme(): void
    {
        $this->setGlobalThemes(['@PageRender/form/theme.html.twig']);
        $html = $this->renderString('{{ form(form) }}', ['form' => $this->createForm(ItemType::class)->createView()]);
        $crawler = $this->crawler($html);

        self::assertStringContainsString('rounded-lg', (string) $crawler->filter('#item_title')->attr('class'));
        self::assertCount(1, $crawler->filter('label[for="item_active"]'));
        self::assertCount(1, $crawler->filter('label[for="item_title"] span[aria-hidden="true"]'));
        self::assertCount(2, $crawler->filter('fieldset > legend'));
    }

    public function testSpecialTypes(): void
    {
        $form = $this->formFactory()->createNamedBuilder('special', FormType::class, null, ['csrf_protection' => false])
            ->add('password', RepeatedType::class, ['type' => PasswordType::class, 'first_options' => ['label' => 'Password'], 'second_options' => ['label' => 'Repeat']])
            ->add('avatar', FileType::class, ['required' => false])
            ->add('birthday', DateType::class, ['widget' => 'choice', 'years' => [2000, 2001]])
            ->add('alarm', TimeType::class, ['widget' => 'choice'])
            ->add('startsAt', DateTimeType::class, ['widget' => 'single_text'])
            ->add('price', MoneyType::class, ['currency' => 'EUR'])
            ->add('volume', RangeType::class)
            ->add('color', ColorType::class)
            ->add('few', ChoiceType::class, ['choices' => ['A' => 'a', 'B' => 'b'], 'expanded' => true, 'multiple' => true])
            ->add('save', SubmitType::class)
            ->add('preview', ButtonType::class)
            ->getForm();
        $crawler = $this->render(FormBlock::create($form)->noSubmit());

        // Repeated: a fieldset with two labelled inputs.
        self::assertCount(1, $crawler->filter('label[for="special_password_first"]'));
        self::assertStringStartsWith('Repeat', $crawler->filter('label[for="special_password_second"]')->text());
        self::assertCount(1, $crawler->filter('input[type="password"]#special_password_second'));

        // File input styled as a file input.
        self::assertStringContainsString('file:', (string) $crawler->filter('input[type="file"]#special_avatar')->attr('class'));
        self::assertSame('multipart/form-data', $crawler->filter('form')->attr('enctype'));

        // Dates as selects: a fieldset with a legend, the selects on one line.
        $birthday = $crawler->filter('#special_birthday');
        self::assertStringContainsString('flex', (string) $birthday->attr('class'));
        self::assertCount(3, $birthday->filter('select'));
        self::assertCount(1, $crawler->filter('legend')->reduce(static fn ($legend): bool => str_contains($legend->text(), 'Birthday')));
        self::assertCount(2, $crawler->filter('#special_alarm select'));
        self::assertCount(1, $crawler->filter('input[type="datetime-local"]#special_startsAt'));

        // Money keeps its currency symbol next to the input.
        self::assertStringContainsString('€', $crawler->filter('#special_price')->ancestors()->first()->text());

        self::assertCount(1, $crawler->filter('input[type="range"]#special_volume'));
        self::assertCount(1, $crawler->filter('input[type="color"]#special_color'));

        // 2 checkboxes: no "select all" buttons.
        self::assertCount(0, $crawler->filter('[data-pr-check-group]'));
        self::assertCount(2, $crawler->filter('#special_few input[type="checkbox"]'));

        // Buttons of the FormType are styled as buttons.
        self::assertStringContainsString('bg-brand-500', (string) $crawler->filter('button#special_save')->attr('class'));
        self::assertSame('submit', $crawler->filter('button#special_save')->attr('type'));
        self::assertStringNotContainsString('bg-brand-500', (string) $crawler->filter('button#special_preview')->attr('class'));
        self::assertStringContainsString('rounded-lg', (string) $crawler->filter('button#special_preview')->attr('class'));
    }

    public function testCheckAllCanBeForcedOrDisabled(): void
    {
        $form = $this->createForm(ItemType::class);
        $crawler = $this->render(FormBlock::create($form)->rows(Field::create('tags')->attr(['data-x' => '1'])));
        self::assertCount(1, $crawler->filter('[data-pr-check-group]'));

        $view = $this->createForm(ItemType::class)->createView();
        $html = $this->renderString(
            '{% form_theme form "@PageRender/form/theme.html.twig" %}{{ form_row(form.tags, {pr_check_all: false}) }}{{ form_row(form.status) }}',
            ['form' => $view],
        );
        self::assertCount(0, $this->crawler($html)->filter('[data-pr-check-group]'));
        // Radios never get the buttons.
        self::assertCount(0, $this->crawler($html)->filter('[data-pr-check-all]'));
    }

    public function testClassesAreAppendedToTheFormTypeClasses(): void
    {
        $view = $this->createForm(ItemType::class)->createView();
        $html = $this->renderString(
            '{% form_theme form "@PageRender/form/theme.html.twig" %}{{ form_row(form.title, {attr: {class: "mine"}, label_attr: {class: "lbl"}, row_attr: {class: "r"}}) }}{{ form_row(form.active) }}{{ form_rest(form) }}',
            ['form' => $view],
        );
        $crawler = $this->crawler($html);

        $classes = explode(' ', (string) $crawler->filter('#item_title')->attr('class'));
        self::assertContains('mine', $classes);
        self::assertContains('rounded-lg', $classes);
        $label = explode(' ', (string) $crawler->filter('label[for="item_title"]')->attr('class'));
        self::assertContains('lbl', $label);
        self::assertContains('required', $label);
        self::assertContains('text-sm', $label);
        self::assertCount(1, $crawler->filter('div.r > label[for="item_title"]'));
        self::assertCount(1, $crawler->filter('label[for="item_active"]'));
    }
}
