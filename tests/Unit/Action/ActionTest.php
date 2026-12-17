<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Action;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Action\Icon;
use PageRender\Action\Variant;
use PageRender\Exception\InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatableInterface;

final class ActionTest extends TestCase
{
    public function testFactoriesSetSensibleDefaults(): void
    {
        $delete = Action::delete('app_item_delete', ['id' => 1]);
        self::assertSame(Action::METHOD_POST, $delete->method);
        self::assertSame(Variant::Danger, $delete->variant);
        self::assertSame(Icon::Trash, $delete->icon);
        self::assertInstanceOf(TranslatableInterface::class, $delete->confirm);
        self::assertNull($delete->csrfTokenId);

        $create = Action::create('app_item_new');
        self::assertSame(Action::METHOD_GET, $create->method);
        self::assertSame(Variant::Primary, $create->variant);

        self::assertSame(Action::METHOD_POST, Action::post('Publish', 'app_x')->method);
        self::assertSame(Icon::ArrowLeft, Action::back(url: '/')->icon);
    }

    public function testExactlyOneTargetIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Action::link('x', 'route', [], '/url');
    }

    public function testATargetIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Action::link('x');
    }

    public function testParamsNeedARoute(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Action::link('x', null, ['id' => 1], '/url');
    }

    public function testOnlyGetAndPostAreAllowed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Action::link('x', 'r')->method('DELETE');
    }

    public function testIconNamesAreValidated(): void
    {
        self::assertSame('my-icon', Action::link('x', 'r')->icon('my-icon')->icon);
        $this->expectException(InvalidArgumentException::class);
        Action::link('x', 'r')->icon('../../etc/passwd');
    }

    public function testIconNameWithTrailingNewlineIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Action::link('x', 'r')->icon("plus\n");
    }

    public function testAttributeNamesAreValidated(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Action::link('x', 'r')->attr(['onclick="x"' => 'y']);
    }

    public function testEmptyCsrfTokenIdIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Action::delete('r')->csrfTokenId('');
    }

    public function testGrantedIfRemembersWhetherASubjectWasGiven(): void
    {
        $action = Action::edit('r')->grantedIf('EDIT');
        self::assertFalse($action->hasGrantedSubject);
        $action->grantedIf('EDIT', null);
        self::assertTrue($action->hasGrantedSubject);
    }

    public function testDropdownCollectsActions(): void
    {
        $dropdown = Dropdown::create('More')->add(Action::show('a'), Action::edit('b'));
        self::assertCount(2, $dropdown->items);
        self::assertSame(Icon::ChevronDown, $dropdown->icon);
    }

    public function testMoreDropdown(): void
    {
        $more = Dropdown::more(Action::show('a'));
        self::assertTrue($more->iconOnly);
        self::assertSame(Icon::Dots, $more->icon);
        self::assertInstanceOf(TranslatableInterface::class, $more->label);
        self::assertCount(1, $more->items);
    }
}
