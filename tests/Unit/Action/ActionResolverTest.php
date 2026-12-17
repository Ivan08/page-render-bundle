<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Action;

use PageRender\Action\Action;
use PageRender\Action\ActionResolver;
use PageRender\Action\Dropdown;
use PageRender\Action\ResolvedAction;
use PageRender\Action\ResolvedDropdown;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Security\AccessChecker;
use PageRender\Security\CsrfTokenProvider;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Value\Row;
use PageRender\Value\ValueRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\IdentityTranslator;

final class ActionResolverTest extends TestCase
{
    /** @var list<string> */
    private array $requestedTokenIds = [];

    public function testResolvesRouteWithRowParameters(): void
    {
        $resolved = $this->resolver()->resolve(Action::edit('item_edit', ['id' => Row::path('id'), 'tab' => 'main']), new Item(5, 'x'), true);

        self::assertInstanceOf(ResolvedAction::class, $resolved);
        self::assertSame('/items/5/edit?tab=main', $resolved->url);
        self::assertSame('GET', $resolved->method);
        self::assertNull($resolved->csrfToken);
        self::assertStringStartsWith('pr-action-', $resolved->id);
    }

    public function testEnumParametersAreNormalized(): void
    {
        $resolved = $this->resolver()->resolve(Action::link('x', 'item_edit', ['id' => 1, 'status' => Status::Draft]));
        self::assertInstanceOf(ResolvedAction::class, $resolved);
        self::assertSame('/items/1/edit?status=draft', $resolved->url);
    }

    public function testNullRowParameterHidesTheAction(): void
    {
        self::assertNull($this->resolver()->resolve(Action::show('item_edit', ['id' => Row::path('parent.id')]), new Item(1, 'x'), true));
    }

    public function testStaticNullParametersArePassedToTheRouter(): void
    {
        $resolved = $this->resolver()->resolve(Action::link('x', 'item_edit', ['id' => 1, 'status' => null]));
        self::assertInstanceOf(ResolvedAction::class, $resolved, 'a static null must not hide the action');
        self::assertSame('/items/1/edit', $resolved->url);

        $closure = Action::link('x', 'item_edit', ['id' => static fn (Item $i): ?int => $i->active ? $i->id : null]);
        self::assertNull($this->resolver()->resolve($closure, new Item(1, 'x', active: false), true));
        self::assertNotNull($this->resolver()->resolve($closure, new Item(1, 'x', active: true), true));
    }

    public function testDefaultTokenIsOnlySentToTheSameOrigin(): void
    {
        $resolver = $this->resolver();
        self::assertNull($resolver->resolve(Action::post('Retry', url: static fn (): string => '/\\attacker.example/x'), null, true), 'obfuscated protocol-relative URL is rejected');
        foreach (['https://attacker.example/collect', '//attacker.example/collect'] as $url) {
            $resolved = $resolver->resolve(Action::post('Retry', url: static fn (): string => $url), null, true);
            self::assertInstanceOf(ResolvedAction::class, $resolved, $url);
            self::assertNull($resolved->csrfToken, $url);
        }
        $static = $resolver->resolve(Action::post('Retry', url: 'https://hooks.example/retry'));
        self::assertInstanceOf(ResolvedAction::class, $static);
        self::assertNull($static->csrfToken);

        foreach (['/items/1/delete', 'retry?x=1', '?a=1'] as $url) {
            $relative = $resolver->resolve(Action::post('Go', url: $url));
            self::assertInstanceOf(ResolvedAction::class, $relative);
            self::assertSame('token:page_render_action', $relative->csrfToken, $url);
        }

        $optIn = $resolver->resolve(Action::post('Retry', url: 'https://hooks.example/retry')->csrfTokenId('hooks'));
        self::assertInstanceOf(ResolvedAction::class, $optIn);
        self::assertSame('token:hooks', $optIn->csrfToken);
    }

    public function testTokenIdClosureMaySkipARow(): void
    {
        $action = Action::delete('item_delete', ['id' => Row::path('id')])->csrfTokenId(static fn (mixed $i): ?string => Item::of($i)->active ? 'delete'.Item::of($i)->id : null);
        $active = $this->resolver()->resolve($action, new Item(3, 'x', active: true), true);
        $inactive = $this->resolver()->resolve($action, new Item(4, 'x', active: false), true);
        self::assertInstanceOf(ResolvedAction::class, $active);
        self::assertInstanceOf(ResolvedAction::class, $inactive);
        self::assertSame('token:delete3', $active->csrfToken);
        self::assertNull($inactive->csrfToken);
    }

    public function testPostToMailtoIsRejected(): void
    {
        self::assertNull($this->resolver()->resolve(Action::post('x', url: static fn (): string => 'mailto:a@b.c'), null, true));
        $this->expectException(InvalidArgumentException::class);
        $this->resolver()->resolve(Action::post('x', url: 'mailto:a@b.c'));
    }

    public function testPostActionsGetTheDefaultTokenId(): void
    {
        $resolved = $this->resolver()->resolve(Action::delete('item_delete', ['id' => Row::path('id')]), new Item(1, 'x'), true);
        $resolved2 = $this->resolver()->resolve(Action::delete('item_delete', ['id' => Row::path('id')]), new Item(2, 'x'), true);

        self::assertInstanceOf(ResolvedAction::class, $resolved);
        self::assertInstanceOf(ResolvedAction::class, $resolved2);
        self::assertSame('token:page_render_action', $resolved->csrfToken);
        self::assertSame(['page_render_action', 'page_render_action'], $this->requestedTokenIds, 'one token id for all rows');
        self::assertNotNull($resolved->confirm);
    }

    public function testCustomAndDisabledTokenIds(): void
    {
        $resolver = $this->resolver();
        $custom = $resolver->resolve(Action::delete('item_delete', ['id' => 1])->csrfTokenId(static fn (mixed $i): string => 'delete'.Item::of($i)->id), new Item(9, 'x'), true);
        $none = $resolver->resolve(Action::post('Go', 'item_delete', ['id' => 1])->csrfTokenId(false));

        self::assertInstanceOf(ResolvedAction::class, $custom);
        self::assertSame('token:delete9', $custom->csrfToken);
        self::assertInstanceOf(ResolvedAction::class, $none);
        self::assertNull($none->csrfToken);
    }

    public function testPostWithoutCsrfManagerFailsWithAHint(): void
    {
        $resolver = new ActionResolver(new ValueRenderer(new IdentityTranslator()), new CsrfTokenProvider(), new AccessChecker(), $this->urlGenerator());
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('symfony/security-csrf');
        $resolver->resolve(Action::delete('item_delete', ['id' => 1]));
    }

    public function testVisibleIf(): void
    {
        $action = Action::edit('item_edit', ['id' => Row::path('id')])->visibleIf(static fn (mixed $i): bool => Item::of($i)->active);
        self::assertNotNull($this->resolver()->resolve($action, new Item(1, 'x', active: true), true));
        self::assertNull($this->resolver()->resolve($action, new Item(1, 'x', active: false), true));
    }

    public function testGrantedIfUsesTheRowAsDefaultSubject(): void
    {
        $calls = [];
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static function (mixed $attribute, mixed $subject = null) use (&$calls): bool {
            $calls[] = [$attribute, $subject];

            return $subject instanceof Item && 1 === $subject->id;
        });
        $resolver = $this->resolver($checker);
        $action = Action::edit('item_edit', ['id' => Row::path('id')])->grantedIf('EDIT');

        self::assertNotNull($resolver->resolve($action, $one = new Item(1, 'x'), true));
        self::assertNull($resolver->resolve($action, new Item(2, 'x'), true));
        self::assertSame(['EDIT', $one], $calls[0]);

        $explicit = Action::create('item_edit', ['id' => 1])->grantedIf('CREATE', 'subject');
        $resolver->resolve($explicit, new Item(1, 'x'), true);
        self::assertSame(['CREATE', 'subject'], $calls[2]);
    }

    public function testGrantedIfWithoutSecurityFailsWithAHint(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('security');
        $this->resolver()->resolve(Action::edit('item_edit', ['id' => 1])->grantedIf('EDIT'));
    }

    public function testUnsafeUrls(): void
    {
        $resolver = $this->resolver();
        self::assertNull($resolver->resolve(Action::link('x', url: static fn (): string => 'javascript:alert(1)'), null, true));
        self::assertNull($resolver->resolve(Action::link('x', url: static fn (): ?string => null), null, true));
        $safe = $resolver->resolve(Action::link('x', url: static fn (): string => 'https://e.com'));
        self::assertInstanceOf(ResolvedAction::class, $safe);
        self::assertSame('https://e.com', $safe->url);

        $this->expectException(InvalidArgumentException::class);
        $resolver->resolve(Action::link('x', url: 'javascript:alert(1)'));
    }

    public function testIconOnlyUsesTheLabelAsTitle(): void
    {
        $resolved = $this->resolver()->resolve(Action::edit('item_edit', ['id' => 1])->iconOnly());
        self::assertInstanceOf(ResolvedAction::class, $resolved);
        self::assertTrue($resolved->iconOnly);
        self::assertSame($resolved->label, $resolved->title);
        self::assertSame('edit', $resolved->icon);
    }

    public function testDropdownIsHiddenWhenEmpty(): void
    {
        $resolver = $this->resolver();
        $hidden = Dropdown::create('More')->add(Action::edit('item_edit', ['id' => 1])->visibleIf(static fn (): bool => false));
        self::assertNull($resolver->resolve($hidden));

        $dropdown = $resolver->resolve(Dropdown::create('More')->add(Action::edit('item_edit', ['id' => 1]), Action::delete('item_delete', ['id' => 1])));
        self::assertInstanceOf(ResolvedDropdown::class, $dropdown);
        self::assertCount(2, $dropdown->items);
        self::assertNotSame($dropdown->items[0]->id, $dropdown->items[1]->id);
    }

    public function testResolveAllDropsHiddenActions(): void
    {
        $resolved = $this->resolver()->resolveAll([
            Action::edit('item_edit', ['id' => 1]),
            Action::edit('item_edit', ['id' => 1])->visibleIf(static fn (): bool => false),
        ]);
        self::assertCount(1, $resolved);
    }

    public function testRouteWithoutRouterFailsWithAHint(): void
    {
        $resolver = new ActionResolver(new ValueRenderer(new IdentityTranslator()), new CsrfTokenProvider());
        $this->expectException(LogicException::class);
        $resolver->resolve(Action::edit('item_edit', ['id' => 1]));
    }

    private function resolver(?AuthorizationCheckerInterface $checker = null): ActionResolver
    {
        $manager = $this->createStub(CsrfTokenManagerInterface::class);
        $manager->method('getToken')->willReturnCallback(function (string $id): CsrfToken {
            $this->requestedTokenIds[] = $id;

            return new CsrfToken($id, 'token:'.$id);
        });

        return new ActionResolver(
            new ValueRenderer(new IdentityTranslator()),
            new CsrfTokenProvider($manager),
            new AccessChecker($checker),
            $this->urlGenerator(),
        );
    }

    private function urlGenerator(): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('item_edit', new Route('/items/{id}/edit'));
        $routes->add('item_delete', new Route('/items/{id}/delete', methods: ['POST']));

        return new UrlGenerator($routes, new RequestContext());
    }
}
