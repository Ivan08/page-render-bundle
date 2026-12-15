<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter\Fixture;

/**
 * \Stringable value object.
 */
final readonly class Money implements \Stringable
{
    public function __construct(public string $amount)
    {
    }

    public function __toString(): string
    {
        return $this->amount;
    }
}
