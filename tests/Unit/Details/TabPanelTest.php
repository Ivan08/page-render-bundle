<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Details;

use PageRender\Action\Icon;
use PageRender\Block\SectionBlock;
use PageRender\Block\TabPanel;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Tests\Unit\Details\Fixture\FormViewBlock;
use PageRender\Tests\Unit\Details\Fixture\TextBlock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;

final class TabPanelTest extends TestCase
{
    public function testDefaults(): void
    {
        $label = new TranslatableMessage('tab.info');
        $panel = TabPanel::create('info', $label);

        self::assertSame('info', $panel->id);
        self::assertSame($label, $panel->label);
        self::assertNull($panel->icon);
        self::assertNull($panel->count);
        self::assertSame([], $panel->blocks);
        self::assertFalse($panel->isLazy());
        self::assertNull($panel->lazyUrl);
        self::assertNull($panel->frameId);
        self::assertNull($panel->grantedAttribute);
        self::assertFalse($panel->hasErrors());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIds(): iterable
    {
        yield 'empty' => [''];
        yield 'leading digit' => ['1tab'];
        yield 'space' => ['my tab'];
        yield 'quote' => ["a'b"];
        yield 'markup' => ['"><svg onload=alert(1)>'];
        yield 'hash' => ['a#b'];
    }

    #[DataProvider('invalidIds')]
    public function testInvalidIdIsRejected(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        TabPanel::create($id, 'Label');
    }

    public function testCountAcceptsZeroAndNull(): void
    {
        $panel = TabPanel::create('a', 'A')->count(0);
        self::assertSame(0, $panel->count);

        self::assertNull($panel->count(null)->count);
    }

    public function testNegativeCountIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TabPanel::create('a', 'A')->count(-1);
    }

    public function testIcon(): void
    {
        self::assertSame(Icon::Info, TabPanel::create('a', 'A')->icon(Icon::Info)->icon);
        self::assertSame('my-icon', TabPanel::create('a', 'A')->icon('my-icon')->icon);

        $this->expectException(InvalidArgumentException::class);
        TabPanel::create('a', 'A')->icon('../evil');
    }

    public function testBlocksKeepOrder(): void
    {
        $one = new TextBlock('1');
        $two = new TextBlock('2');
        $three = new TextBlock('3');

        self::assertSame([$one, $two, $three], TabPanel::create('a', 'A')->add($one, $two)->add($three)->blocks);
    }

    public function testLazyDefaultsFrameIdToTabId(): void
    {
        $panel = TabPanel::create('log', 'Log')->lazy(' /items/7/log?page=2 ');

        self::assertTrue($panel->isLazy());
        self::assertSame('/items/7/log?page=2', $panel->lazyUrl);
        self::assertSame('log', $panel->frameId);
    }

    public function testLazyWithFrameId(): void
    {
        $panel = TabPanel::create('log', 'Log')->lazy('https://example.com/log', 'item-log');

        self::assertSame('https://example.com/log', $panel->lazyUrl);
        self::assertSame('item-log', $panel->frameId);
    }

    public function testLazyRejectsInvalidFrameId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TabPanel::create('log', 'Log')->lazy('/log', 'bad id');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeUrls(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'obfuscated javascript' => ["java\nscript:alert(1)"];
        yield 'upper case' => ['JAVASCRIPT:alert(1)'];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
        yield 'mailto' => ['mailto:a@example.com'];
        yield 'backslash host' => ['\\\\evil.example'];
        yield 'empty' => ['   '];
    }

    #[DataProvider('unsafeUrls')]
    public function testLazyRejectsUnsafeUrl(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('lazy tab URL');
        TabPanel::create('log', 'Log')->lazy($url);
    }

    public function testLazyPanelCannotHaveChildren(): void
    {
        $panel = TabPanel::create('log', 'Log')->lazy('/log');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Tab "log" is lazy');
        $panel->add(new TextBlock('x'));
    }

    public function testPanelWithChildrenCannotBeLazy(): void
    {
        $panel = TabPanel::create('log', 'Log')->add(new TextBlock('x'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Tab "log" already has child blocks');
        $panel->lazy('/log');
    }

    public function testAddingNothingToLazyPanelIsAllowed(): void
    {
        self::assertSame([], TabPanel::create('log', 'Log')->lazy('/log')->add()->blocks);
    }

    public function testGrantedIf(): void
    {
        $subject = new \stdClass();
        $panel = TabPanel::create('a', 'A')->grantedIf('ROLE_ADMIN', $subject);

        self::assertSame('ROLE_ADMIN', $panel->grantedAttribute);
        self::assertSame($subject, $panel->grantedSubject);
    }

    public function testHasErrorsFindsInvalidFormsAtAnyDepth(): void
    {
        self::assertFalse(TabPanel::create('a', 'A')->add(FormViewBlock::withValidity(true), new TextBlock('x'))->hasErrors());
        self::assertTrue(TabPanel::create('a', 'A')->add(FormViewBlock::withValidity(false))->hasErrors());
        self::assertTrue(TabPanel::create('a', 'A')->add(SectionBlock::create()->add(SectionBlock::create()->add(FormViewBlock::withValidity(false))))->hasErrors());
    }
}
