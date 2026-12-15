<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Value\ValueRenderer;
use Twig\Markup;

/**
 * Formats a \DateTimeInterface with a PHP date() format.
 *
 *     Format::date()                          // "page_render.date_format" (default "d.m.Y H:i") in the Twig timezone
 *     Format::date('d.m.Y')                   // date only
 *     Format::date('H:i', 'UTC')              // in a given timezone
 *     Format::date('d.m.Y', timezone: false)  // in the timezone of the value itself (e.g. DATE columns)
 *
 * The date is converted to the Twig timezone (twig.date.timezone, see FormatContext::$timezone) unless a timezone is given.
 * Any other value (strings included: they are never parsed) is returned unchanged; null stays null.
 */
final class DateFormatter implements FormatterInterface
{
    /** null: the Twig timezone; false: keep the timezone of the value */
    public private(set) \DateTimeZone|false|null $timezone;

    /**
     * @param string|null                    $format   PHP date() format; null uses FormatContext::dateFormat() ("page_render.date_format")
     * @param \DateTimeZone|string|false|null $timezone target timezone (identifier or object); null: the Twig timezone; false: do not convert
     */
    public function __construct(
        public private(set) ?string $format = null,
        \DateTimeZone|string|false|null $timezone = null,
    ) {
        if (null !== $format && '' === trim($format)) {
            throw new InvalidArgumentException('DateFormatter: the date format cannot be empty. Pass a PHP date() format like "d.m.Y" or null for the configured "page_render.date_format".');
        }
        $this->timezone = \is_string($timezone) ? self::createTimezone($timezone) : $timezone;
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        if ($value instanceof Markup || !$value instanceof \DateTimeInterface) {
            return $value;
        }

        $timezone = match (true) {
            false === $this->timezone => null,
            null === $this->timezone => $context->timezone,
            default => $this->timezone,
        };

        return ValueRenderer::formatDate($value, $this->format ?? $context->dateFormat(), $timezone);
    }

    private static function createTimezone(string $timezone): \DateTimeZone
    {
        try {
            return new \DateTimeZone($timezone);
        } catch (\Exception $e) {
            throw new InvalidArgumentException(\sprintf('DateFormatter: unknown timezone "%s". Use an identifier like "Europe/Moscow" or "UTC", a \DateTimeZone, null (Twig timezone) or false (keep the timezone of the value).', $timezone), 0, $e);
        }
    }
}
