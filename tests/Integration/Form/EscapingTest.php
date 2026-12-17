<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Form;

use PageRender\Action\Action;
use PageRender\Block\FormBlock;
use PageRender\Block\TabbedFormBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\Field;
use PageRender\Form\LinkTab;
use PageRender\Form\Row;
use PageRender\Form\Tab;
use PageRender\Form\TemplateTab;
use PageRender\Tests\Fixtures\Form\FilterType;
use PageRender\Tests\Fixtures\Form\TeamType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;

/**
 * Data reaching the HTML of form blocks is escaped: labels, help, values, errors, tab labels, template variables,
 * query parameters reflected by filters, collection prototypes, attributes.
 */
final class EscapingTest extends FormTestCase
{
    private const string SCRIPT = '<script>alert(1)</script>';
    private const string ATTRIBUTE = '"><svg onload=alert(1)>';
    private const string URL = 'javascript:alert(1)';
    private const string COMMENT = '<!--<script>';

    private static function assertSafe(string $html): void
    {
        self::assertStringNotContainsStringIgnoringCase('<script', $html);
        self::assertStringNotContainsStringIgnoringCase('<svg onload', $html);
        self::assertStringNotContainsString('<!--', $html);
        self::assertStringNotContainsStringIgnoringCase('href="javascript:', $html);
        self::assertStringNotContainsStringIgnoringCase('action="javascript:', $html);
    }

    /**
     * @return FormInterface<covariant mixed>
     */
    private function hostileForm(): FormInterface
    {
        $form = $this->formFactory()->createNamedBuilder('hostile', FormType::class, [
            'title' => self::ATTRIBUTE,
            'choice' => 'a',
            'tags' => [self::SCRIPT],
        ], ['csrf_protection' => false])
            ->add('title', TextType::class, [
                'label' => self::SCRIPT,
                'help' => self::COMMENT,
                'attr' => ['placeholder' => self::ATTRIBUTE, 'data-x' => self::URL],
                'label_attr' => ['title' => self::ATTRIBUTE],
                'row_attr' => ['data-row' => self::ATTRIBUTE],
            ])
            ->add('choice', ChoiceType::class, [
                'choices' => [self::SCRIPT => 'a', self::ATTRIBUTE => self::ATTRIBUTE],
                'expanded' => true,
                'label' => self::COMMENT,
            ])
            ->add('select', ChoiceType::class, ['choices' => [self::COMMENT => 'x'], 'placeholder' => self::SCRIPT, 'required' => false])
            ->add('tags', \Symfony\Component\Form\Extension\Core\Type\CollectionType::class, [
                'entry_type' => TextType::class,
                'entry_options' => ['label' => self::SCRIPT, 'attr' => ['placeholder' => self::ATTRIBUTE]],
                'allow_add' => true,
                'allow_delete' => true,
            ])
            ->getForm();
        $form->submit(['title' => self::ATTRIBUTE, 'choice' => 'a', 'tags' => [self::SCRIPT]]);
        $form->addError(new FormError(self::SCRIPT));
        $form->get('title')->addError(new FormError(self::ATTRIBUTE));

        return $form;
    }

    public function testFormBlock(): void
    {
        $this->boot();
        $block = FormBlock::create($this->hostileForm())
            ->title(self::SCRIPT)
            ->description(self::COMMENT)
            ->submit(self::ATTRIBUTE)
            ->cancel(Action::link(self::SCRIPT, url: '/test-form?q='.rawurlencode(self::ATTRIBUTE)))
            ->secondary(Action::post(self::ATTRIBUTE, url: '/test-form/1/delete')->confirm(self::SCRIPT))
            ->rows(
                Row::create(Field::create('title')->help(self::SCRIPT)->attr(['data-y' => self::ATTRIBUTE])->rowAttr(['data-z' => self::ATTRIBUTE]))->attr(['data-row' => self::ATTRIBUTE]),
                Field::create('choice')->widget('choice_buttons')->label(self::ATTRIBUTE),
                'select',
                'tags',
            );
        $html = $this->renderBlock($block);
        self::assertSafe($html);
        $crawler = $this->crawler($html);

        self::assertSame(self::SCRIPT, $crawler->filter('h2')->text());
        self::assertSame(self::ATTRIBUTE, $crawler->filter('#hostile_title')->attr('value'));
        self::assertSame(self::ATTRIBUTE, $crawler->filter('#hostile_title')->attr('placeholder'));
        self::assertSame(self::ATTRIBUTE, $crawler->filter('[data-row]')->first()->attr('data-row'));
        self::assertSame(self::SCRIPT, $crawler->filter('#hostile_title_help')->text());
        self::assertSame(self::ATTRIBUTE, $crawler->filter('#hostile_title_error1')->text());
        self::assertSame(self::SCRIPT, $crawler->filter('#hostile_error1')->text());
        self::assertSame(self::ATTRIBUTE, $crawler->filter('button[type="submit"]:not([form])')->text());
        self::assertCount(0, $crawler->filter('[onload], script, a[href^="javascript"]'));

        // The prototype is markup of the theme in a <template> (no HTML in an attribute): its data is escaped like
        // the rest of the page (assertSafe() above covers it) and comes back as text.
        $collection = $crawler->filter('#hostile_tags');
        self::assertNull($collection->attr('data-prototype'));
        $prototype = $collection->children('template[data-pr-collection-prototype]');
        self::assertCount(1, $prototype);
        self::assertStringContainsString(self::SCRIPT, $prototype->filter('label')->text());
        self::assertSame(self::ATTRIBUTE, $prototype->filter('input')->attr('placeholder'));
        self::assertCount(0, $prototype->filter('script, svg[onload], [onload]'));
    }

    public function testTabbedFormBlock(): void
    {
        $this->boot();
        $block = TabbedFormBlock::create($this->hostileForm())
            ->title(self::ATTRIBUTE)
            ->tab(
                Tab::create('main', self::SCRIPT)->rows('title', 'choice'),
                TemplateTab::create('preview', self::ATTRIBUTE, 'form/greeting_tab.html.twig', ['greeting' => self::SCRIPT.self::COMMENT]),
                LinkTab::create('history', self::COMMENT, Action::link('History', url: '/test-form?x='.rawurlencode(self::ATTRIBUTE))),
            );

        $html = $this->renderBlock($block);
        self::assertSafe($html);
        $crawler = $this->crawler($html);

        self::assertSame(self::SCRIPT, $crawler->filter('[data-pr-tab="main"] span')->first()->text());
        self::assertSame(self::ATTRIBUTE, $crawler->filter('[role="tablist"]')->attr('aria-label'));
        self::assertSame(self::SCRIPT.self::COMMENT, $crawler->filter('p.greeting')->text());
        self::assertStringContainsString(self::COMMENT, $crawler->filter('a[role="tab"]')->text());
        self::assertCount(0, $crawler->filter('[onload], script, a[href^="javascript"]'));
    }

    public function testFilterReflectsQueryParametersSafely(): void
    {
        $this->boot([], '/test-form', [
            'filter' => ['q' => self::ATTRIBUTE],
            'sort' => self::ATTRIBUTE,
            self::SCRIPT => self::COMMENT,
            'url' => self::URL,
        ]);
        $form = $this->createForm(FilterType::class, null, [], 'filter');
        \assert(null !== $this->request);
        $form->handleRequest($this->request);

        $html = $this->renderBlock(FormBlock::filter($form)->title(self::SCRIPT));
        self::assertSafe($html);
        $crawler = $this->crawler($html);

        self::assertSame(self::ATTRIBUTE, $crawler->filter('#filter_q')->attr('value'));
        self::assertSame(self::ATTRIBUTE, $crawler->filter('input[type="hidden"][name="sort"]')->attr('value'));
        self::assertSame(self::COMMENT, $crawler->filter('input[type="hidden"]')->reduce(static fn ($input): bool => self::SCRIPT === $input->attr('name'))->attr('value'));
        self::assertCount(0, $crawler->filter('[onload], script, a[href^="javascript"]'));
    }

    public function testCollectionAndChoiceDataAreEscaped(): void
    {
        $this->boot();
        $form = $this->createForm(TeamType::class, ['tags' => [self::ATTRIBUTE, self::SCRIPT]], [], 'team');
        $html = $this->renderBlock(FormBlock::create($form)->rows(Field::create('tags')->label(self::COMMENT)));

        self::assertSafe($html);
        self::assertSame(self::SCRIPT, $this->crawler($html)->filter('#team_tags_1')->attr('value'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeUrls(): iterable
    {
        yield 'javascript' => [self::URL];
        yield 'uppercase' => ['JAVASCRIPT:alert(1)'];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
    }

    public function testUnsafeActionUrlsAreRejected(): void
    {
        $this->boot();
        $block = TabbedFormBlock::create($this->createForm(FilterType::class))
            ->tab(Tab::create('main', 'Main')->rows('q'), LinkTab::create('x', 'X', Action::link('X', url: self::URL)));

        $this->expectException(\Twig\Error\RuntimeError::class);
        $this->expectExceptionMessage('Unsafe action URL');
        $this->renderBlock($block);
    }

    #[DataProvider('unsafeUrls')]
    public function testUnsafeUrlsAreRejectedWhenBuilt(string $url): void
    {
        $this->boot();
        try {
            LinkTab::create('a', 'A', $url);
            self::fail('LinkTab accepted an unsafe URL.');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);
        FormBlock::create($this->createForm(FilterType::class))->reset($url);
    }
}
