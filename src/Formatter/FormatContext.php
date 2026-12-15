<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Exception\LogicException;
use PageRender\Value\Html;
use PageRender\Value\RouteParameters;
use PageRender\Value\ValueAccessor;
use PageRender\Value\ValueRenderer;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Environment;
use Twig\Markup;

/**
 * Everything a formatter may need while formatting one value. Created by ValueRenderer for every rendered value.
 */
final readonly class FormatContext
{
    public function __construct(
        private ValueRenderer $renderer,
        /** The value read from the row before any formatter was applied. */
        public mixed $original,
        /** The row the value was read from (table row, details subject) or null. */
        public mixed $row = null,
        /** Whether a row is available ($row may legitimately be null). */
        public bool $hasRow = false,
        /** The property path the value was read from, if any (for error messages). */
        public ?string $path = null,
        public ?Environment $twig = null,
        public \DateTimeZone $timezone = new \DateTimeZone('UTC'),
    ) {
    }

    /**
     * A copy of this context for a nested value (an item of a list, a value of a map): item formatters then see the item
     * as $original, while the row stays the same.
     */
    public function withOriginal(mixed $original): self
    {
        return new self($this->renderer, $original, $this->row, $this->hasRow, $this->path, $this->twig, $this->timezone);
    }

    /**
     * Default text representation of a value (see ValueRenderer::toText()).
     */
    public function text(mixed $value): string
    {
        return $this->renderer->toText($value, $this->path, $this->timezone);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function translate(string|TranslatableInterface|null $message, array $parameters = [], ?string $domain = null): string
    {
        return $this->renderer->translate($message, $parameters, $domain);
    }

    public function emptyValue(): string
    {
        return $this->renderer->getEmptyValue();
    }

    public function dateFormat(): string
    {
        return $this->renderer->getDateFormat();
    }

    public function accessor(): ValueAccessor
    {
        return $this->renderer->getAccessor();
    }

    /**
     * Resolves RowPath / Closure(row) parameters against the current row.
     */
    public function resolve(mixed $parameter): mixed
    {
        return $this->renderer->getAccessor()->resolve($parameter, $this->row, $this->hasRow);
    }

    /**
     * @param array<array-key, mixed> $parameters
     */
    public function generateUrl(string $route, array $parameters = []): string
    {
        $generator = $this->renderer->getUrlGenerator() ?? throw new LogicException('No URL generator is available (symfony/routing is not configured).');

        $resolved = RouteParameters::normalize($this->renderer->getAccessor()->resolveAll($parameters, $this->row, $this->hasRow));

        return $generator->generate($route, $resolved, UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    /**
     * Renders a Twig template (e.g. "@PageRender/formatter/badge.html.twig") and returns trusted Markup.
     *
     * @param array<string, mixed> $variables
     */
    public function render(string $template, array $variables = []): Markup
    {
        $twig = $this->twig ?? throw new LogicException(\sprintf('Cannot render "%s": no Twig environment in the format context.', $template));

        return Html::markup($twig->render($template, $variables));
    }
}
