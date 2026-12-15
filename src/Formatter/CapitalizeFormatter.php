<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

/**
 * Upper-cases the first letter (multibyte-safe: "иван" -> "Иван"); the rest of the text is kept as is.
 *
 *     Format::capitalize()
 *
 * Works on strings and on the text of \Stringable, TranslatableInterface and enums. Markup, null, numbers, booleans,
 * dates, iterables and other objects are returned unchanged.
 */
final class CapitalizeFormatter implements FormatterInterface
{
    public function format(mixed $value, FormatContext $context): mixed
    {
        $text = match (true) {
            $value instanceof Markup => null,
            \is_string($value) => $value,
            $value instanceof \Stringable, $value instanceof TranslatableInterface, $value instanceof \UnitEnum => $context->text($value),
            default => null,
        };

        return null === $text ? $value : mb_ucfirst($text, 'UTF-8');
    }
}
