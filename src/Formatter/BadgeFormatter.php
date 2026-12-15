<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Action\Variant;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Formatter\Internal\Values;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

/**
 * Renders the value as a coloured badge (@PageRender/components/badge.html.twig).
 *
 *     Format::badge(['active' => Variant::Success, 'blocked' => Variant::Danger])
 *     Format::badge([Status::Published->value => 'success'], [Status::Draft->name => 'Черновик'])
 *     Format::badge(fn (Status $s): Variant => $s->variant())          // variant from the enum itself
 *     Format::booleanBadge('Активен', 'Заблокирован')                   // true: success, false: secondary
 *
 * Variant and label lookup keys: BackedEnum value (or case name), UnitEnum case name, bool (true/false keys, i.e. 1/0, or
 * "true"/"false"), string and int values. Unknown values get the default variant. The incoming value is looked up first,
 * then the original value, so the badge keeps its colour after text formatters (e.g. Format::truncate()).
 *
 * Label: the labels map, else the enum label (TranslatableInterface enums are translated, a public label()/getLabel()
 * method is used), else the text of the value. Markup input (e.g. from Format::truncate()) is used as the badge content.
 * null stays null (the empty value is printed), "" stays "". Requires a Twig environment in the format context.
 */
final class BadgeFormatter implements FormatterInterface
{
    public const string TEMPLATE = '@PageRender/components/badge.html.twig';

    /** @var array<array-key, Variant>|\Closure(mixed): (Variant|string|null) */
    public private(set) array|\Closure $variants;
    /** @var array<array-key, string|TranslatableInterface> */
    public private(set) array $labels;
    public private(set) Variant $default;

    /**
     * @param array<array-key, Variant|string>|\Closure(mixed): (Variant|string|null) $variants value => variant, or a resolver
     *                                                                                          receiving the value (null: default)
     * @param array<array-key, string|TranslatableInterface>                          $labels   value => label
     * @param Variant|string                                                          $default  variant of unknown values
     */
    public function __construct(array|\Closure $variants = [], array $labels = [], Variant|string $default = Variant::Secondary)
    {
        if (\is_array($variants)) {
            $normalized = [];
            foreach ($variants as $key => $variant) {
                if (!$variant instanceof Variant && !\is_string($variant)) {
                    throw new InvalidArgumentException(\sprintf('BadgeFormatter: the variant for key "%s" must be a %s or a string, got "%s".', $key, Variant::class, get_debug_type($variant)));
                }
                $normalized[$key] = Values::variant($variant, 'BadgeFormatter');
            }
            $variants = $normalized;
        }
        $this->variants = $variants;
        $this->labels = Values::labels($labels, 'BadgeFormatter');
        $this->default = Values::variant($default, 'BadgeFormatter');
    }

    /**
     * Badge for booleans: true -> $trueVariant (success), false -> $falseVariant (secondary).
     *
     * @param string|TranslatableInterface|null $true  label for true (null: translated "Yes")
     * @param string|TranslatableInterface|null $false label for false (null: translated "No")
     */
    public static function boolean(
        string|TranslatableInterface|null $true = null,
        string|TranslatableInterface|null $false = null,
        Variant|string $trueVariant = Variant::Success,
        Variant|string $falseVariant = Variant::Secondary,
    ): self {
        $labels = [];
        if (null !== $true) {
            $labels[1] = $true;
        }
        if (null !== $false) {
            $labels[0] = $false;
        }

        return new self([1 => $trueVariant, 0 => $falseVariant], $labels);
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        if (null === $value) {
            return null;
        }

        $label = Values::lookup($this->labels, $value, $context->original);
        if (null !== $label) {
            $content = $context->translate($label);
        } elseif ($value instanceof Markup) {
            $content = $value;
        } elseif ($value instanceof \UnitEnum && null !== ($enumLabel = Values::enumLabel($value, $context))) {
            $content = $enumLabel;
        } else {
            $content = $context->text($value);
        }

        if ('' === (string) $content) {
            return $value;
        }

        return $context->render(self::TEMPLATE, [
            'label' => $content,
            'variant' => $this->resolveVariant($value, $context),
            'title' => null,
        ]);
    }

    private function resolveVariant(mixed $value, FormatContext $context): Variant
    {
        if ($this->variants instanceof \Closure) {
            $variant = ($this->variants)($value instanceof Markup ? $context->original : $value);
            if (null === $variant) {
                return $this->default;
            }
            if (!$variant instanceof Variant && !\is_string($variant)) {
                throw new InvalidArgumentException(\sprintf('BadgeFormatter: the variant resolver must return a %s, a string or null, got "%s".', Variant::class, get_debug_type($variant)));
            }

            return Values::variant($variant, 'BadgeFormatter');
        }

        return Values::lookup($this->variants, $value, $context->original) ?? $this->default;
    }
}
