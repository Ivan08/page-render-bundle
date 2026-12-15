<?php

declare(strict_types=1);

namespace PageRender\Twig;

use PageRender\Formatter\FormatterInterface;
use PageRender\Value\Html;
use PageRender\Value\ValueRenderer;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Environment;
use Twig\Extension\RuntimeExtensionInterface;
use Twig\Markup;

final readonly class ValueRuntime implements RuntimeExtensionInterface
{
    public function __construct(private ValueRenderer $renderer)
    {
    }

    /**
     * @param iterable<FormatterInterface>|FormatterInterface $formatters
     */
    public function value(Environment $env, mixed $value, iterable|FormatterInterface $formatters = [], mixed $row = null): Markup
    {
        return $this->renderer->render($value, $formatters instanceof FormatterInterface ? [$formatters] : $formatters, $row, null !== $row, null, $env);
    }

    /**
     * @param string|\Closure(mixed): mixed                $path
     * @param iterable<FormatterInterface>|FormatterInterface $formatters
     */
    public function path(Environment $env, mixed $row, string|\Closure $path, iterable|FormatterInterface $formatters = []): Markup
    {
        return $this->renderer->renderPath($row, $path, $formatters instanceof FormatterInterface ? [$formatters] : $formatters, $env);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function text(string|TranslatableInterface|null $label, array $parameters = [], ?string $domain = null): string
    {
        return $this->renderer->translate($label, $parameters, $domain);
    }

    public function json(mixed $data, bool $pretty = false): string
    {
        return Html::json($data, $pretty);
    }
}
