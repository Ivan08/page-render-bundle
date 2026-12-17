<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Tests\KernelTestCase;
use PageRender\Theme\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\MacroNode;
use Twig\Node\Node;
use Twig\Source;

/**
 * Every theme overlay of components/_theme.html.twig defines the macros of the base file with the same arguments
 * (names, order, variadic argument): templates call the macros of whichever theme is active. Only the default values
 * of the arguments, and the bodies, may differ.
 */
final class MacroParityTest extends KernelTestCase
{
    private const string FILE = 'components/_theme.html.twig';

    /** Twig prefixes macro arguments named like reserved words with this character (TempNameExpression::RESERVED_NAME_PREFIX since Twig 3.31). */
    private const string RESERVED_NAME_PREFIX = "\u{035C}";

    /**
     * @return iterable<string, array{string}>
     */
    public static function overlays(): iterable
    {
        foreach (glob(\dirname(Theme::baseTemplatesDir()).'/themes/*/templates/'.self::FILE) ?: [] as $file) {
            yield basename(\dirname($file, 3)) => [$file];
        }
    }

    public function testEveryThemeWithTemplatesHasAnOverlayOfTheMacros(): void
    {
        foreach (Theme::cases() as $theme) {
            $dir = $theme->templatesDir();
            if (null !== $dir && is_dir($dir.'/components')) {
                self::assertFileExists($dir.'/'.self::FILE, \sprintf('Theme "%s" overrides components but not the theme macros.', $theme->value));
            }
        }
        self::assertNotEmpty(iterator_to_array(self::overlays()));
    }

    #[DataProvider('overlays')]
    public function testOverlayHasTheMacrosOfTheBase(string $file): void
    {
        $base = $this->signatures(Theme::baseTemplatesDir().'/'.self::FILE);
        $overlay = $this->signatures($file);

        self::assertSame([], array_values(array_diff(array_keys($base), array_keys($overlay))), 'Macros of the base missing from '.$file.'.');
        self::assertSame([], array_values(array_diff(array_keys($overlay), array_keys($base))), 'Macros of '.$file.' missing from the base (add them to every theme).');
        foreach ($base as $name => $signature) {
            self::assertSame($signature, $overlay[$name], \sprintf('Arguments of the macro "%s" in %s.', $name, $file));
        }
    }

    public function testBaseMacrosHaveTheDocumentedArguments(): void
    {
        $signatures = $this->signatures(Theme::baseTemplatesDir().'/'.self::FILE);

        self::assertArrayHasKey('icon_class', $signatures);
        self::assertSame(['context'], $signatures['icon_class']);
        self::assertSame(['required', 'context'], $signatures['label']);
        self::assertSame(['invalid', 'context'], $signatures['input']);
        self::assertSame(['invalid', 'context'], $signatures['form_select']);
        self::assertSame(['invalid', 'context'], $signatures['form_textarea']);
        self::assertSame(['kind'], $signatures['form_required']);
    }

    /**
     * @return array<string, list<string>> macro name => argument names (a variadic argument as "...name")
     */
    private function signatures(string $file): array
    {
        $twig = $this->twig();
        $module = $twig->parse($twig->tokenize(new Source((string) file_get_contents($file), self::FILE, $file)));

        $signatures = [];
        foreach ($module->getNode('macros') as $macro) {
            self::assertInstanceOf(MacroNode::class, $macro);
            $definition = $macro->getNode('arguments');
            self::assertInstanceOf(ArrayExpression::class, $definition);
            $arguments = [];
            foreach ($definition->getKeyValuePairs() as $pair) {
                self::assertIsArray($pair);
                $key = $pair['key'] ?? null;
                self::assertInstanceOf(Node::class, $key);
                $arguments[] = self::argumentName(self::nodeName($key));
            }
            // Twig before 3.29 has no variadic macro arguments and no such attribute.
            $variadic = $macro->hasAttribute('variadic_name') ? $macro->getAttribute('variadic_name') : null;
            if (\is_string($variadic)) {
                $arguments[] = '...'.$variadic;
            }
            $signatures[self::nodeName($macro)] = $arguments;
        }
        ksort($signatures);

        return $signatures;
    }

    private static function nodeName(Node $node): string
    {
        $name = $node->getAttribute('name');
        self::assertIsString($name);

        return $name;
    }

    private static function argumentName(string $name): string
    {
        return str_starts_with($name, self::RESERVED_NAME_PREFIX) ? substr($name, \strlen(self::RESERVED_NAME_PREFIX)) : $name;
    }
}
