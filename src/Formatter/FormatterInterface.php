<?php

declare(strict_types=1);

namespace PageRender\Formatter;

/**
 * Transforms a value before it is printed (table cell, details row, ...).
 *
 * Contract:
 * - $value is the output of the previous formatter (the original value for the first one; see FormatContext::$original);
 * - return any value ValueRenderer can print as text (scalar, null, \Stringable, enum, date, iterable, TranslatableInterface),
 *   it is escaped afterwards; or return \Twig\Markup for trusted HTML. Code that builds Markup MUST escape every
 *   piece of data it embeds (use PageRender\Value\Html or a Twig template via FormatContext::render()).
 * - text formatters must return Markup input unchanged (HTML formatters should be the last in a chain).
 */
interface FormatterInterface
{
    public function format(mixed $value, FormatContext $context): mixed;
}
