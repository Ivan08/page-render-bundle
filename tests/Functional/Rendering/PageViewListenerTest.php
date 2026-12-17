<?php

declare(strict_types=1);

namespace PageRender\Tests\Functional\Rendering;

use PageRender\Tests\Fixtures\Controller\RenderingController;
use PageRender\Tests\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Controllers returning a Page through the real HttpKernel (kernel.view listener), with the framework test client.
 */
final class PageViewListenerTest extends KernelTestCase
{
    public function testControllerReturningAPageGetsAFullHtmlResponse(): void
    {
        $client = $this->client();
        $crawler = $client->request('GET', '/test/rendering/page');
        $response = $client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('ru', $crawler->filter('html')->attr('lang'));
        self::assertSame('Items '.RenderingController::XSS, $crawler->filter('title')->text());
        self::assertSame('Items '.RenderingController::XSS, $crawler->filter('main header h1')->text());
        self::assertSame(['Items', 'Item "><svg onload=alert(1)>'], $crawler->filter('nav[aria-label] li')->each(static fn (Crawler $li): string => $li->text()));
        self::assertSame('/items', $crawler->filter('nav a')->attr('href'));
        self::assertSame('page', $crawler->filter('nav li:last-child [aria-current]')->attr('aria-current'));
        self::assertSame('/items/new', $crawler->filter('main header a[href="/items/new"]')->attr('href'));
        self::assertSame(['first', 'second'], $crawler->filter('main .pr-test-text')->each(static fn (Crawler $p): string => (string) $p->attr('id')));
        self::assertSame(['Saved '.RenderingController::XSS, 'Failed'], $crawler->filter('[data-pr-flashes] [data-pr-dismissible]')->each(static fn (Crawler $f): string => $f->text()));

        $content = (string) $response->getContent();
        self::assertStringNotContainsString(RenderingController::XSS, $content);
        self::assertStringNotContainsString('<svg onload', $content);
        self::assertSame(['/bundles/pagerender/page-render.js'], $crawler->filter('script[defer]')->each(static fn (Crawler $s): string => (string) $s->attr('src')));
    }

    public function testSubmittedInvalidFormGives422(): void
    {
        $client = $this->client();

        $client->request('GET', '/test/rendering/form');
        self::assertSame(200, $client->getResponse()->getStatusCode());

        $crawler = $client->request('POST', '/test/rendering/form', ['item' => ['name' => '']]);
        self::assertSame(422, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('#item-form form'));
        self::assertCount(0, $crawler->filter('form form'));

        $client->request('POST', '/test/rendering/form', ['item' => ['name' => 'Valid']]);
        self::assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function testMatchingTurboFrameRequestGetsOnlyTheFrame(): void
    {
        $client = $this->client();
        $crawler = $client->request('GET', '/test/rendering/frame', server: ['HTTP_TURBO_FRAME' => 'items-frame']);
        $response = $client->getResponse();
        $content = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringStartsWith('<turbo-frame id="items-frame"', trim($content));
        self::assertStringNotContainsString('<html', $content);
        self::assertStringNotContainsString('<body', $content);
        self::assertSame('Frame content', $crawler->filter('turbo-frame#items-frame #framed')->text());
        self::assertCount(0, $crawler->filter('h1, nav, script'));
        self::assertSame(['Turbo-Frame'], $response->getVary());
    }

    public function testNonMatchingTurboFrameRequestGetsTheFullPage(): void
    {
        $client = $this->client();
        $crawler = $client->request('GET', '/test/rendering/frame', server: ['HTTP_TURBO_FRAME' => 'another-frame']);

        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('<html', (string) $client->getResponse()->getContent());
        self::assertSame('Framed', $crawler->filter('main > header h1')->text());
        self::assertSame('Frame content', $crawler->filter('main turbo-frame#items-frame #framed')->text());

        $crawler = $client->request('GET', '/test/rendering/frame');
        self::assertCount(1, $crawler->filter('html main turbo-frame#items-frame'));
    }

    public function testExplicitPageStatus(): void
    {
        $client = $this->client();
        $crawler = $client->request('GET', '/test/rendering/status');

        self::assertSame(202, $client->getResponse()->getStatusCode());
        self::assertSame('Accepted', $crawler->filter('h1')->text());
    }

    public function testInjectedRendererWithCustomResponse(): void
    {
        $client = $this->client();
        $crawler = $client->request('GET', '/test/rendering/explicit');

        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertSame('yes', $client->getResponse()->headers->get('X-Page-Render'));
        self::assertSame('Rendered by an injected renderer', $crawler->filter('.pr-test-text')->text());
    }

    public function testOtherControllerResultsAreNotTouched(): void
    {
        $client = $this->client();
        $client->request('GET', '/test/rendering/plain');

        self::assertSame('plain response', $client->getResponse()->getContent());
    }

    private function client(): KernelBrowser
    {
        $this->bootKernel();
        $client = $this->service('test.client');
        self::assertInstanceOf(KernelBrowser::class, $client);
        $client->catchExceptions(false);

        return $client;
    }
}
