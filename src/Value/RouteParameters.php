<?php

declare(strict_types=1);

namespace PageRender\Value;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Normalizes route parameters before URL generation: BackedEnum -> value, \Stringable -> string (recursively in arrays).
 */
final class RouteParameters
{
    private function __construct()
    {
    }

    /**
     * @param array<array-key, mixed> $parameters
     *
     * @return array<array-key, mixed>
     */
    public static function normalize(array $parameters): array
    {
        return array_map(static fn (mixed $value): mixed => self::normalizeValue($value), $parameters);
    }

    public static function normalizeValue(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \Stringable && !$value instanceof TranslatableInterface => (string) $value,
            \is_array($value) => self::normalize($value),
            default => $value,
        };
    }
}
