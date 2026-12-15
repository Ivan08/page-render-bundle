<?php

declare(strict_types=1);

namespace PageRender\Formatter\Internal;

use PageRender\Action\Variant;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Formatter\FormatContext;
use PageRender\Value\Html;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

/**
 * Shared helpers of the built-in formatters (map lookups, enum labels, URL sources).
 *
 * @internal
 */
final class Values
{
    /** @var array<class-string, string|false> enum class => name of its public no-argument label method (false: none) */
    private static array $labelMethods = [];

    private function __construct()
    {
    }

    /**
     * Keys under which a value is looked up in a user map (variants, labels):
     * BackedEnum -> value, then case name; UnitEnum -> case name; bool -> 1/0 (so [true => …, false => …] works), then "true"/"false";
     * string/int -> itself; float and \Stringable -> string. Other values have no key.
     *
     * @return list<array-key>
     */
    public static function keys(mixed $value): array
    {
        return match (true) {
            $value instanceof \BackedEnum => [$value->value, $value->name],
            $value instanceof \UnitEnum => [$value->name],
            \is_bool($value) => [(int) $value, $value ? 'true' : 'false'],
            \is_string($value), \is_int($value) => [$value],
            \is_float($value) => [(string) $value],
            $value instanceof \Stringable && !$value instanceof Markup => [(string) $value],
            default => [],
        };
    }

    /**
     * Finds the first entry of $map matching one of the candidate values (see keys()).
     *
     * @template T
     *
     * @param array<array-key, T> $map
     *
     * @return T|null
     */
    public static function lookup(array $map, mixed ...$candidates): mixed
    {
        if ([] === $map) {
            return null;
        }
        foreach ($candidates as $candidate) {
            foreach (self::keys($candidate) as $key) {
                if (\array_key_exists($key, $map)) {
                    return $map[$key];
                }
            }
        }

        return null;
    }

    /**
     * Label of an enum case: TranslatableInterface is translated, otherwise a public no-argument label()/getLabel() method is used.
     * Returns null when the enum has neither (the caller falls back to the default text).
     */
    public static function enumLabel(\UnitEnum $enum, FormatContext $context): ?string
    {
        if ($enum instanceof TranslatableInterface) {
            return $context->translate($enum);
        }

        $method = self::$labelMethods[$enum::class] ??= self::findLabelMethod($enum::class);
        if (false === $method) {
            return null;
        }

        $label = $enum->{$method}();

        return match (true) {
            \is_string($label) => $label,
            $label instanceof TranslatableInterface => $context->translate($label),
            $label instanceof \Stringable => (string) $label,
            default => throw new InvalidArgumentException(\sprintf('"%s::%s()" must return a string or a TranslatableInterface to be used as a label, got "%s".', $enum::class, $method, get_debug_type($label))),
        };
    }

    /**
     * Whether a value is a plain scalar-like value that can be used as text of a URL (not Markup, not an array or an arbitrary object).
     */
    public static function isPlain(mixed $value): bool
    {
        return \is_string($value)
            || \is_int($value)
            || \is_float($value)
            || $value instanceof \BackedEnum
            || ($value instanceof \Stringable && !$value instanceof Markup);
    }

    /**
     * The value a URL is built from (LinkFormatter::value()/url('{value}')/email()/tel(), ImageFormatter):
     * the original value when it is plain (text formatters placed before the link only change the visible text),
     * otherwise the incoming value when it is plain (inside Format::list(), after a callback on an object), otherwise null.
     */
    public static function source(mixed $value, FormatContext $context): mixed
    {
        if (self::isPlain($context->original)) {
            return $context->original;
        }

        return self::isPlain($value) ? $value : null;
    }

    /**
     * Text of the URL source (see source()), trimmed; null when there is nothing usable.
     */
    public static function sourceText(mixed $value, FormatContext $context): ?string
    {
        $source = self::source($value, $context);
        if (null === $source) {
            return null;
        }
        $text = trim($context->text($source));

        return '' === $text ? null : $text;
    }

    /**
     * Replaces "{value}" in a URL template with the percent-encoded value.
     *
     * Returns null (the caller renders plain text) when the value would escape the template's path: a "." or ".." segment
     * (browsers resolve them, and "%2e" is a dot too) or a value that turns the URL protocol-relative ("//host").
     *
     * @param bool $keepSlashes encode each path segment but keep "/" (relative file paths like "2024/01/a.png")
     */
    public static function substitute(string $template, string $value, bool $keepSlashes = false): ?string
    {
        $segments = $keepSlashes ? explode('/', $value) : [$value];
        foreach ($segments as $segment) {
            if ('.' === $segment || '..' === $segment) {
                return null;
            }
        }
        $url = str_replace('{value}', implode('/', array_map(rawurlencode(...), $segments)), $template);
        if (!str_starts_with($template, '//') && str_starts_with($url, '//')) {
            return null;
        }

        return $url;
    }

    /**
     * Checks a URL template given by the developer: its static part must be a safe URL.
     */
    public static function assertSafeTemplate(string $template, string $formatter): void
    {
        if ('' === trim($template)) {
            throw new InvalidArgumentException(\sprintf('%s: the URL cannot be empty.', $formatter));
        }
        if (null === Html::safeUrl(str_replace('{value}', 'x', $template))) {
            throw new InvalidArgumentException(\sprintf('%s: unsafe URL "%s". Only relative URLs and http(s)/mailto/tel URLs are allowed.', $formatter, $template));
        }
    }

    public static function variant(Variant|string $variant, string $formatter): Variant
    {
        if ($variant instanceof Variant) {
            return $variant;
        }

        return Variant::tryFrom($variant) ?? throw new InvalidArgumentException(\sprintf(
            '%s: unknown badge variant "%s". Use a %s case or one of: "%s".',
            $formatter,
            $variant,
            Variant::class,
            implode('", "', array_map(static fn (Variant $v): string => $v->value, Variant::cases())),
        ));
    }

    /**
     * @param array<mixed> $labels
     *
     * @return array<array-key, string|TranslatableInterface>
     */
    public static function labels(array $labels, string $formatter): array
    {
        foreach ($labels as $key => $label) {
            if (!\is_string($label) && !$label instanceof TranslatableInterface) {
                throw new InvalidArgumentException(\sprintf('%s: the label for key "%s" must be a string or a TranslatableInterface, got "%s".', $formatter, $key, get_debug_type($label)));
            }
        }

        /** @var array<array-key, string|TranslatableInterface> $labels */
        return $labels;
    }

    /**
     * @param class-string $class
     */
    private static function findLabelMethod(string $class): string|false
    {
        foreach (['label', 'getLabel'] as $name) {
            if (!method_exists($class, $name)) {
                continue;
            }
            $method = new \ReflectionMethod($class, $name);
            if ($method->isPublic() && !$method->isStatic() && 0 === $method->getNumberOfRequiredParameters()) {
                return $name;
            }
        }

        return false;
    }
}
