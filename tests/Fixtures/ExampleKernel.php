<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use PageRender\PageRenderBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * Application that runs examples/Admin as written: Doctrine (SQLite in memory), SecurityBundle (password hashing,
 * #[IsCsrfTokenValid]), forms, validation and the bundle with its default layout.
 */
final class ExampleKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $pageRenderConfig merged into "page_render" (e.g. the theme of tests/bin/render-demo.php)
     */
    public function __construct(string $environment = 'test', bool $debug = true, private readonly array $pageRenderConfig = [])
    {
        parent::__construct($environment, $debug);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new SecurityBundle();
        yield new DoctrineBundle();
        yield new PageRenderBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        $configured = $_SERVER['PAGE_RENDER_TEST_CACHE'] ?? getenv('PAGE_RENDER_TEST_CACHE');
        $namespace = (\is_string($configured) ? $configured : '') ?: 'main';

        return \dirname(__DIR__, 2).'/var/cache/'.$namespace.'/'.$this->environment.'/examples'.([] === $this->pageRenderConfig ? '' : '-'.md5(serialize($this->pageRenderConfig)));
    }

    public function getLogDir(): string
    {
        return \dirname(__DIR__, 2).'/var/log';
    }

    protected function build(ContainerBuilder $container): void
    {
        // Tests assert responses, not logs: without a logger service FrameworkBundle logs to stderr (printed output).
        $container->register('logger', \Psr\Log\NullLogger::class);

        // See TestKernel::build(): symfony/form is a dev dependency of this package.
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
        $examples = \dirname(__DIR__, 2).'/examples/Admin';

        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'csrf_protection' => true,
            'form' => ['enabled' => true, 'csrf_protection' => true],
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'router' => ['utf8' => true],
            'translator' => ['fallbacks' => ['en']],
            'default_locale' => 'ru',
            'validation' => ['enabled' => true],
            'php_errors' => ['log' => true],
            'assets' => true,
            'handle_all_throwables' => true,
        ]);
        $container->extension('twig', ['strict_variables' => true, 'date' => ['timezone' => 'Europe/Moscow']]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => [
                'mappings' => [
                    'Admin' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => $examples.'/Entity', 'prefix' => 'App\\Admin\\Entity'],
                ],
            ],
        ]);
        $container->extension('security', [
            'password_hashers' => ['App\\Admin\\Entity\\Admin' => 'plaintext'],
            'providers' => ['admins' => ['entity' => ['class' => 'App\\Admin\\Entity\\Admin', 'property' => 'email']]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'admins']],
        ]);

        if ([] !== $this->pageRenderConfig) {
            $container->extension('page_render', $this->pageRenderConfig);
        }

        $container->services()
            ->load('App\\Admin\\', $examples.'/')
            ->exclude([$examples.'/Entity/'])
            ->autowire()
            ->autoconfigure();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 2).'/examples/Admin/Controller/', 'attribute');
    }
}
