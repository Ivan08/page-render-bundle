<?php

declare(strict_types=1);

namespace PageRender\Formatter;

/**
 * Formats the value with a Closure(value, FormatContext): mixed.
 *
 *     Format::callback(fn (?Money $m): ?string => $m?->format())
 *     Format::callback(fn (mixed $v, FormatContext $ctx): string => $ctx->translate('…'))
 *
 * The callback is called for every value (null included). Return text (it is escaped afterwards) or Twig\Markup for HTML;
 * code that returns Markup MUST escape every piece of data it embeds (PageRender\Value\Html or FormatContext::render()).
 */
final class CallbackFormatter implements FormatterInterface
{
    /**
     * @param \Closure(mixed, FormatContext): mixed $callback
     */
    public function __construct(private readonly \Closure $callback)
    {
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        return ($this->callback)($value, $context);
    }
}
