<?php

declare(strict_types=1);

namespace PageRender\Exception;

/**
 * A value has no default text representation; a formatter must be configured for it.
 */
final class UnrenderableValueException extends \RuntimeException implements ExceptionInterface
{
    public static function create(mixed $value, ?string $path = null): self
    {
        return new self(\sprintf(
            'Cannot render a value of type "%s"%s as text. Configure a formatter (e.g. CallbackFormatter) or implement \Stringable / TranslatableInterface.',
            get_debug_type($value),
            null !== $path ? \sprintf(' at path "%s"', $path) : '',
        ));
    }
}
