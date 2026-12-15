<?php

declare(strict_types=1);

namespace PageRender\Exception;

/**
 * A property path could not be read from an object (typo, private property without getter, ...).
 */
final class UnreadablePathException extends \RuntimeException implements ExceptionInterface
{
    public static function create(string $path, mixed $source, ?\Throwable $previous = null): self
    {
        return new self(\sprintf(
            'Cannot read path "%s" from value of type "%s"%s',
            $path,
            get_debug_type($source),
            null !== $previous ? ': '.$previous->getMessage() : '.',
        ), 0, $previous);
    }
}
