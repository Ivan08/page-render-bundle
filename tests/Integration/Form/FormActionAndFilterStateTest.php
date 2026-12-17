<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Form;

use PageRender\Block\FormBlock;
use PageRender\Block\TabbedFormBlock;
use PageRender\Block\TableBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\Field;
use PageRender\Form\Row;
use PageRender\Form\Tab;
use PageRender\Page\Page;
use PageRender\Pagination\Pagination;
use PageRender\Rendering\PageRenderer;
use PageRender\Tests\Fixtures\Form\FilterType;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Form action (current URL, so forms work inside lazy Turbo frames), the guarded reset link, the active filter
 * counter of compound fields and nameless filters.
 */
final class FormActionAndFilterStateTest extends FormTestCase
{
    /**
     * @param array<string, mixed> $options
     *
     * @return FormInterface<covariant mixed>
     */
    private function namelessFilter(array $options): FormInterface
    {
        return $this->formFactory()->createNamedBuilder('', FormType::class, null, $options + ['csrf_protection' => false])
            ->add('q', SearchType::class, ['required' => false])
            ->getForm();
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return FormInterface<covariant mixed>
     */
    private function postForm(array $options = []): FormInterface
    {
        return $this->formFactory()->createNamedBuilder('item', FormType::class, null, $options)
            ->add('name', TextType::class)
            ->add('notes', TextType::class, ['required' => false])
            ->getForm();
    }

    /**
     * Pushes a request built from a raw REQUEST_URI (as php-fpm passes it), without router normalisation.
     *
     * @param array<string, mixed> $query
     */
    private function pushRawRequest(string $requestUri, array $query = []): Request
    {
        $request = new Request($query, [], [], [], [], ['REQUEST_URI' => $requestUri, 'HTTP_HOST' => 'admin.example', 'SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => '/var/www/public/index.php']);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack = $this->service('request_stack');
        \assert($stack instanceof RequestStack);
        $stack->push($request);
        $this->request = $request;

        return $request;
    }

    private static function counter(Crawler $crawler): ?string
    {
        $counter = $crawler->filter('summary .sr-only');

        return 0 === $counter->count() ? null : trim((string) preg_replace('/\D+/', '', $counter->ancestors()->first()->text()));
    }

    public function testFilterInALazyFrameSubmitsToTheFrameUrl(): void
    {
        // A lazy tab frame request: the document is the host page, so the form must name the frame page explicitly.
        $this->boot([], '/items/1/log', ['sort' => 'name']);
        $form = $this->createForm(FilterType::class, null, [], 'filter');
        \assert(null !== $this->request);
        $form->handleRequest($this->request);

        $crawler = $this->render(FormBlock::filter($form));

        $htmlForm = $crawler->filter('form[name="filter"]');
        // GET: the query of the action is replaced by the form fields; other parameters travel as hidden inputs.
        self::assertSame('/items/1/log', $htmlForm->attr('action'));
        self::assertSame('name', $htmlForm->filter('input[type="hidden"][name="sort"]')->attr('value'));
        self::assertSame('/items/1/log?sort=name', $htmlForm->filter('a')->attr('href'));
    }

    public function testPostFormSubmitsToTheCurrentUrlWithItsQuery(): void
    {
        $this->boot([], '/items/1/edit', ['return' => '/items?page=2']);

        $crawler = $this->render(FormBlock::create($this->postForm()));
        self::assertSame('/items/1/edit?return=%2Fitems%3Fpage%3D2', $crawler->filter('form[name="item"]')->attr('action'));

        $tabbed = $this->render(TabbedFormBlock::create($this->postForm())->tab(Tab::create('main', 'Main')->rows('name')));
        self::assertSame('/items/1/edit?return=%2Fitems%3Fpage%3D2', $tabbed->filter('form[name="item"]')->attr('action'));
    }

    public function testExplicitFormActionIsKept(): void
    {
        $this->boot([], '/items/1/edit');

        $crawler = $this->render(FormBlock::create($this->postForm(['action' => '/items/1/save'])));
        self::assertSame('/items/1/save', $crawler->filter('form[name="item"]')->attr('action'));
    }

    public function testNoRequestRendersNoAction(): void
    {
        $this->bootKernel();
        $view = $this->postForm(['csrf_protection' => false])->createView();

        $crawler = $this->render(FormBlock::create($view));
        self::assertNull($crawler->filter('form[name="item"]')->attr('action'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function protocolRelativeUris(): iterable
    {
        yield 'double slash' => ['//evil.example/items'];
        yield 'slash backslash' => ['/\evil.example/items'];
        yield 'slash backslash slash' => ['/\/evil.example/items'];
    }

    /**
     * A catch-all route can render a filter for "//evil.example/items": no link or action may point to another host.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('protocolRelativeUris')]
    public function testResetLinkAndActionAreNeverProtocolRelative(string $path): void
    {
        $this->bootKernel();
        $request = $this->pushRawRequest($path.'?filter%5Bq%5D=a&sort=name', ['filter' => ['q' => 'a'], 'sort' => 'name']);
        $filter = $this->createForm(FilterType::class, null, [], 'filter');
        $filter->handleRequest($request);

        $crawler = $this->render(FormBlock::filter($filter));
        $htmlForm = $crawler->filter('form[name="filter"]');
        self::assertSame('/evil.example/items?sort=name', $htmlForm->filter('a')->attr('href'));
        self::assertSame('/evil.example/items', $htmlForm->attr('action'));

        $post = $this->render(FormBlock::create($this->postForm())->reset(true));
        $postForm = $post->filter('form[name="item"]');
        self::assertSame('/evil.example/items?filter%5Bq%5D=a&sort=name', $postForm->attr('action'));
        self::assertSame('/evil.example/items?filter%5Bq%5D=a&sort=name', $postForm->filter('a')->attr('href'));
    }

    /**
     * @return FormInterface<covariant mixed>
     */
    private function rangeFilter(): FormInterface
    {
        $price = $this->formFactory()->createNamedBuilder('price', FormType::class, null, ['auto_initialize' => false, 'required' => false])
            ->add('min', IntegerType::class, ['required' => false])
            ->add('max', IntegerType::class, ['required' => false]);
        $form = $this->formFactory()->createNamedBuilder('filter', FormType::class, null, ['method' => 'GET', 'csrf_protection' => false])
            ->add('q', SearchType::class, ['required' => false])
            ->add($price)
            ->add('status', ChoiceType::class, ['required' => false, 'expanded' => true, 'placeholder' => 'Any', 'choices' => ['Draft' => 'draft', 'Published' => 'published']])
            ->add('tags', ChoiceType::class, ['required' => false, 'expanded' => true, 'multiple' => true, 'choices' => ['A' => 'a', 'B' => 'b']])
            ->getForm();
        \assert(null !== $this->request);
        $form->handleRequest($this->request);
        self::assertTrue($form->isSubmitted());

        return $form;
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testEmptyCompoundFiltersAreNotActive(): void
    {
        $this->boot([], '/items', ['filter' => ['q' => '', 'price' => ['min' => '', 'max' => ''], 'status' => '']]);

        $crawler = $this->render(FormBlock::filter($this->rangeFilter()));

        self::assertNull($crawler->filter('details')->attr('open'), 'nothing is filled: the filter stays collapsed');
        self::assertNull(self::counter($crawler));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testFilledCompoundFiltersAreCountedOnce(): void
    {
        $this->boot([], '/items', ['filter' => ['q' => '', 'price' => ['min' => '10', 'max' => '20'], 'status' => 'draft', 'tags' => ['b']]]);

        $crawler = $this->render(FormBlock::filter($this->rangeFilter()));

        self::assertNotNull($crawler->filter('details')->attr('open'));
        self::assertSame('3', self::counter($crawler), 'price (one field for min and max), status and tags');
    }

    public function testNamelessGetFilterNeedsAllowExtraFields(): void
    {
        $this->boot([], '/items', ['q' => 'x', 'page' => '2']);
        $form = $this->formFactory()->createNamedBuilder('', FormType::class, null, ['method' => 'GET', 'csrf_protection' => false])
            ->add('q', SearchType::class, ['required' => false])
            ->getForm();

        try {
            FormBlock::filter($form);
            self::fail('A nameless GET filter without allow_extra_fields must be rejected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('allow_extra_fields', $e->getMessage());
            self::assertStringContainsString("createNamed('filter'", $e->getMessage());
        }
    }

    public function testNamelessGetFilterWithAllowExtraFieldsWorksWithPagination(): void
    {
        $this->boot([], '/items', ['q' => 'x', 'page' => '2', 'sort' => 'name']);
        \assert(null !== $this->request);
        $form = $this->formFactory()->createNamedBuilder('', FormType::class, null, ['method' => 'GET', 'csrf_protection' => false, 'allow_extra_fields' => true])
            ->add('q', SearchType::class, ['required' => false])
            ->getForm();
        $form->handleRequest($this->request);

        $page = Page::create('Items')->add(
            FormBlock::filter($form),
            TableBlock::create([['n' => 1]])->column('N', 'n')->pagination(Pagination::fromRequest($this->request, 1)->withTotal(3)),
        );
        $renderer = $this->service(PageRenderer::class);
        \assert($renderer instanceof PageRenderer);

        self::assertSame(200, $renderer->renderResponse($page, $this->request)->getStatusCode());
    }

    public function testOtherFiltersAreNotChecked(): void
    {
        $this->boot([], '/items');
        // POST: the query string is not submitted into the form. Named: only its own parameter is. FormView: documented.
        self::assertTrue(FormBlock::filter($this->namelessFilter(['method' => 'POST']))->isFilter);
        self::assertTrue(FormBlock::filter($this->createForm(FilterType::class, null, ['allow_extra_fields' => false], 'filter'))->isFilter);
        self::assertTrue(FormBlock::filter($this->namelessFilter(['method' => 'GET'])->createView())->isFilter);
    }

    public function testNestedFieldConfigurationWithoutRowsExplainsRows(): void
    {
        $this->boot([], '/items');
        $form = $this->formFactory()->createNamedBuilder('item', FormType::class, null, ['csrf_protection' => false])
            ->add('name', TextType::class)
            ->add($this->formFactory()->createNamedBuilder('address', FormType::class, null, ['auto_initialize' => false])
                ->add('street', TextType::class)
                ->add('city', TextType::class))
            ->getForm();

        try {
            $this->renderBlock(FormBlock::create($form)->field('address.city', Field::create('address.city')->label('Город')));
            self::fail('A nested field configuration without rows() must fail fast.');
        } catch (\Throwable $e) {
            $previous = $e->getPrevious() ?? $e;
            self::assertInstanceOf(InvalidArgumentException::class, $previous);
            self::assertStringContainsString('Without rows() every top-level field is placed whole', $previous->getMessage());
        }

        // The documented way: list the children of "address" in rows().
        $crawler = $this->render(FormBlock::create($form)
            ->rows('name', Row::create('address.street', 'address.city'))
            ->field('address.city', Field::create('address.city')->label('Город')));
        self::assertStringStartsWith('Город', trim($crawler->filter('label[for="item_address_city"]')->text()));
    }
}
