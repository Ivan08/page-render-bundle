<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Value;

use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Value\RouteParameters;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;

final class RouteParametersTest extends TestCase
{
    public function testNormalize(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'slug';
            }
        };
        $translatable = new TranslatableMessage('x');

        self::assertSame(
            ['status' => 'draft', 'slug' => 'slug', 'id' => 1, 'filter' => ['status' => 'published'], 'label' => $translatable],
            RouteParameters::normalize(['status' => Status::Draft, 'slug' => $stringable, 'id' => 1, 'filter' => ['status' => Status::Published], 'label' => $translatable]),
        );
    }
}
