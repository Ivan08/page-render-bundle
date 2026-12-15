<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Table;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Table\Sort;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class SortTest extends TestCase
{
    private const array ALLOWED = ['name' => 'u.name', 'created' => 'u.createdAt'];

    public function testFromRequestAcceptsAllowedField(): void
    {
        $sort = Sort::fromRequest(new Request(['sort' => 'created', 'direction' => 'desc']), self::ALLOWED);

        self::assertSame('created', $sort->field);
        self::assertSame('desc', $sort->direction);
        self::assertSame('u.createdAt', $sort->expression);
        self::assertTrue($sort->isSorted());
        self::assertTrue($sort->isSortedBy('created'));
        self::assertFalse($sort->isSortedBy('name'));
        self::assertTrue($sort->isDescending());
    }

    public function testNotAllowedFieldFallsBackToDefault(): void
    {
        $sort = Sort::fromRequest(new Request(['sort' => 'password', 'direction' => 'desc']), self::ALLOWED, 'name');

        self::assertSame('name', $sort->field);
        self::assertSame('u.name', $sort->expression);
        self::assertSame('desc', $sort->direction);
    }

    public function testInjectionAttemptNeverReachesTheExpression(): void
    {
        $sort = Sort::fromRequest(new Request(['sort' => 'u.name; DROP TABLE users', 'direction' => 'asc, (SELECT 1)']), self::ALLOWED);

        self::assertNull($sort->field);
        self::assertNull($sort->expression);
        self::assertSame('asc', $sort->direction);
        self::assertFalse($sort->isSorted());
    }

    public function testExpressionKeyIsNotAField(): void
    {
        // The expression "u.name" is not a public field name.
        self::assertNull(Sort::fromRequest(new Request(['sort' => 'u.name']), self::ALLOWED)->field);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function directions(): iterable
    {
        yield 'asc' => ['asc', 'asc'];
        yield 'desc' => ['desc', 'desc'];
        yield 'upper case' => ['DESC', 'desc'];
        yield 'mixed case' => ['Desc', 'desc'];
        yield 'invalid' => ['sideways', 'asc'];
        yield 'empty' => ['', 'asc'];
        yield 'array' => [['desc'], 'asc'];
        yield 'missing' => [null, 'asc'];
    }

    #[DataProvider('directions')]
    public function testDirectionIsNormalized(mixed $direction, string $expected): void
    {
        $query = ['sort' => 'name'];
        if (null !== $direction) {
            $query['direction'] = $direction;
        }

        self::assertSame($expected, Sort::fromRequest(new Request($query), self::ALLOWED)->direction);
    }

    public function testDefaultDirectionIsUsedForInvalidDirection(): void
    {
        $sort = Sort::fromRequest(new Request(['direction' => 'nope']), self::ALLOWED, 'created', Sort::DESC);

        self::assertSame('created', $sort->field);
        self::assertSame('desc', $sort->direction);
    }

    public function testArrayFieldIsIgnored(): void
    {
        self::assertSame('name', Sort::fromRequest(new Request(['sort' => ['created']]), self::ALLOWED, 'name')->field);
    }

    public function testListOfFieldsUsesFieldsAsExpressions(): void
    {
        $sort = Sort::fromRequest(new Request(['sort' => 'email']), ['name', 'email']);

        self::assertSame('email', $sort->field);
        self::assertSame('email', $sort->expression);
        self::assertSame(['name' => 'name', 'email' => 'email'], $sort->allowed);
    }

    public function testCustomParameters(): void
    {
        $request = new Request(['sort' => 'name', 'direction' => 'asc', 'users_sort' => 'created', 'users_dir' => 'desc']);
        $sort = Sort::fromRequest($request, self::ALLOWED, null, Sort::ASC, 'users_sort', 'users_dir');

        self::assertSame('created', $sort->field);
        self::assertSame('desc', $sort->direction);
        self::assertSame('users_sort', $sort->parameter);
        self::assertSame('users_dir', $sort->directionParameter);
    }

    public function testToggledDirection(): void
    {
        $asc = new Sort(self::ALLOWED, 'name');
        $desc = new Sort(self::ALLOWED, 'name', Sort::DESC);

        self::assertSame('desc', $asc->toggledDirection('name'));
        self::assertSame('asc', $desc->toggledDirection('name'));
        self::assertSame('asc', $asc->toggledDirection('created'));
        self::assertSame('asc', $desc->toggledDirection('created'));
        self::assertSame('asc', new Sort(self::ALLOWED)->toggledDirection('name'));
    }

    public function testIsAllowed(): void
    {
        $sort = new Sort(self::ALLOWED);

        self::assertTrue($sort->isAllowed('name'));
        self::assertFalse($sort->isAllowed('u.name'));
        self::assertFalse($sort->isAllowed('email'));
    }

    public function testWithField(): void
    {
        $sort = new Sort(self::ALLOWED, 'name', Sort::DESC, 'users_sort', 'users_dir')->withField('created');

        self::assertSame('created', $sort->field);
        self::assertSame('desc', $sort->direction);
        self::assertSame('users_sort', $sort->parameter);
        self::assertSame('u.createdAt', $sort->expression);
    }

    public function testConstructorRejectsNotAllowedField(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Sort field "email" is not allowed. Allowed fields: "name", "created".');

        new Sort(self::ALLOWED, 'email');
    }

    public function testNotAllowedDefaultIsReported(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Sort::fromRequest(new Request(), self::ALLOWED, 'email');
    }

    public function testConstructorRejectsInvalidDirection(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Sort(self::ALLOWED, 'name', 'up');
    }

    public function testEmptyAllowListIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Sort([]);
    }

    public function testEmptyExpressionIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Sort(['name' => ' ']);
    }

    public function testInvalidParameterNameIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Sort(self::ALLOWED, null, Sort::ASC, 'sort[users]');
    }

    public function testSameParameterForFieldAndDirectionIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Sort(self::ALLOWED, null, Sort::ASC, 'sort', 'sort');
    }
}
