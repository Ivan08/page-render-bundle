<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Formatter\Internal\Values;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

/**
 * Human-readable label of an enum case.
 *
 *     Format::enumLabel()                                          // TranslatableInterface or label()/getLabel() of the enum
 *     Format::enumLabel(['Draft' => 'Черновик', 'published' => new TranslatableMessage('status.published')])
 *
 * Resolution order for a UnitEnum:
 *  1. the labels map, by case name or by backing value;
 *  2. TranslatableInterface (the enum is translated);
 *  3. a public non-static label() or getLabel() method without required arguments (may return string|TranslatableInterface);
 *  4. the default text (BackedEnum value, UnitEnum case name).
 *
 * Plain strings and ints (e.g. statuses stored as strings) are looked up in the labels map too and returned unchanged when
 * missing. Any other value is returned unchanged; null stays null.
 */
final class EnumLabelFormatter implements FormatterInterface
{
    /** @var array<array-key, string|TranslatableInterface> */
    public private(set) array $labels;

    /**
     * @param array<array-key, string|TranslatableInterface> $labels case name or backing value => label
     */
    public function __construct(array $labels = [])
    {
        $this->labels = Values::labels($labels, 'EnumLabelFormatter');
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        if ($value instanceof Markup) {
            return $value;
        }

        if ($value instanceof \UnitEnum) {
            $label = Values::lookup($this->labels, $value);
            if (null !== $label) {
                return $context->translate($label);
            }

            return Values::enumLabel($value, $context) ?? $context->text($value);
        }

        if (\is_string($value) || \is_int($value)) {
            $label = Values::lookup($this->labels, $value);

            return null !== $label ? $context->translate($label) : $value;
        }

        return $value;
    }
}
