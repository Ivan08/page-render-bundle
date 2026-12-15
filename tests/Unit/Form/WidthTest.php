<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Form;

use PageRender\Form\Width;
use PHPUnit\Framework\TestCase;

final class WidthTest extends TestCase
{
    public function testSpans(): void
    {
        self::assertSame(12, Width::Full->span());
        self::assertSame(9, Width::ThreeQuarters->span());
        self::assertSame(8, Width::TwoThirds->span());
        self::assertSame(6, Width::Half->span());
        self::assertSame(4, Width::Third->span());
        self::assertSame(3, Width::Quarter->span());
    }

    public function testFitPicksTheWidestWidth(): void
    {
        self::assertSame(Width::Full, Width::fit(12));
        self::assertSame(Width::ThreeQuarters, Width::fit(11));
        self::assertSame(Width::Half, Width::fit(7));
        self::assertSame(Width::Third, Width::fit(5));
        self::assertSame(Width::Quarter, Width::fit(3));
        self::assertNull(Width::fit(2));
        self::assertNull(Width::fit(0));
    }
}
