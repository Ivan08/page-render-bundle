<?php

declare(strict_types=1);

namespace PageRender\Tests;

use PageRender\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Twig\Environment;

/**
 * Boots TestKernel and gives access to real services (Twig, router, form factory, CSRF, translator).
 */
abstract class KernelTestCase extends TestCase
{
    protected ?KernelInterface $kernel = null;

    /** Error/exception handlers active before the first kernel boot (debug kernels register their own). */
    private mixed $previousErrorHandler = null;
    private mixed $previousExceptionHandler = null;
    private bool $handlersRecorded = false;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        $this->restoreHandlers();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $config            "page_render" configuration; without "theme", the theme pinned
     *                                                with #[PinnedTheme] (or the default theme)
     * @param list<string>|null    $grantedAttributes non-null: a TestAuthorizationChecker granting these attributes
     */
    protected function bootKernel(array $config = [], ?array $grantedAttributes = null): KernelInterface
    {
        $theme = PinnedTheme::of($this);
        if (null !== $theme && !\array_key_exists('theme', $config)) {
            $config['theme'] = $theme->value;
        }

        return $this->bootGivenKernel(new TestKernel($config, grantedAttributes: $grantedAttributes));
    }

    /**
     * Boots another kernel (e.g. ExampleKernel) with the same handler bookkeeping and shutdown as bootKernel().
     */
    protected function bootGivenKernel(KernelInterface $kernel): KernelInterface
    {
        if (!$this->handlersRecorded) {
            $this->previousErrorHandler = self::currentErrorHandler();
            $this->previousExceptionHandler = self::currentExceptionHandler();
            $this->handlersRecorded = true;
        }
        $this->kernel?->shutdown();
        $this->kernel = $kernel;
        $this->kernel->boot();

        return $this->kernel;
    }

    protected function container(): ContainerInterface
    {
        $kernel = $this->kernel ?? $this->bootKernel();
        $container = $kernel->getContainer()->get('test.service_container');
        \assert($container instanceof ContainerInterface);

        return $container;
    }

    /**
     * @template T of object
     *
     * @param class-string<T>|string $id
     *
     * @return ($id is class-string<T> ? T : object)
     */
    protected function service(string $id): object
    {
        $service = $this->container()->get($id);
        \assert(null !== $service);

        return $service;
    }

    protected function twig(): Environment
    {
        $twig = $this->service('twig');
        \assert($twig instanceof Environment);

        return $twig;
    }

    /**
     * The "page_render_config" Twig global.
     *
     * @return array<mixed>
     */
    protected function pageRenderConfig(): array
    {
        $config = $this->twig()->getGlobals()['page_render_config'] ?? null;
        self::assertIsArray($config);

        return $config;
    }

    /**
     * Pushes a request (with a session) on the request stack and updates the router context,
     * so URL generation, CSRF tokens and Request-based helpers work outside of HttpKernel::handle().
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $server
     */
    protected function pushRequest(string $uri = '/', array $query = [], array $attributes = [], array $server = []): Request
    {
        $request = Request::create($uri, 'GET', $query, [], [], $server);
        $request->attributes->add($attributes);
        $request->setSession(new Session(new MockArraySessionStorage()));

        $stack = $this->service('request_stack');
        \assert($stack instanceof RequestStack);
        $stack->push($request);

        $router = $this->service('router');
        \assert($router instanceof RouterInterface);
        $router->setContext(new RequestContext()->fromRequest($request));

        return $request;
    }

    protected function crawler(string $html): Crawler
    {
        return new Crawler($html, 'http://localhost/');
    }

    /**
     * Renders a Twig template string with the full bundle environment.
     *
     * @param array<string, mixed> $context
     */
    protected function renderString(string $template, array $context = []): string
    {
        return $this->twig()->createTemplate($template)->render($context);
    }

    /**
     * Pops the handlers registered by debug kernels (Symfony ErrorHandler), so PHPUnit does not flag the test as risky.
     */
    private function restoreHandlers(): void
    {
        if (!$this->handlersRecorded) {
            return;
        }
        for ($i = 0; $i < 10 && self::currentExceptionHandler() !== $this->previousExceptionHandler && null !== self::currentExceptionHandler(); ++$i) {
            restore_exception_handler();
        }
        for ($i = 0; $i < 10 && self::currentErrorHandler() !== $this->previousErrorHandler && null !== self::currentErrorHandler(); ++$i) {
            restore_error_handler();
        }
        $this->handlersRecorded = false;
    }

    private static function currentExceptionHandler(): mixed
    {
        $handler = set_exception_handler(null);
        restore_exception_handler();

        return $handler;
    }

    private static function currentErrorHandler(): mixed
    {
        $handler = set_error_handler(null);
        restore_error_handler();

        return $handler;
    }
}
