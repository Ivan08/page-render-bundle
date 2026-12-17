<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration;

use PageRender\Tests\KernelTestCase;
use PageRender\Theme\Theme;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every template of the bundle compiles with the full bundle environment of every theme: the base templates
 * (templates/) and the overlay templates of the theme (themes/<theme>/templates/), looked up through "@PageRender"
 * (overlay first) and, for the base templates an overlay replaces, through "@!PageRender" (base only).
 * No template uses |raw, inline styles, inline scripts or inline event handlers.
 */
final class AllTemplatesCompileTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{Theme, string, string}> theme, template name, expected source file
     */
    public static function templates(): iterable
    {
        foreach (Theme::cases() as $theme) {
            $base = self::twigFiles(Theme::baseTemplatesDir());
            $overlayDir = $theme->templatesDir();
            $overlay = null === $overlayDir ? [] : self::twigFiles($overlayDir);
            $names = array_unique([...array_keys($base), ...array_keys($overlay)]);
            sort($names);
            foreach ($names as $name) {
                yield $theme->value.' @PageRender/'.$name => [$theme, '@PageRender/'.$name, $overlay[$name] ?? $base[$name]];
                if (isset($overlay[$name], $base[$name])) {
                    yield $theme->value.' @!PageRender/'.$name => [$theme, '@!PageRender/'.$name, $base[$name]];
                }
            }
        }
    }

    #[DataProvider('templates')]
    public function testTemplateCompiles(Theme $theme, string $template, string $file): void
    {
        $this->bootKernel(['theme' => $theme->value]);
        $twig = $this->twig();

        // Compiles (or reuses the class compiled for the same file: its name may be another alias of the file).
        $twig->load($template);
        self::assertSame(realpath($file), realpath($twig->getLoader()->getSourceContext($template)->getPath()), 'The theme lookup resolves '.$template.' to its overlay template, else to the base one.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function templateFiles(): iterable
    {
        $dirs = [Theme::baseTemplatesDir()];
        foreach (Theme::cases() as $theme) {
            if (null !== $dir = $theme->templatesDir()) {
                $dirs[] = $dir;
            }
        }
        $root = \dirname(__DIR__, 2).'/';
        foreach ($dirs as $dir) {
            foreach (self::twigFiles($dir) as $file) {
                yield str_replace($root, '', $file) => [$file];
            }
        }
    }

    #[DataProvider('templateFiles')]
    public function testTemplateHasNoRawOutputNorInlineStylesOrScripts(string $file): void
    {
        $source = (string) file_get_contents($file);
        // Comments may mention the forbidden constructs.
        $code = (string) preg_replace('/\{#.*?#\}/s', '', $source);

        self::assertDoesNotMatchRegularExpression('/\|\s*raw\b/', $code, 'Templates must not use |raw: build Markup in PHP through the escaping boundary.');
        self::assertDoesNotMatchRegularExpression('/\{%-?\s*autoescape\s+false\b/', $code, 'Templates must not disable autoescaping.');
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=\s*["\']/i', $code, 'No inline styles (Content-Security-Policy): use classes.');
        self::assertDoesNotMatchRegularExpression('/<script\b(?![^>]*\ssrc=)/i', $code, 'No inline scripts (Content-Security-Policy): behaviour lives in page-render.js.');
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=\s*["\']/i', $code, 'No inline event handlers (Content-Security-Policy): use data-pr-* hooks.');
    }

    /**
     * @return array<string, string> template name relative to $dir => file path
     */
    private static function twigFiles(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            \assert($file instanceof \SplFileInfo);
            if (str_ends_with($file->getFilename(), '.twig')) {
                $files[ltrim(str_replace('\\', '/', substr($file->getPathname(), \strlen($dir))), '/')] = $file->getPathname();
            }
        }
        ksort($files);

        return $files;
    }
}
