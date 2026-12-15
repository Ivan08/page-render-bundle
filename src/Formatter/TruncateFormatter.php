<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Value\Html;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

/**
 * Shortens long text to $length characters (multibyte-safe, the ellipsis is counted), keeping the full text in a tooltip.
 *
 *     Format::truncate(40)                       // <span title="full text">first 39 chars…</span>
 *     Format::truncate(40, '...', title: false)  // plain text
 *
 * Works on the text of strings, numbers, \Stringable, TranslatableInterface, enums and dates. Text that already fits is
 * returned unchanged (the original type is kept, so a following Format::badge() still sees the enum). Markup, null,
 * booleans, iterables and other objects are returned unchanged.
 *
 * With $title (default) the result is Markup: <span title="…">; place HTML formatters such as Format::badge() or
 * Format::route() after it, they keep the Markup as their content.
 */
final class TruncateFormatter implements FormatterInterface
{
    /**
     * @param int    $length   maximum number of characters, the ellipsis included (>= 1)
     * @param string $ellipsis appended to shortened text
     * @param bool   $title    keep the full text in a title attribute (returns Markup)
     */
    public function __construct(
        public private(set) int $length = 50,
        public private(set) string $ellipsis = '…',
        public private(set) bool $title = true,
    ) {
        if ($length < 1) {
            throw new InvalidArgumentException(\sprintf('TruncateFormatter: the length must be at least 1, got %d.', $length));
        }
        if (mb_strlen($ellipsis, 'UTF-8') >= $length) {
            throw new InvalidArgumentException(\sprintf('TruncateFormatter: the ellipsis "%s" must be shorter than the length (%d).', $ellipsis, $length));
        }
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        $text = match (true) {
            $value instanceof Markup => null,
            \is_string($value) => $value,
            \is_int($value), \is_float($value), $value instanceof \Stringable, $value instanceof TranslatableInterface,
            $value instanceof \UnitEnum, $value instanceof \DateTimeInterface => $context->text($value),
            default => null,
        };
        if (null === $text || mb_strlen($text, 'UTF-8') <= $this->length) {
            return $value;
        }

        $cut = mb_substr($text, 0, $this->length - mb_strlen($this->ellipsis, 'UTF-8'), 'UTF-8');
        // Drop trailing whitespace ("Lorem …" -> "Lorem…"); keep the cut as is if it is not valid UTF-8.
        $short = (preg_replace('/[\s\p{Z}]+$/u', '', $cut) ?? $cut).$this->ellipsis;

        return $this->title ? Html::tag('span', ['title' => $text], $short) : $short;
    }
}
