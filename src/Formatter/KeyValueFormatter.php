<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Formatter\Internal\Values;
use PageRender\Value\Html;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

/**
 * Renders an associative array (or a Traversable / \stdClass, e.g. a JSON column) as a description list
 * (@PageRender/formatter/key_value.html.twig).
 *
 *     Format::keyValue()
 *     Format::keyValue(['utm_source' => 'Источник', 'utm_medium' => new TranslatableMessage('utm.medium')])
 *     Format::keyValue(item: Format::truncate(80))
 *
 * Keys are shown through the labels map or as is (escaped). Values go through the item formatter (if any); without one,
 * nested associative arrays become nested lists (up to 8 levels), lists are joined with ", ", null shows the empty value.
 * Returns Markup; an empty value gives null. Other values are returned unchanged. Requires a Twig environment.
 */
final class KeyValueFormatter implements FormatterInterface
{
    public const string TEMPLATE = '@PageRender/formatter/key_value.html.twig';

    private const int MAX_DEPTH = 8;

    /** @var array<array-key, string|TranslatableInterface> */
    public private(set) array $labels;

    /**
     * @param array<array-key, string|TranslatableInterface> $labels key => label
     * @param FormatterInterface|null                         $item   formatter applied to every value
     */
    public function __construct(array $labels = [], public readonly ?FormatterInterface $item = null)
    {
        $this->labels = Values::labels($labels, 'KeyValueFormatter');
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        return $this->renderMap($value, $context, 0) ?? (self::isMap($value) ? null : $value);
    }

    private function renderMap(mixed $value, FormatContext $context, int $depth): ?Markup
    {
        if (!self::isMap($value)) {
            return null;
        }
        /** @var iterable<mixed>|\stdClass $value */
        $entries = [];
        foreach ($value instanceof \stdClass ? get_object_vars($value) : $value as $key => $item) {
            $label = (\is_string($key) || \is_int($key)) && \array_key_exists($key, $this->labels)
                ? $context->translate($this->labels[$key])
                : self::keyText($key, $context);
            $entries[] = ['key' => $label, 'value' => $this->renderValue($item, $context, $depth)];
        }

        if ([] === $entries) {
            return null;
        }

        return $context->render(self::TEMPLATE, ['entries' => $entries]);
    }

    private function renderValue(mixed $item, FormatContext $context, int $depth): Markup
    {
        if (null !== $this->item) {
            $item = $this->item->format($item, $context->withOriginal($item));
        } elseif ($depth < self::MAX_DEPTH && self::isNested($item)) {
            $nested = $this->renderMap($item, $context, $depth + 1);
            if (null !== $nested) {
                return $nested;
            }
        }

        return $item instanceof Markup ? $item : Html::text($context->text($item));
    }

    private static function isMap(mixed $value): bool
    {
        return (is_iterable($value) || $value instanceof \stdClass) && !$value instanceof Markup;
    }

    /**
     * Associative arrays and objects are rendered as nested lists, plain lists (["a", "b"]) as text.
     */
    private static function isNested(mixed $value): bool
    {
        return $value instanceof \stdClass || (\is_array($value) && [] !== $value && !array_is_list($value));
    }

    private static function keyText(mixed $key, FormatContext $context): string
    {
        return \is_string($key) || \is_int($key) ? (string) $key : $context->text($key);
    }
}
