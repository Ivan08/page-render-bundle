<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration;

use PageRender\Tests\KernelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every template shipped in templates/ compiles with the full bundle environment and contains no |raw filter.
 */
final class AllTemplatesCompileTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function templates(): iterable
    {
        $root = \dirname(__DIR__, 2).'/templates';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $names = [];
        foreach ($iterator as $file) {
            \assert($file instanceof \SplFileInfo);
            if (str_ends_with($file->getFilename(), '.twig')) {
                $names[] = '@PageRender/'.ltrim(str_replace('\\', '/', substr($file->getPathname(), \strlen($root))), '/');
            }
        }
        sort($names);
        foreach ($names as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('templates')]
    public function testTemplateCompiles(string $template): void
    {
        $this->bootKernel();
        $twig = $this->twig();

        self::assertSame($template, $twig->load($template)->getTemplateName());

        $source = $twig->getLoader()->getSourceContext($template)->getCode();
        self::assertDoesNotMatchRegularExpression('/\|\s*raw\b/', $source, 'Templates must not use |raw: build Markup in PHP through the escaping boundary.');
    }
}
