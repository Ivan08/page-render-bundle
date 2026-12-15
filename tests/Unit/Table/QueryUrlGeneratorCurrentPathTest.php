<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Table;

use PageRender\Pagination\QueryUrlGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * QueryUrlGenerator::currentPath(): the shared guarded "current path" (also used by form reset links and actions).
 */
final class QueryUrlGeneratorCurrentPathTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function paths(): iterable
    {
        yield 'plain' => ['/items/5?q=a', '/items/5'];
        yield 'root' => ['/', '/'];
        yield 'double slash' => ['//evil.example/x?q=a', '/evil.example/x'];
        yield 'slash backslash' => ['/\evil.example/x', '/evil.example/x'];
        yield 'slash backslash slash' => ['/\/evil.example/x', '/evil.example/x'];
        yield 'many slashes' => ['////evil.example', '/evil.example'];
    }

    #[DataProvider('paths')]
    public function testCurrentPathIsNeverProtocolRelative(string $requestUri, string $expected): void
    {
        $request = new Request([], [], [], [], [], ['REQUEST_URI' => $requestUri]);

        self::assertSame($expected, QueryUrlGenerator::currentPath($request));
    }

    public function testBaseUrlIsKept(): void
    {
        $request = new Request([], [], [], [], [], ['REQUEST_URI' => '/app/index.php/items', 'SCRIPT_NAME' => '/app/index.php', 'SCRIPT_FILENAME' => '/var/www/app/index.php']);

        self::assertSame('/app/index.php/items', QueryUrlGenerator::currentPath($request));
    }
}
