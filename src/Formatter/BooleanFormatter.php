<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

/**
 * Text labels for booleans.
 *
 *     Format::boolean()                          // "Да" / "Нет" (translated, domain PageRenderBundle: value.yes / value.no)
 *     Format::boolean('Активен', 'Заблокирован')
 *     Format::boolean(new TranslatableMessage('user.active'), new TranslatableMessage('user.blocked'))
 *
 * Non-boolean values are returned unchanged; null stays null. For coloured labels use Format::booleanBadge().
 */
final class BooleanFormatter implements FormatterInterface
{
    /**
     * @param string|TranslatableInterface|null $true  label for true (null: translated "Yes")
     * @param string|TranslatableInterface|null $false label for false (null: translated "No")
     */
    public function __construct(
        public private(set) string|TranslatableInterface|null $true = null,
        public private(set) string|TranslatableInterface|null $false = null,
    ) {
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        if ($value instanceof Markup || !\is_bool($value)) {
            return $value;
        }

        $label = $value ? $this->true : $this->false;

        return null === $label ? $context->text($value) : $context->translate($label);
    }
}
