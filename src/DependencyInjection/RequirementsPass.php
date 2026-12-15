<?php

declare(strict_types=1);

namespace PageRender\DependencyInjection;

use PageRender\Exception\LogicException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Fails the container build with a clear hint when framework features the bundle templates rely on are switched off:
 * asset() (framework.assets) and the real translator (framework.translator; without it every label prints its key).
 */
final class RequirementsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->has('assets.packages')) {
            throw new LogicException('PageRenderBundle needs the asset() Twig function: enable "framework.assets" (symfony/asset).');
        }
        if (!$container->has('translator.default')) {
            throw new LogicException('PageRenderBundle needs the translator for its labels: enable "framework.translator" (symfony/translation).');
        }
    }
}
