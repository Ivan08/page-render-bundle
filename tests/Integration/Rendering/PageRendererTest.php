<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Rendering;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Exception\LogicException;
use PageRender\Page\Page;
use PageRender\Rendering\AssetCollector;
use PageRender\Rendering\BreadcrumbView;
use PageRender\Rendering\PageRenderer;
use PageRender\Tests\Fixtures\Block\AssetBlock;
use PageRender\Tests\Fixtures\Block\ContainerBlock;
use PageRender\Tests\Fixtures\Block\FormViewBlock;
use PageRender\Tests\Fixtures\Block\TextBlock;
use PageRender\Tests\KernelTestCase;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\NotBlank;

final class PageRendererTest extends KernelTestCase
{
    /** Theme assets of <head> (components/theme_head.html.twig) are covered by ThemeTest. */
    private const string NOT_THEME_ASSET = ':not([src$="/theme-head.js"]):not([href*="/bundles/pagerender/themes/"])';

    private const string XSS_SCRIPT = '<script>alert(1)</script>';
    private const string XSS_ATTR = '"><svg onload=alert(1)>';
    private const string XSS_COMMENT = '<!--<script>';

    public function testRendersFullDocumentWithHeaderAndBlocksInOrder(): void
    {
        $request = $this->pushRequest('/items');
        $request->setLocale('ru_RU');

        $html = $this->renderer()->render(Page::create('Items')->add(TextBlock::create('First')->id('first'), TextBlock::create('Second')->id('second')));
        $crawler = $this->crawler($html);

        self::assertStringStartsWith('<!DOCTYPE html>', $html);
        self::assertSame('ru-RU', $crawler->filter('html')->attr('lang'));
        self::assertSame('Items', $crawler->filter('title')->text());
        self::assertSame('Items', $crawler->filter('main#main header h1')->text());
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSame(['first', 'second'], $crawler->filter('main .pr-test-text')->each(static fn (Crawler $p): string => (string) $p->attr('id')));
        self::assertSame(['First', 'Second'], $crawler->filter('main .pr-test-text')->each(static fn (Crawler $p): string => $p->text()));
        // Skip link to the main landmark.
        self::assertSame('#main', $crawler->filter('body > a')->first()->attr('href'));
        self::assertSame('Перейти к содержимому', $crawler->filter('body > a')->first()->text());
        // No breadcrumbs, no actions: nothing empty is rendered.
        self::assertCount(0, $crawler->filter('nav'));
    }

    public function testBreadcrumbsMarkup(): void
    {
        $this->bootKernel(['breadcrumbs' => ['root' => ['label' => 'Home', 'route' => 'app_home']]]);
        $this->pushRequest('/items/7/edit');

        $html = $this->renderer()->render(Page::create('Edit')
            ->breadcrumb('Items', 'app_item_index')
            ->breadcrumb('Items', 'app_item_show', ['id' => 7])
            ->breadcrumb('Edit', 'app_item_edit', ['id' => 7]));
        $nav = $this->crawler($html)->filter('nav[aria-label]');

        self::assertCount(1, $nav);
        self::assertSame('Навигационная цепочка', $nav->attr('aria-label'));
        $items = $nav->filter('ol > li');
        self::assertCount(4, $items, 'duplicate labels are preserved');
        self::assertSame(['Home', 'Items', 'Items', 'Edit'], $items->each(static fn (Crawler $li): string => $li->text()));
        self::assertSame(['/', '/items', '/items/7'], $nav->filter('a')->each(static fn (Crawler $a): string => (string) $a->attr('href')));
        // The current item is text (not a link) with aria-current.
        $current = $nav->filter('[aria-current]');
        self::assertCount(1, $current);
        self::assertSame('page', $current->attr('aria-current'));
        self::assertSame('span', $current->nodeName());
        self::assertSame('Edit', $current->text());
        // Separators are decorative: icons hidden from assistive technology (or drawn by the theme CSS, as in Rose UI).
        self::assertCount(0, $nav->filter('svg:not([aria-hidden="true"])'));
    }

    public function testRootBreadcrumbCanBeDisabledPerPage(): void
    {
        $this->bootKernel(['breadcrumbs' => ['root' => ['label' => 'action.back', 'translation_domain' => 'PageRenderBundle', 'url' => '/']]]);
        $this->pushRequest('/items');

        $withRoot = $this->crawler($this->renderer()->render(Page::create('Items')->breadcrumb('Items')));
        self::assertSame(['Назад', 'Items'], $withRoot->filter('nav li')->each(static fn (Crawler $li): string => $li->text()));

        $withoutRoot = $this->crawler($this->renderer()->render(Page::create('Items')->breadcrumb('Items')->withoutRootBreadcrumb()));
        self::assertSame(['Items'], $withoutRoot->filter('nav li')->each(static fn (Crawler $li): string => $li->text()));
    }

    public function testHeaderActionsAreResolved(): void
    {
        $this->pushRequest('/items');

        $html = $this->renderer()->render(Page::create('Items')
            ->actions(
                Action::create('app_item_new'),
                Action::link('Hidden', 'app_item_index')->visibleIf(static fn (): bool => false),
                Action::delete('app_item_delete', ['id' => 3]),
                Dropdown::create('More')->add(Action::link('Show', 'app_item_show', ['id' => 3])),
            ));
        $header = $this->crawler($html)->filter('main header');

        self::assertSame('/items/new', $header->filter('a[href="/items/new"]')->attr('href'));
        self::assertSame('Создать', $header->filter('a[href="/items/new"]')->text());
        self::assertStringNotContainsString('Hidden', $header->text());
        $form = $header->filter('form[action="/items/3/delete"]');
        self::assertCount(1, $form);
        self::assertSame('post', $form->attr('method'));
        self::assertCount(0, $header->filter('form form'), 'no nested forms');
        self::assertCount(1, $header->filter('[data-pr-dropdown] [data-pr-dropdown-menu][hidden] a[href="/items/3"]'));
    }

    public function testAssetsOfPageBlocksAndWidgetsAreRendered(): void
    {
        $this->bootKernel(['form' => ['widgets' => ['editor' => ['template' => 'rendering/text_block.html.twig', 'stylesheets' => ['css/editor.css'], 'scripts' => ['js/editor.js']]]]]);
        $this->pushRequest('/items');

        $page = Page::create('Items')
            ->stylesheet('css/page.css')
            ->script('js/page.js')
            ->add(new ContainerBlock(new AssetBlock(['css/block.css', 'css/page.css'], ['js/block.js'], ['editor'])), new AssetBlock([], [], ['editor']));
        $crawler = $this->crawler($this->renderer()->render($page));

        self::assertSame(['/css/page.css', '/css/block.css', '/css/editor.css'], $crawler->filter('head link[rel="stylesheet"]'.self::NOT_THEME_ASSET)->each(static fn (Crawler $l): string => (string) $l->attr('href')));
        $scripts = $crawler->filter('script'.self::NOT_THEME_ASSET);
        self::assertSame(['/js/page.js', '/js/block.js', '/js/editor.js', '/'.AssetCollector::SCRIPT_PATH], $scripts->each(static fn (Crawler $s): string => (string) $s->attr('src')));
        self::assertSame([true, true, true, true], $scripts->each(static fn (Crawler $s): bool => null !== $s->attr('defer')));
        self::assertSame(['', '', '', ''], $scripts->each(static fn (Crawler $s): string => $s->text()), 'no inline scripts');
    }

    public function testBundleScriptCanBeDisabled(): void
    {
        $this->bootKernel(['script' => false, 'theme' => ['color_scheme' => 'light']]);
        $this->pushRequest('/items');

        $html = $this->renderer()->render(Page::create('Items'));

        self::assertStringNotContainsString('page-render.js', $html);
        self::assertCount(0, $this->crawler($html)->filter('script'), 'a fixed colour scheme needs no head script either');
    }

    public function testPageVariablesReachBlockTemplatesAndNestedBlocks(): void
    {
        $this->pushRequest('/items');

        $page = Page::create('Items')
            ->with('greeting', 'Hello <b>world</b>')
            ->add(
                TextBlock::create('top', 'rendering/vars_block.html.twig')->id('top'),
                new ContainerBlock(TextBlock::create('nested', 'rendering/vars_block.html.twig')->id('nested'))->id('box'),
            );
        $crawler = $this->crawler($this->renderer()->render($page));

        self::assertSame('Hello <b>world</b>|Items|Items|top', $crawler->filter('#top')->text());
        self::assertSame('Hello <b>world</b>|Items|Items|nested', $crawler->filter('#box > #nested')->text());
        self::assertCount(0, $crawler->filter('#top b'), 'page variables are escaped');
    }

    public function testDataIsEscapedEverywhere(): void
    {
        $this->bootKernel(['breadcrumbs' => ['root' => ['label' => 'Home '.self::XSS_ATTR, 'url' => '/']]]);
        $request = $this->pushRequest('/items');
        $session = $request->getSession();
        self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        $session->getFlashBag()->add('success', 'Saved '.self::XSS_SCRIPT);
        $session->getFlashBag()->add(self::XSS_ATTR, 'Odd type');

        $page = Page::create('Title '.self::XSS_SCRIPT.' '.self::XSS_COMMENT)
            ->breadcrumb('Crumb '.self::XSS_ATTR, url: 'javascript:alert(1)')
            ->breadcrumb(new TranslatableMessage('Current '.self::XSS_SCRIPT))
            ->add(TextBlock::create('Block '.self::XSS_SCRIPT.self::XSS_ATTR.self::XSS_COMMENT));
        $html = $this->renderer()->render($page);
        $crawler = $this->crawler($html);

        self::assertStringNotContainsString(self::XSS_SCRIPT, $html);
        self::assertStringNotContainsString('<svg onload', $html);
        self::assertStringNotContainsString(self::XSS_COMMENT, $html);
        self::assertCount(0, $crawler->filter('svg[onload]'));
        self::assertCount(0, $crawler->filter('[href^="javascript"]'));
        self::assertSame(['/bundles/pagerender/page-render.js'], $crawler->filter('script'.self::NOT_THEME_ASSET)->each(static fn (Crawler $s): string => (string) $s->attr('src')));
        self::assertSame('Title '.self::XSS_SCRIPT.' '.self::XSS_COMMENT, $crawler->filter('h1')->text());
        self::assertSame('Title '.self::XSS_SCRIPT.' '.self::XSS_COMMENT, $crawler->filter('title')->text());
        self::assertSame(['Home '.self::XSS_ATTR, 'Crumb '.self::XSS_ATTR, 'Current '.self::XSS_SCRIPT], $crawler->filter('nav li')->each(static fn (Crawler $li): string => $li->text()));
        self::assertCount(1, $crawler->filter('nav a'), 'the javascript: breadcrumb is rendered without a link');
        self::assertSame('Block '.self::XSS_SCRIPT.self::XSS_ATTR.self::XSS_COMMENT, $crawler->filter('.pr-test-text')->text());
        self::assertSame('Saved '.self::XSS_SCRIPT, $crawler->filter('[data-pr-flash="success"]')->text());
        self::assertSame('Odd type', $crawler->filter('[data-pr-flash="info"]')->text());
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testFlashMessagesAreDismissibleAlerts(): void
    {
        $request = $this->pushRequest('/items');
        $session = $request->getSession();
        self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        $bag = $session->getFlashBag();
        $bag->add('success', 'Saved');
        $bag->add('error', 'Failed');
        $bag->add('danger', 'Dangerous');
        $bag->add('warning', 'Careful');
        $bag->add('notice', new TranslatableMessage('action.save', [], 'PageRenderBundle'));

        $crawler = $this->crawler($this->renderer()->render(Page::create('Items')));
        $flashes = $crawler->filter('main [data-pr-flashes] [data-pr-dismissible]');

        self::assertCount(5, $flashes);
        self::assertSame(['Saved', 'Failed', 'Dangerous', 'Careful', 'Сохранить'], $flashes->each(static fn (Crawler $f): string => $f->text()));
        self::assertSame(['success', 'danger', 'danger', 'warning', 'info'], $flashes->each(static fn (Crawler $f): string => (string) $f->attr('data-pr-flash')));
        self::assertSame(['status', 'alert', 'alert', 'alert', 'status'], $flashes->each(static fn (Crawler $f): string => (string) $f->attr('role')));
        $buttons = $flashes->filter('button[type="button"][data-pr-dismiss]');
        self::assertCount(5, $buttons);
        self::assertSame('Закрыть', $buttons->attr('aria-label'));
        self::assertStringContainsString('border-success-500', (string) $flashes->eq(0)->attr('class'));
        self::assertStringContainsString('border-error-500', (string) $flashes->eq(1)->attr('class'));
        // Flashes are consumed.
        self::assertSame([], $bag->peekAll());
    }

    public function testLayoutWorksWithoutRequestAndSession(): void
    {
        $this->bootKernel();

        $html = $this->renderer()->render(Page::create('No request')->add(TextBlock::create('ok')));
        $crawler = $this->crawler($html);

        self::assertNull($crawler->filter('html')->attr('lang'));
        self::assertSame('No request', $crawler->filter('h1')->text());
        self::assertCount(0, $crawler->filter('[data-pr-flashes]'));
    }

    public function testFullPageWithTurboFrameWrapsOnlyTheBlocks(): void
    {
        $this->pushRequest('/items');

        $crawler = $this->crawler($this->renderer()->render(Page::create('Items')->breadcrumb('Items')->turboFrame('items')->add(TextBlock::create('In frame')->id('in-frame'))));

        self::assertCount(1, $crawler->filter('html'));
        $frame = $crawler->filter('main turbo-frame#items');
        self::assertCount(1, $frame);
        self::assertCount(1, $frame->filter('#in-frame'));
        self::assertCount(0, $frame->filter('h1, nav, header'), 'the page header is outside of the frame');
        self::assertCount(1, $crawler->filter('main > header h1'));
    }

    public function testMatchingTurboFrameHeaderRendersOnlyTheFrame(): void
    {
        $request = $this->pushRequest('/items', server: ['HTTP_TURBO_FRAME' => 'items']);
        $session = $request->getSession();
        self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        $session->getFlashBag()->add('success', 'Saved in frame');

        $html = $this->renderer()->render(Page::create('Items')->breadcrumb('Items')->actions(Action::create('app_item_new'))->turboFrame('items')->add(TextBlock::create('Frame body')->id('body')));
        $crawler = $this->crawler($html);

        self::assertStringStartsWith('<turbo-frame id="items"', trim($html));
        self::assertStringNotContainsString('<html', $html);
        self::assertStringNotContainsString('<head', $html);
        self::assertStringNotContainsString('<script', $html);
        $frame = $crawler->filter('turbo-frame#items');
        self::assertCount(1, $frame);
        self::assertSame('Frame body', $frame->filter('#body')->text());
        self::assertSame('Saved in frame', $frame->filter('[data-pr-flashes] [data-pr-flash="success"]')->text());
        self::assertCount(0, $crawler->filter('h1, nav, header, main'));
    }

    public function testNonMatchingTurboFrameHeaderRendersTheFullPage(): void
    {
        $this->pushRequest('/items', server: ['HTTP_TURBO_FRAME' => 'other-frame']);

        $html = $this->renderer()->render(Page::create('Items')->turboFrame('items')->add(TextBlock::create('Body')));

        self::assertStringContainsString('<html', $html);
        self::assertCount(1, $this->crawler($html)->filter('main turbo-frame#items'));
    }

    public function testTurboFrameHeaderIsIgnoredForPagesWithoutFrame(): void
    {
        $this->pushRequest('/items', server: ['HTTP_TURBO_FRAME' => 'items']);

        $html = $this->renderer()->render(Page::create('Items')->add(TextBlock::create('Body')));

        self::assertStringContainsString('<html', $html);
        self::assertCount(0, $this->crawler($html)->filter('turbo-frame'));
    }

    public function testExplicitRequestIsUsedInsteadOfTheRequestStack(): void
    {
        $this->pushRequest('/items');
        $request = Request::create('/items', server: ['HTTP_TURBO_FRAME' => 'items']);
        $page = Page::create('Items')->turboFrame('items');

        self::assertTrue($this->renderer()->createView($page, $request)->frame);
        self::assertFalse($this->renderer()->createView($page)->frame);
        self::assertStringNotContainsString('<html', $this->renderer()->render($page, $request));
    }

    public function testApplicationLayout(): void
    {
        $this->bootKernel(['layout' => 'rendering/custom_layout.html.twig']);
        $this->pushRequest('/items');

        $crawler = $this->crawler($this->renderer()->render(Page::create('Users')->activeMenu('users')->stylesheet('css/users.css')->add(TextBlock::create('Body')->id('body'))));

        self::assertSame('custom', $crawler->filter('body')->attr('data-layout'));
        self::assertSame('users', $crawler->filter('body')->attr('data-active-menu'));
        self::assertSame('Users | Custom admin', $crawler->filter('title')->text());
        self::assertSame(['/app.css', '/css/users.css'], $crawler->filter('link[rel="stylesheet"]'.self::NOT_THEME_ASSET)->each(static fn (Crawler $l): string => (string) $l->attr('href')), 'parent() keeps the layout assets');
        self::assertSame(['/app.js', '/bundles/pagerender/page-render.js'], $crawler->filter('script'.self::NOT_THEME_ASSET)->each(static fn (Crawler $s): string => (string) $s->attr('src')));
        self::assertSame('Users', $crawler->filter('#app-content header h1')->text());
        self::assertCount(1, $crawler->filter('#app-content #body'));
    }

    public function testPageTemplateFromConfigAndPerPage(): void
    {
        $this->bootKernel(['template' => 'rendering/custom_page.html.twig']);
        $this->pushRequest('/items');

        $crawler = $this->crawler($this->renderer()->render(Page::create('Configured')->add(TextBlock::create('Body')->id('body'))));
        self::assertSame('other-blocks', $crawler->filter('body')->attr('data-layout'));
        self::assertSame('Configured', $crawler->filter('title')->text());
        self::assertCount(1, $crawler->filter('#other-content #body'));

        $this->bootKernel();
        $this->pushRequest('/items');
        $crawler = $this->crawler($this->renderer()->render(Page::create('Per page')->template('rendering/custom_page.html.twig')));
        self::assertSame('other-blocks', $crawler->filter('body')->attr('data-layout'));
    }

    public function testMissingLayoutFailsWithAHelpfulMessage(): void
    {
        $this->bootKernel(['layout' => 'admin/base.html.twig']);
        $this->pushRequest('/items');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Template "admin/base.html.twig" ("page_render.layout") does not exist');

        $this->renderer()->render(Page::create('Items'));
    }

    public function testLayoutWithOtherBlockNamesFailsWithAHint(): void
    {
        $this->bootKernel(['layout' => 'rendering/other_blocks_layout.html.twig']);
        $this->pushRequest('/items');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('does not define the block(s) "title", "stylesheets", "body", "javascripts"');

        $this->renderer()->render(Page::create('Items'));
    }

    public function testMissingPageTemplateFailsWithAHelpfulMessage(): void
    {
        $this->pushRequest('/items');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Template "missing/page.html.twig" (Page::template()) does not exist');

        $this->renderer()->render(Page::create('Items')->template('missing/page.html.twig'));
    }

    public function testRenderBlock(): void
    {
        $this->pushRequest('/items');
        $renderer = $this->renderer();

        $standalone = $this->crawler($renderer->renderBlock(TextBlock::create('Alone '.self::XSS_SCRIPT)->id('alone')));
        self::assertSame('Alone '.self::XSS_SCRIPT, $standalone->filter('p#alone')->text());
        self::assertSame('no', $standalone->filter('p#alone')->attr('data-has-page'));
        self::assertSame('no', $standalone->filter('p#alone')->attr('data-has-view'));

        $page = Page::create('Items')->with('greeting', 'Hi');
        $html = $renderer->renderBlock(TextBlock::create('partial', 'rendering/vars_block.html.twig'), $page);
        self::assertStringNotContainsString('<html', $html);
        self::assertSame('Hi|Items|no view|partial', $this->crawler($html)->filter('p')->text());
    }

    public function testCreateView(): void
    {
        $this->bootKernel(['breadcrumbs' => ['root' => ['label' => 'Home', 'route' => 'app_home']]]);
        $request = $this->pushRequest('/items');
        $request->setLocale('ru');

        $view = $this->renderer()->createView(Page::create(new TranslatableMessage('action.edit', [], 'PageRenderBundle'))
            ->breadcrumb('Items')
            ->actions(Action::create('app_item_new'))
            ->add(new AssetBlock(['css/a.css'])));

        self::assertSame('Изменить', $view->title);
        self::assertEquals([new BreadcrumbView('Home', '/', false), new BreadcrumbView('Items', null, true)], $view->breadcrumbs);
        self::assertCount(1, $view->actions);
        self::assertSame(['css/a.css'], $view->stylesheets);
        self::assertSame([AssetCollector::SCRIPT_PATH], $view->scripts);
        self::assertSame('@PageRender/layout.html.twig', $view->layout);
        self::assertFalse($view->frame);
        self::assertSame('ru', $view->locale);
    }

    public function testResponseStatusAndHeaders(): void
    {
        $this->pushRequest('/items');
        $renderer = $this->renderer();

        $ok = $renderer->renderResponse(Page::create('Items'));
        self::assertSame(200, $ok->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $ok->headers->get('Content-Type'));
        self::assertStringContainsString('<h1', (string) $ok->getContent());
        self::assertFalse($ok->hasVary());

        self::assertSame(404, $renderer->renderResponse(Page::create('Not found')->status(404))->getStatusCode());

        $given = $renderer->renderResponse(Page::create('Created'), null, new Response('', 201, ['Content-Type' => 'text/html; charset=windows-1251', 'X-Test' => 'yes']));
        self::assertSame(201, $given->getStatusCode(), 'a non-200 status of the given response is kept');
        self::assertSame('yes', $given->headers->get('X-Test'));
        self::assertSame('text/html; charset=windows-1251', $given->headers->get('Content-Type'));

        $explicit = $renderer->renderResponse(Page::create('Explicit')->status(203), null, new Response('', 201));
        self::assertSame(203, $explicit->getStatusCode(), 'Page::status() wins');

        $framed = $renderer->renderResponse(Page::create('Framed')->turboFrame('items'));
        self::assertSame(['Turbo-Frame'], $framed->getVary());
    }

    public function testSubmittedInvalidFormGives422(): void
    {
        $this->pushRequest('/items');
        $renderer = $this->renderer();

        $invalid = $this->form();
        $invalid->submit(['name' => '']);
        $response = $renderer->renderResponse(Page::create('Edit')->add(new FormViewBlock($invalid->createView())));
        self::assertSame(422, $response->getStatusCode());
        self::assertCount(1, $this->crawler((string) $response->getContent())->filter('.pr-test-form form'));

        $nested = $this->form();
        $nested->submit(['name' => '']);
        self::assertSame(422, $renderer->renderResponse(Page::create('Edit')->add(new ContainerBlock(new FormViewBlock($nested->createView()))))->getStatusCode(), 'forms in container blocks count');

        $child = $this->form();
        $child->submit(['name' => '']);
        $childView = $child->createView()->children['name'];
        self::assertSame(422, $renderer->renderResponse(Page::create('Edit')->add(new FormViewBlock($childView)))->getStatusCode(), 'the root form decides');

        $valid = $this->form();
        $valid->submit(['name' => 'ok']);
        self::assertSame(200, $renderer->renderResponse(Page::create('Edit')->add(new FormViewBlock($valid->createView())))->getStatusCode());

        $notSubmitted = $this->form();
        self::assertSame(200, $renderer->renderResponse(Page::create('Edit')->add(new FormViewBlock($notSubmitted->createView())))->getStatusCode());

        $overridden = $this->form();
        $overridden->submit(['name' => '']);
        self::assertSame(200, $renderer->renderResponse(Page::create('Edit')->status(200)->add(new FormViewBlock($overridden->createView())))->getStatusCode(), 'Page::status() wins over 422');
    }

    public function testServicesAreWired(): void
    {
        $this->bootKernel();

        self::assertSame($this->service('page_render.renderer'), $this->service(PageRenderer::class));
    }

    private function renderer(): PageRenderer
    {
        $renderer = $this->service(PageRenderer::class);
        self::assertInstanceOf(PageRenderer::class, $renderer);

        return $renderer;
    }

    /**
     * @return FormInterface<covariant mixed>
     */
    private function form(): FormInterface
    {
        $factory = $this->service('form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $factory);

        return $factory->createNamedBuilder('item', FormType::class, null, ['csrf_protection' => false])
            ->add('name', TextType::class, ['constraints' => [new NotBlank()]])
            ->getForm();
    }
}
