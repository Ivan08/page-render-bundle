<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Formatter\FormatContext;
use PageRender\Formatter\FormatterInterface;
use PageRender\Tests\PinnedTheme;
use PageRender\Twig\PageRenderExtension;
use PageRender\Value\ValueAccessor;
use PageRender\Value\ValueRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\Loader\ArrayLoader as TwigArrayLoader;
use Twig\Loader\ChainLoader;

/**
 * Real ValueRenderer (Symfony Translator with the bundle translations, locale "ru"), real UrlGenerator and a real Twig
 * environment (bundle templates of the theme of the test under @PageRender, see PinnedTheme; strict_variables, timezone
 * Europe/Moscow).
 */
abstract class FormatterTestCase extends TestCase
{
    protected const string TIMEZONE = 'Europe/Moscow';

    /** Application templates used by TemplateFormatter tests. */
    protected const array APP_TEMPLATES = [
        'cell.html.twig' => '<span class="cell" data-size="{{ size }}">{{ value }}|{{ original is null ? "null" : "set" }}|{{ row.name|default("no row") }}</span>',
        'null.html.twig' => '{{ value is null ? "missing" : value }}',
    ];

    private ?Translator $translator = null;
    private ?ValueRenderer $renderer = null;
    private ?Environment $twig = null;

    protected function translator(): Translator
    {
        if (null === $this->translator) {
            $root = \dirname(__DIR__, 3).'/translations';
            $translator = new Translator('ru');
            $translator->setFallbackLocales(['en']);
            $translator->addLoader('php', new PhpFileLoader());
            $translator->addLoader('array', new ArrayLoader());
            $translator->addResource('php', $root.'/PageRenderBundle.ru.php', 'ru', ValueRenderer::TRANSLATION_DOMAIN);
            $translator->addResource('php', $root.'/PageRenderBundle.en.php', 'en', ValueRenderer::TRANSLATION_DOMAIN);
            $translator->addResource('array', [
                'color.red' => 'Красный',
                'color.green' => 'Зелёный',
                'level.low' => 'Низкий',
                'level.high' => 'Высокий',
                'status.draft' => 'Черновик',
                'yes.custom' => 'Включено',
                'link.title' => 'Подробнее о «%name%»',
                'tags.none' => 'Нет тегов',
                'unit.rub' => ' руб.',
            ], 'ru', 'messages');
            $this->translator = $translator;
        }

        return $this->translator;
    }

    protected function urlGenerator(): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('item_show', new Route('/items/{id}', requirements: ['id' => '\d+']));
        $routes->add('post_show', new Route('/posts/{slug}'));
        $routes->add('status_index', new Route('/statuses/{status}'));
        $routes->add('search', new Route('/search'));

        return new UrlGenerator($routes, new RequestContext());
    }

    protected function renderer(): ValueRenderer
    {
        return $this->renderer ??= new ValueRenderer($this->translator(), new ValueAccessor(), $this->urlGenerator());
    }

    protected function twig(): Environment
    {
        if (null === $this->twig) {
            $filesystem = PinnedTheme::loader(PinnedTheme::current($this));
            $twig = new Environment(new ChainLoader([new TwigArrayLoader(self::APP_TEMPLATES), $filesystem]), [
                'strict_variables' => true,
                'autoescape' => 'name',
                'cache' => false,
            ]);
            $twig->addExtension(new PageRenderExtension());
            $twig->addExtension(new TranslationExtension($this->translator()));
            $twig->getExtension(CoreExtension::class)->setTimezone(self::TIMEZONE);
            $this->twig = $twig;
        }

        return $this->twig;
    }

    protected function context(mixed $original = null, mixed $row = null, bool $hasRow = false, ?string $path = null, bool $withTwig = true): FormatContext
    {
        return $this->renderer()->createContext($original, $row, $hasRow, $path, $withTwig ? $this->twig() : null);
    }

    /**
     * Applies one formatter to a value read from a row (the value is also the original value).
     */
    protected function apply(FormatterInterface $formatter, mixed $value, mixed $row = null, bool $hasRow = false): mixed
    {
        return $formatter->format($value, $this->context($value, $row, $hasRow));
    }

    /**
     * Like apply(), for a formatter that gives text or markup: the result as a string.
     */
    protected function applyText(FormatterInterface $formatter, mixed $value, mixed $row = null, bool $hasRow = false): string
    {
        $result = $this->apply($formatter, $value, $row, $hasRow);
        self::assertTrue(\is_string($result) || $result instanceof \Stringable, 'The formatter result is neither a string nor markup.');

        return (string) $result;
    }

    /**
     * Full pipeline: formatters + ValueRenderer escaping, as the blocks do.
     *
     * @param FormatterInterface|list<FormatterInterface> $formatters
     */
    protected function render(mixed $value, FormatterInterface|array $formatters, mixed $row = null, bool $hasRow = false): string
    {
        return (string) $this->renderer()->render($value, $formatters instanceof FormatterInterface ? [$formatters] : $formatters, $row, $hasRow, null, $this->twig());
    }

    protected function crawler(string $html): Crawler
    {
        return new Crawler('<!DOCTYPE html><html><body>'.$html.'</body></html>', 'http://localhost/');
    }

    /**
     * The HTML contains no element or attribute injected from data.
     */
    protected function assertNoInjection(string $html): void
    {
        $crawler = $this->crawler($html);
        self::assertCount(0, $crawler->filter('script'), 'Injected <script>: '.$html);
        self::assertCount(0, $crawler->filter('[onload], [onerror], [onmouseover], [onclick], [onfocus]'), 'Injected event handler: '.$html);
        self::assertCount(0, $crawler->filter('svg:not([aria-hidden="true"])'), 'Injected <svg>: '.$html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<!--', $html);
        foreach ($crawler->filter('[href], [src]') as $element) {
            \assert($element instanceof \DOMElement);
            foreach (['href', 'src'] as $attribute) {
                $url = strtolower(preg_replace('/\s+/', '', $element->getAttribute($attribute)) ?? '');
                self::assertFalse(str_starts_with($url, 'javascript:') || str_starts_with($url, 'data:'), 'Unsafe URL: '.$html);
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function xssVectors(): iterable
    {
        yield 'script' => ['<script>alert(1)</script>'];
        yield 'attribute break-out' => ['"><svg onload=alert(1)>'];
        yield 'single quote break-out' => ["x'onmouseover='alert(1)"];
        yield 'javascript url' => ['javascript:alert(1)'];
        yield 'obfuscated javascript url' => [" JaVa\nScRiPt:alert(1)"];
        yield 'data url' => ['data:text/html,<script>alert(1)</script>'];
        yield 'comment' => ['<!--<script>'];
        yield 'entities' => ['&lt;b&gt; &amp; &quot;'];
    }
}
