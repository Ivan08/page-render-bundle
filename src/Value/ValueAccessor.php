<?php

declare(strict_types=1);

namespace PageRender\Value;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Exception\UnreadablePathException;
use Symfony\Component\PropertyAccess\Exception\AccessException;
use Symfony\Component\PropertyAccess\Exception\NoSuchPropertyException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\PropertyAccess\Exception\UninitializedPropertyException;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * Reads values from rows: dot paths ("author.address.city") over objects and arrays, or a Closure(row).
 *
 * - arrays / ArrayAccess: missing keys give null;
 * - objects: getters, isX()/hasX()/canX(), public properties (Symfony PropertyAccess); an unreadable property throws
 *   UnreadablePathException (typos must not silently render as empty cells);
 * - a null in the middle of the path gives null;
 * - uninitialized typed properties give null.
 */
final class ValueAccessor
{
    private readonly PropertyAccessorInterface $propertyAccessor;

    public function __construct(?PropertyAccessorInterface $propertyAccessor = null)
    {
        $this->propertyAccessor = $propertyAccessor ?? PropertyAccess::createPropertyAccessorBuilder()
            ->disableExceptionOnInvalidIndex()
            ->getPropertyAccessor();
    }

    /**
     * @param string|\Closure(mixed): mixed $path
     */
    public function get(mixed $source, string|\Closure $path): mixed
    {
        if ($path instanceof \Closure) {
            return $path($source);
        }
        if ('' === $path) {
            throw new InvalidArgumentException('A value path cannot be empty.');
        }

        $segments = explode('.', $path);
        if (\in_array('', $segments, true)) {
            throw new InvalidArgumentException(\sprintf('Invalid value path "%s": empty segment.', $path));
        }

        $current = $source;
        foreach ($segments as $segment) {
            if (null === $current) {
                return null;
            }
            if (\is_array($current)) {
                $current = $current[$segment] ?? null;
                continue;
            }
            if (\is_object($current)) {
                $current = $this->readObject($current, $segment, $path, $source);
                continue;
            }

            throw UnreadablePathException::create($path, $source);
        }

        return $current;
    }

    /**
     * Resolves a parameter that may reference the row: RowPath and Closure(row) are resolved, anything else is returned as is.
     */
    public function resolve(mixed $parameter, mixed $row, bool $hasRow = true): mixed
    {
        if ($parameter instanceof RowPath) {
            if (!$hasRow) {
                throw new LogicException(\sprintf('Row::path("%s") is used outside of a row context (table row or details subject).', $parameter->path));
            }

            return $this->get($row, $parameter->path);
        }
        if ($parameter instanceof \Closure) {
            return $parameter($row);
        }

        return $parameter;
    }

    /**
     * @param array<array-key, mixed> $parameters
     *
     * @return array<array-key, mixed>
     */
    public function resolveAll(array $parameters, mixed $row, bool $hasRow = true): array
    {
        $resolved = [];
        foreach ($parameters as $key => $parameter) {
            $resolved[$key] = $this->resolve($parameter, $row, $hasRow);
        }

        return $resolved;
    }

    private function readObject(object $object, string $segment, string $path, mixed $source): mixed
    {
        try {
            return $this->propertyAccessor->getValue($object, $segment);
        } catch (UninitializedPropertyException) {
            return null;
        } catch (NoSuchPropertyException|AccessException|UnexpectedTypeException $e) {
            if ($object instanceof \ArrayAccess) {
                return $object->offsetExists($segment) ? $object->offsetGet($segment) : null;
            }

            throw UnreadablePathException::create($path, $source, $e);
        }
    }
}
