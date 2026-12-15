<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Replaces an empty value with a text.
 *
 *     Format::default('Не указано')
 *     Format::list(), Format::default(new TranslatableMessage('tags.none'))
 *
 * Empty means: null, "" and empty arrays / \Countable (an empty Twig\Markup included). Place it last, or after formatters
 * that turn empty values into null (e.g. Format::list()). Other values are returned unchanged.
 */
final class DefaultFormatter implements FormatterInterface
{
    public function __construct(public readonly string|TranslatableInterface $text)
    {
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        $empty = null === $value
            || '' === $value
            || [] === $value
            || ($value instanceof \Countable && 0 === \count($value));

        return $empty ? $context->translate($this->text) : $value;
    }
}
