<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Rendering;

use PageRender\Action\ActionResolver;
use PageRender\Page\Page;
use PageRender\Rendering\AssetCollector;
use PageRender\Rendering\BreadcrumbResolver;
use PageRender\Rendering\PageRenderer;
use PageRender\Rendering\PageViewListener;
use PageRender\Security\CsrfTokenProvider;
use PageRender\Value\ValueRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * PageViewListener and PageRenderer without a kernel (plain Twig environment with array templates).
 */
final class PageViewListenerTest extends TestCase
{
    public function testSubscribesToKernelView(): void
    {
        self::assertSame([KernelEvents::VIEW => 'onKernelView'], PageViewListener::getSubscribedEvents());
    }

    public function testPageResultIsRendered(): void
    {
        $event = $this->event(Page::create('Hello')->with('extra', 'x'));

        new PageViewListener($this->renderer())->onKernelView($event);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('[layout:Hello|x]', $response->getContent());
    }

    public function testOtherResultsAreIgnored(): void
    {
        foreach ([['a' => 1], 'text', null, new \stdClass()] as $result) {
            $event = $this->event($result);
            new PageViewListener($this->renderer())->onKernelView($event);
            self::assertNull($event->getResponse());
        }
    }

    public function testFrameTemplateIsUsedForMatchingTurboFrameRequests(): void
    {
        $renderer = $this->renderer();
        $request = Request::create('/', server: ['HTTP_TURBO_FRAME' => 'list']);

        self::assertSame('[frame:list]', $renderer->render(Page::create('X')->turboFrame('list'), $request));
        self::assertSame('[layout:X|]', $renderer->render(Page::create('X')->turboFrame('other'), $request));
        self::assertTrue(PageRenderer::isFrameRequest(Page::create('X')->turboFrame('list'), $request));
        self::assertFalse(PageRenderer::isFrameRequest(Page::create('X')->turboFrame('list'), null));
        self::assertFalse(PageRenderer::isFrameRequest(Page::create('X'), $request));
    }

    public function testRequestDefaultsToTheRequestStack(): void
    {
        $stack = new RequestStack();
        $stack->push(Request::create('/', server: ['HTTP_TURBO_FRAME' => 'list']));

        self::assertSame('[frame:list]', $this->renderer($stack)->render(Page::create('X')->turboFrame('list')));
    }

    public function testReservedVariablesCannotBeOverridden(): void
    {
        $html = $this->renderer()->render(Page::create('Real title')->with('title', 'var'));

        self::assertSame('[layout:Real title|]', $html);
    }

    private function event(mixed $result): ViewEvent
    {
        return new ViewEvent($this->createStub(HttpKernelInterface::class), Request::create('/'), HttpKernelInterface::MAIN_REQUEST, $result);
    }

    private function renderer(?RequestStack $stack = null): PageRenderer
    {
        $twig = new Environment(new ArrayLoader([
            'page.html.twig' => '{% extends page_render.layout %}{% block body %}{{ page_render.title }}|{{ extra|default("") }}{% endblock %}',
            'layout.html.twig' => '[layout:{% block body %}{% endblock %}]',
            'frame.html.twig' => '[frame:{{ page.turboFrame }}]',
        ]), ['strict_variables' => true]);
        $values = new ValueRenderer(new Translator('en'));

        return new PageRenderer(
            $twig,
            new ActionResolver($values, new CsrfTokenProvider()),
            $values,
            new BreadcrumbResolver($values),
            new AssetCollector(),
            $stack,
            'page.html.twig',
            'layout.html.twig',
            'frame.html.twig',
        );
    }
}
