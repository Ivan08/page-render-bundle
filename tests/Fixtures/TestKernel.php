<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures;

use PageRender\PageRenderBundle;
use PageRender\Tests\Fixtures\Security\TestAuthorizationChecker;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * Minimal application for integration and functional tests.
 *
 * $config is merged into "page_render"; $routes are extra route files (callables receiving RoutingConfigurator).
 * $appTemplates is the directory (relative to this directory) used as the Twig default path instead of "templates":
 * its "bundles/PageRenderBundle" subdirectory holds the application override of the bundle templates.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $pageRenderConfig
     * @param list<string>|null    $grantedAttributes non-null: register TestAuthorizationChecker as security.authorization_checker
     * @param string               $appTemplates      Twig default path, relative to tests/Fixtures
     */
    public function __construct(
        private readonly array $pageRenderConfig = [],
        string $environment = 'test',
        bool $debug = true,
        private readonly string $cacheKey = 'default',
        private readonly ?array $grantedAttributes = null,
        private readonly string $appTemplates = 'templates',
    ) {
        parent::__construct($environment, $debug);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new PageRenderBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        // PAGE_RENDER_TEST_CACHE separates caches of test runs executed in parallel.
        $configured = $_SERVER['PAGE_RENDER_TEST_CACHE'] ?? getenv('PAGE_RENDER_TEST_CACHE');
        $namespace = (\is_string($configured) ? $configured : '') ?: 'main';

        return \dirname(__DIR__, 2).'/var/cache/'.$namespace.'/'.$this->environment.'/'.$this->cacheKey.'-'.md5(serialize([$this->pageRenderConfig, $this->grantedAttributes]).('templates' === $this->appTemplates ? '' : $this->appTemplates));
    }

    public function getLogDir(): string
    {
        return \dirname(__DIR__, 2).'/var/log';
    }

    protected function build(ContainerBuilder $container): void
    {
        // Tests assert responses, not logs: without a logger service FrameworkBundle logs to stderr (printed output).
        $container->register('logger', \Psr\Log\NullLogger::class);

        // symfony/form is a dev dependency of this package: TwigBundle skips its form integration
        // (ContainerBuilder::willBeAvailable()), applications that require symfony/form get it automatically.
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                if ($container->hasDefinition('form.extension') && !$container->hasDefinition('twig.extension.form')) {
                    $dir = \dirname((string) new \ReflectionClass(TwigBundle::class)->getFileName()).'/Resources/config';
                    new PhpFileLoader($container, new FileLocator($dir))->load('form.php');
                }
            }
        }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 100);
    }

    protected function configureContainer(ContainerConfigurator $container, LoaderInterface $loader, ContainerBuilder $builder): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'csrf_protection' => true,
            'form' => ['enabled' => true, 'csrf_protection' => true],
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'router' => ['utf8' => true],
            'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
            'default_locale' => 'ru',
            'property_access' => true,
            'validation' => ['enabled' => true],
            'php_errors' => ['log' => true],
            'assets' => true,
            'handle_all_throwables' => true,
        ]);
        $container->extension('twig', [
            'default_path' => '%kernel.project_dir%/'.$this->appTemplates,
            'strict_variables' => true,
            'date' => ['timezone' => 'Europe/Moscow'],
        ]);
        if ([] !== $this->pageRenderConfig) {
            $container->extension('page_render', $this->pageRenderConfig);
        }

        if (null !== $this->grantedAttributes) {
            $container->services()
                ->set('security.authorization_checker', TestAuthorizationChecker::class)
                ->args([$this->grantedAttributes])
                ->public();
        }

        $container->services()
            ->load('PageRender\\Tests\\Fixtures\\Controller\\', __DIR__.'/Controller/')
            ->autowire()
            ->autoconfigure()
            ->tag('controller.service_arguments');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(__DIR__.'/Controller/', 'attribute');
    }
}
