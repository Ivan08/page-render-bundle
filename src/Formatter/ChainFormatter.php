<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Exception\InvalidArgumentException;

/**
 * Runs several formatters in order with the same context, like the formatter list of a column or details field.
 * Useful where only one formatter is accepted (the item formatter of Format::list() / Format::keyValue()):
 *
 *     Format::list(Format::chain(Format::capitalize(), Format::badge(), Format::url('https://{value}.example.com/')))
 */
final class ChainFormatter implements FormatterInterface
{
    /** @var list<FormatterInterface> */
    public readonly array $formatters;

    public function __construct(FormatterInterface ...$formatters)
    {
        if ([] === $formatters) {
            throw new InvalidArgumentException('ChainFormatter needs at least one formatter.');
        }
        $this->formatters = array_values($formatters);
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        foreach ($this->formatters as $formatter) {
            $value = $formatter->format($value, $context);
        }

        return $value;
    }
}
