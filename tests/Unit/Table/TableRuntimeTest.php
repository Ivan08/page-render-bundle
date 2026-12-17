<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Table;

use PageRender\Action\Action;
use PageRender\Action\ActionResolver;
use PageRender\Block\TableBlock;
use PageRender\Exception\LogicException;
use PageRender\Exception\UnreadablePathException;
use PageRender\Exception\UnrenderableValueException;
use PageRender\Formatter\FormatContext;
use PageRender\Formatter\FormatterInterface;
use PageRender\Security\AccessChecker;
use PageRender\Security\CsrfTokenProvider;
use PageRender\Table\Column;
use PageRender\Table\Sort;
use PageRender\Table\Twig\TableRuntime;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Unit\Table\Stub\StubAuthorizationChecker;
use PageRender\Value\Html;
use PageRender\Value\ValueRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class TableRuntimeTest extends TestCase
{
    public function testColumnsHideNotGrantedColumns(): void
    {
        $checker = new StubAuthorizationChecker(['ROLE_ADMIN' => true, 'ROLE_HR' => false]);
        $block = TableBlock::create([])
            ->column('Name', 'name')
            ->column('Salary', 'salary')->grantedIf('ROLE_HR')
            ->column('Email', 'email')->grantedIf('ROLE_ADMIN');

        $columns = self::runtime($checker)->columns($block);

        self::assertSame(['Name', 'Email'], array_map(static fn (Column $c): string => $c->describe(), $columns));
        self::assertSame([['ROLE_HR', null], ['ROLE_ADMIN', null]], $checker->calls, 'Columns are checked without subject.');
    }

    public function testColumnsWithoutSecurityExplainWhatToInstall(): void
    {
        $block = TableBlock::create([])->column('Salary', 'salary')->grantedIf('ROLE_HR');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('symfony/security-bundle');

        self::runtime()->columns($block);
    }

    public function testColumnsRejectSortFieldsOutsideTheAllowList(): void
    {
        $block = TableBlock::create([])
            ->sort(new Sort(['name' => 'i.name']))
            ->column('Name', 'name')->sortable()
            ->column('Email', 'email')->sortable();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Table column "Email" is sortable by "email", but the table Sort only allows "name".');

        self::runtime()->columns($block);
    }

    public function testCellEscapesValues(): void
    {
        $html = (string) self::runtime()->cell(self::twig(), Column::create('Name', 'name'), new Item(1, '<script>alert(1)</script>'));

        self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testCellWithClosurePath(): void
    {
        $column = Column::create('Label', static fn (mixed $item): string => Item::of($item)->name.' #'.Item::of($item)->id);

        self::assertSame('A &amp; B #3', (string) self::runtime()->cell(self::twig(), $column, new Item(3, 'A & B')));
    }

    public function testCellAppliesFormattersInOrder(): void
    {
        $upper = new class implements FormatterInterface {
            public function format(mixed $value, FormatContext $context): mixed
            {
                return strtoupper($context->text($value));
            }
        };
        $bold = new class implements FormatterInterface {
            public function format(mixed $value, FormatContext $context): mixed
            {
                return Html::tag('b', [], $context->text($value));
            }
        };

        $html = (string) self::runtime()->cell(self::twig(), Column::create('Name', 'name', $upper, $bold), new Item(1, '<i>x</i>'));

        self::assertSame('<b>&lt;I&gt;X&lt;/I&gt;</b>', $html);
    }

    public function testCellWithoutPathAndFormattersIsEmpty(): void
    {
        self::assertSame('', (string) self::runtime()->cell(self::twig(), Column::create('Actions'), new Item(1, 'x')));
    }

    public function testCellWithoutPathPassesTheRowToFormatters(): void
    {
        $formatter = new class implements FormatterInterface {
            public function format(mixed $value, FormatContext $context): mixed
            {
                \assert($context->row instanceof Item);

                return (null === $value ? 'null' : 'value').':'.$context->row->name;
            }
        };

        self::assertSame('null:&lt;b&gt;', (string) self::runtime()->cell(self::twig(), Column::create('Summary', null, $formatter), new Item(1, '<b>')));
    }

    public function testCellOfNullValueShowsEmptyValue(): void
    {
        self::assertSame('—', (string) self::runtime()->cell(self::twig(), Column::create('Email', 'email'), new Item(1, 'x')));
    }

    public function testUnreadablePathNamesTheColumn(): void
    {
        $this->expectException(UnreadablePathException::class);
        $this->expectExceptionMessage('Table column "Имя": Cannot read path "nmae"');

        self::runtime()->cell(self::twig(), Column::create('Имя', 'nmae'), new Item(1, 'x'));
    }

    public function testUnrenderableValueNamesTheColumn(): void
    {
        $this->expectException(UnrenderableValueException::class);
        $this->expectExceptionMessage('Table column "Parent"');

        $item = new Item(1, 'x');
        $item->parent = new Item(2, 'y');
        self::runtime()->cell(self::twig(), Column::create('Parent', 'parent'), $item);
    }

    public function testRowLink(): void
    {
        $block = TableBlock::create([])->rowLink(Action::show(url: static fn (mixed $item): string => '/items/'.Item::of($item)->id));

        $link = self::runtime()->rowLink($block, new Item(5, 'x'));

        self::assertNotNull($link);
        self::assertSame('/items/5', $link->url);
        self::assertSame('action.show', $link->label);
    }

    public function testRowLinkIsNullWithoutActionOrWhenHidden(): void
    {
        $runtime = self::runtime();

        self::assertNull($runtime->rowLink(TableBlock::create([]), new Item(1, 'x')));

        $block = TableBlock::create([])->rowLink(
            Action::show(url: static fn (mixed $item): string => '/items/'.Item::of($item)->id)->visibleIf(static fn (mixed $item): bool => Item::of($item)->active),
        );
        self::assertNull($runtime->rowLink($block, new Item(1, 'x', active: false)));
        self::assertNotNull($runtime->rowLink($block, new Item(1, 'x', active: true)));

        // An unsafe data-driven URL hides the link.
        $unsafe = TableBlock::create([])->rowLink(Action::show(url: static fn (): string => 'javascript:alert(1)'));
        self::assertNull($runtime->rowLink($unsafe, new Item(1, 'x')));
    }

    public function testRowLinkSwitchedToPostAfterwardsIsRejected(): void
    {
        $action = Action::show(url: '/items');
        $block = TableBlock::create([])->rowLink($action);
        $action->method('POST');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must be a GET action');

        self::runtime()->rowLink($block, new Item(1, 'x'));
    }

    private static function runtime(?AuthorizationCheckerInterface $checker = null): TableRuntime
    {
        $renderer = new ValueRenderer(new IdentityTranslator());
        $accessChecker = new AccessChecker($checker);

        return new TableRuntime($renderer, new ActionResolver($renderer, new CsrfTokenProvider(), $accessChecker), $accessChecker);
    }

    private static function twig(): Environment
    {
        return new Environment(new ArrayLoader(), ['strict_variables' => true]);
    }
}
