<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Action\Variant;
use PageRender\Value\Html;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

/**
 * Renders an iterable (array, Collection, generator) item by item.
 *
 *     Format::list()                                    // "a, b, c" (each item escaped)
 *     Format::list(Format::enumLabel(), ' / ')          // item formatter + separator
 *     Format::list(Format::route('app_tag_show', ['slug' => fn (Tag $t) => $t->slug]))   // see note below
 *     Format::badges(['php' => Variant::Info])          // each item as a badge, wrapped in a flex container
 *
 * Each item goes through the item formatter (if any) and is escaped unless the formatter returned Markup; items that are
 * (or become) null are skipped. The separator is escaped. Returns Markup; an empty iterable gives null (the empty value
 * is printed, Format::default() can replace it). Non-iterable values are returned unchanged.
 *
 * The item formatter receives a per-item context: FormatContext::$original is the item, $row is still the row.
 */
final class ListFormatter implements FormatterInterface
{
    public const string BADGES_TEMPLATE = '@PageRender/formatter/badges.html.twig';

    /** Rendered as a wrapped group of badges (see badges()). */
    public private(set) bool $badgeList = false;

    /**
     * @param FormatterInterface|null $item      formatter applied to every item
     * @param string                  $separator text between items (escaped)
     */
    public function __construct(
        public readonly ?FormatterInterface $item = null,
        public readonly string $separator = ', ',
    ) {
    }

    /**
     * Every item as a badge (see BadgeFormatter for the variant and label lookup).
     *
     * @param array<array-key, Variant|string>|\Closure(mixed): (Variant|string|null) $variants
     * @param array<array-key, string|TranslatableInterface>                          $labels
     */
    public static function badges(array|\Closure $variants = [], array $labels = [], Variant|string $default = Variant::Secondary): self
    {
        $list = new self(new BadgeFormatter($variants, $labels, $default), ' ');
        $list->badgeList = true;

        return $list;
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        if (!is_iterable($value)) {
            return $value;
        }

        $items = [];
        foreach ($value as $item) {
            if (null !== $this->item) {
                $item = $this->item->format($item, $context->withOriginal($item));
            }
            if (null === $item) {
                continue;
            }
            $items[] = $item instanceof Markup ? $item : Html::text($context->text($item));
        }

        if ([] === $items) {
            return null;
        }

        if ($this->badgeList) {
            return $context->render(self::BADGES_TEMPLATE, ['items' => $items]);
        }

        return Html::markup(implode(Html::escape($this->separator), array_map(strval(...), $items)));
    }
}
