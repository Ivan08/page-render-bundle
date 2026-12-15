<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Exception\InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

/**
 * Formats numbers with number_format().
 *
 * Defaults follow Russian typography: decimal comma and a non-breaking space (U+00A0) between thousands,
 * so 1234567.5 with 2 decimals becomes "1 234 567,50" and never wraps inside a table cell.
 *
 *     Format::number()                                  // "1 234 568"
 *     Format::number(2, suffix: "\u{00A0}₽")            // "1 234 567,50 ₽"
 *     Format::number(1, '.', ',', '%')                  // "12,345.6%"
 *
 * Accepts int, float and numeric strings (e.g. Doctrine DECIMAL columns; converted to float, so values with more than
 * ~15 significant digits lose precision). Any other value (bool, non-numeric strings, INF/NAN, objects) is returned
 * unchanged; null stays null.
 */
final class NumberFormatter implements FormatterInterface
{
    public const string DEFAULT_DECIMAL_POINT = ',';
    public const string DEFAULT_THOUSANDS_SEPARATOR = "\u{00A0}";

    /**
     * @param int                             $decimals     digits after the decimal point (>= 0)
     * @param string                          $decPoint     decimal separator
     * @param string                          $thousandsSep thousands separator
     * @param string|TranslatableInterface|null $suffix     appended as is (include the space yourself, e.g. "\u{00A0}₽")
     */
    public function __construct(
        public private(set) int $decimals = 0,
        public private(set) string $decPoint = self::DEFAULT_DECIMAL_POINT,
        public private(set) string $thousandsSep = self::DEFAULT_THOUSANDS_SEPARATOR,
        public private(set) string|TranslatableInterface|null $suffix = null,
    ) {
        if ($decimals < 0) {
            throw new InvalidArgumentException(\sprintf('NumberFormatter: the number of decimals must be 0 or greater, got %d.', $decimals));
        }
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        if ($value instanceof Markup) {
            return $value;
        }

        $number = match (true) {
            \is_int($value), \is_float($value) => (float) $value,
            \is_string($value) && is_numeric($value) => (float) $value,
            default => null,
        };
        if (null === $number || !is_finite($number)) {
            return $value;
        }

        $formatted = number_format($number, $this->decimals, $this->decPoint, $this->thousandsSep);

        return null === $this->suffix ? $formatted : $formatted.$context->translate($this->suffix);
    }
}
