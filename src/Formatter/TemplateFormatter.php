<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Exception\InvalidArgumentException;

/**
 * Renders the value with a Twig template of the application (the template escapes the data through autoescape).
 *
 *     Format::template('admin/user/_avatar_cell.html.twig', ['size' => 32])
 *
 * The template receives: value (the incoming value; Markup from a previous formatter is printed as is), original (the value
 * before any formatter), row (the current row or null) and the given variables. It is rendered for every value, null
 * included, so it can decide how to show missing data. Requires a Twig environment in the format context.
 */
final class TemplateFormatter implements FormatterInterface
{
    /** Variables set by the formatter itself. */
    public const array RESERVED_VARIABLES = ['value', 'original', 'row'];

    /**
     * @param string               $template Twig template name
     * @param array<string, mixed> $vars     extra variables (cannot be named value, original or row)
     */
    public function __construct(
        public readonly string $template,
        public readonly array $vars = [],
    ) {
        if ('' === trim($template)) {
            throw new InvalidArgumentException('TemplateFormatter: the template name cannot be empty.');
        }
        $reserved = array_intersect(array_keys($vars), self::RESERVED_VARIABLES);
        if ([] !== $reserved) {
            throw new InvalidArgumentException(\sprintf('TemplateFormatter: the variable(s) "%s" are reserved (the template receives value, original and row). Rename them.', implode('", "', $reserved)));
        }
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        return $context->render($this->template, array_replace($this->vars, [
            'value' => $value,
            'original' => $context->original,
            'row' => $context->row,
        ]));
    }
}
