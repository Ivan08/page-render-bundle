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

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $config            "page_render" configuration
     * @param list<string>|null    $grantedAttributes non-null: a TestAuthorizationChecker granting these attributes
     */
    protected function bootKernel(array $config = [], ?array $grantedAttributes = null): KernelInterface
    {
        $this->kernel?->shutdown();
        $this->kernel = new TestKernel($config, grantedAttributes: $grantedAttributes);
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
}
