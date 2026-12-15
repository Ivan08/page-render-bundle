<?php

declare(strict_types=1);

namespace PageRender\Action;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Security\AccessChecker;
use PageRender\Security\CsrfTokenProvider;
use PageRender\Value\Html;
use PageRender\Value\ValueAccessor;
use PageRender\Value\ValueRenderer;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Turns Action / Dropdown definitions into view models for one rendering:
 * visibility (visibleIf, grantedIf), URL generation (route params may reference the row), CSRF token, translations.
 *
 * An action is hidden (null) when it is not visible, not granted, or when a route parameter referencing the row resolves to null.
 */
final class ActionResolver
{
    public function __construct(
        private readonly ValueRenderer $valueRenderer,
        private readonly CsrfTokenProvider $csrfTokenProvider,
        private readonly AccessChecker $accessChecker = new AccessChecker(),
        private readonly ?UrlGeneratorInterface $urlGenerator = null,
    ) {
    }

    /**
     * @param bool $hasRow true when the action is rendered for a row (even if the row value itself is null)
     */
    public function resolve(Action|Dropdown $action, mixed $row = null, bool $hasRow = false): ResolvedAction|ResolvedDropdown|null
    {
        if ($action instanceof Dropdown) {
            return $this->resolveDropdown($action, $row, $hasRow);
        }

        if (null !== $action->visibleIf && true !== ($action->visibleIf)($row)) {
            return null;
        }
        if (null !== $action->grantedAttribute) {
            $subject = $action->hasGrantedSubject ? $action->grantedSubject : ($hasRow ? $row : null);
            if (!$this->accessChecker->isGranted($action->grantedAttribute, $subject)) {
                return null;
            }
        }

        $url = $this->resolveUrl($action, $row, $hasRow);
        if (null === $url) {
            return null;
        }

        $label = $this->valueRenderer->translate($action->label);
        $title = null !== $action->title ? $this->valueRenderer->translate($action->title) : ($action->iconOnly ? $label : null);

        return new ResolvedAction(
            id: $this->nextId('action'),
            label: $label,
            title: '' === $title ? null : $title,
            url: $url,
            method: $action->method,
            variant: $action->variant,
            icon: $action->icon instanceof Icon ? $action->icon->value : $action->icon,
            iconOnly: $action->iconOnly && null !== $action->icon,
            csrfToken: $action->isPost() ? $this->resolveCsrfToken($action, $row) : null,
            confirm: null !== $action->confirm ? $this->valueRenderer->translate($action->confirm) : null,
            attr: $action->attr,
            target: $action->target,
        );
    }

    /**
     * Resolves a list of actions, dropping hidden ones.
     *
     * @param iterable<Action|Dropdown> $actions
     *
     * @return list<ResolvedAction|ResolvedDropdown>
     */
    public function resolveAll(iterable $actions, mixed $row = null, bool $hasRow = false): array
    {
        $resolved = [];
        foreach ($actions as $action) {
            if (!$action instanceof Action && !$action instanceof Dropdown) {
                throw new InvalidArgumentException(\sprintf('Expected "%s" or "%s", got "%s".', Action::class, Dropdown::class, get_debug_type($action)));
            }
            $item = $this->resolve($action, $row, $hasRow);
            if (null !== $item) {
                $resolved[] = $item;
            }
        }

        return $resolved;
    }

    public function isGranted(?string $attribute, mixed $subject = null): bool
    {
        return $this->accessChecker->isGranted($attribute, $subject);
    }

    private function resolveDropdown(Dropdown $dropdown, mixed $row, bool $hasRow): ?ResolvedDropdown
    {
        if (null !== $dropdown->visibleIf && true !== ($dropdown->visibleIf)($row)) {
            return null;
        }
        $items = [];
        foreach ($dropdown->items as $item) {
            $resolved = $this->resolve($item, $row, $hasRow);
            if ($resolved instanceof ResolvedAction) {
                $items[] = $resolved;
            }
        }
        if ([] === $items) {
            return null;
        }

        return new ResolvedDropdown(
            id: $this->nextId('dropdown'),
            label: $this->valueRenderer->translate($dropdown->label),
            icon: $dropdown->icon instanceof Icon ? $dropdown->icon->value : $dropdown->icon,
            variant: $dropdown->variant,
            iconOnly: $dropdown->iconOnly && null !== $dropdown->icon,
            items: $items,
        );
    }

    private function resolveUrl(Action $action, mixed $row, bool $hasRow): ?string
    {
        $accessor = $this->valueRenderer->getAccessor();

        if (null !== $action->route) {
            $params = $accessor->resolveAll($action->routeParams, $row, $hasRow);
            foreach ($params as $value) {
                if (null === $value) {
                    return null; // e.g. Row::path('parent.id') on a row without parent
                }
            }
            $generator = $this->urlGenerator ?? throw new LogicException(\sprintf('Cannot generate the URL of route "%s": no URL generator is available.', $action->route));

            return $generator->generate($action->route, $this->normalizeParams($params), UrlGeneratorInterface::ABSOLUTE_PATH);
        }

        if ($action->url instanceof \Closure) {
            $url = ($action->url)($row);
            if (null === $url || '' === $url) {
                return null;
            }
            if (!\is_string($url)) {
                throw new InvalidArgumentException(\sprintf('An action URL callback must return a string or null, got "%s".', get_debug_type($url)));
            }

            // Data-driven URL: an unsafe scheme hides the action instead of failing the page.
            return Html::safeUrl($url);
        }

        $url = (string) $action->url;
        if (null === Html::safeUrl($url)) {
            throw new InvalidArgumentException(\sprintf('Unsafe action URL "%s": only relative URLs and http(s)/mailto/tel are allowed.', $url));
        }

        return $url;
    }

    /**
     * @param array<array-key, mixed> $params
     *
     * @return array<array-key, mixed>
     */
    private function normalizeParams(array $params): array
    {
        return array_map(static fn (mixed $value): mixed => match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \Stringable && !$value instanceof TranslatableInterface => (string) $value,
            default => $value,
        }, $params);
    }

    private function resolveCsrfToken(Action $action, mixed $row): ?string
    {
        $tokenId = $action->csrfTokenId;
        if (false === $tokenId) {
            return null;
        }
        if ($tokenId instanceof \Closure) {
            $tokenId = $tokenId($row);
            if (!\is_string($tokenId) || '' === $tokenId) {
                throw new InvalidArgumentException('A CSRF token id callback must return a non-empty string.');
            }
        }

        return $this->csrfTokenProvider->getToken($tokenId);
    }

    /**
     * Random ids: partial (Turbo frame) responses must not collide with ids already present on the page.
     */
    private function nextId(string $type): string
    {
        return \sprintf('pr-%s-%s', $type, bin2hex(random_bytes(5)));
    }
}
