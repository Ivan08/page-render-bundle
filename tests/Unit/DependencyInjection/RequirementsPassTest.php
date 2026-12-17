<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\DependencyInjection;

use PageRender\DependencyInjection\RequirementsPass;
use PageRender\Exception\LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class RequirementsPassTest extends TestCase
{
    public function testPassesWithAssetsAndTranslator(): void
    {
        $container = new ContainerBuilder();
        $container->register('assets.packages', \stdClass::class);
        $container->register('translator.default', \stdClass::class);

        new RequirementsPass()->process($container);
        $this->addToAssertionCount(1);
    }

    public function testAssetsDisabled(): void
    {
        $container = new ContainerBuilder();
        $container->register('translator.default', \stdClass::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('framework.assets');
        new RequirementsPass()->process($container);
    }

    public function testTranslatorDisabled(): void
    {
        $container = new ContainerBuilder();
        $container->register('assets.packages', \stdClass::class);
        $container->register('translator', \stdClass::class); // the IdentityTranslator FrameworkBundle registers instead

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('framework.translator');
        new RequirementsPass()->process($container);
    }

    public function testBundleTranslationsNeedNoYaml(): void
    {
        $dir = \dirname(__DIR__, 3).'/translations';
        self::assertSame([], glob($dir.'/*.{yaml,yml,xlf,xliff}', \GLOB_BRACE) ?: [], 'catalogues must load with symfony/translation alone');
        self::assertFileExists($dir.'/PageRenderBundle.ru.php');
        self::assertFileExists($dir.'/PageRenderBundle.en.php');
        self::assertSame(array_keys(self::flatten(self::catalogue($dir.'/PageRenderBundle.ru.php'))), array_keys(self::flatten(self::catalogue($dir.'/PageRenderBundle.en.php'))), 'ru and en have the same keys');
    }

    /**
     * @return array<mixed>
     */
    private static function catalogue(string $file): array
    {
        $messages = require $file;
        self::assertIsArray($messages);

        return $messages;
    }

    /**
     * @param array<mixed> $messages
     *
     * @return array<string, mixed>
     */
    private static function flatten(array $messages, string $prefix = ''): array
    {
        $flat = [];
        foreach ($messages as $key => $value) {
            if (\is_array($value)) {
                $flat += self::flatten($value, $prefix.$key.'.');
            } else {
                $flat[$prefix.$key] = $value;
            }
        }
        ksort($flat);

        return $flat;
    }
}
