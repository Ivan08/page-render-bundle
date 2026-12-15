<?php

declare(strict_types=1);

namespace PageRender\Action;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Value\Html;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * One action model for page header buttons, action bars, table rows, details tabs and form footers.
 *
 * The target is either a route (+ parameters, which may contain Row::path() / Closure(row) references) or a URL
 * (string or Closure(row)). GET actions render as links; POST actions render as a small standalone form with a CSRF token
 * (never nested in another form). Labels are plain strings (printed as is) or TranslatableInterface (translated).
 */
final class Action
{
    public const string METHOD_GET = 'GET';
    public const string METHOD_POST = 'POST';

    public private(set) string|TranslatableInterface $label;
    public private(set) ?string $route = null;
    /** @var array<string, mixed> */
    public private(set) array $routeParams = [];
    /** @var string|(\Closure(mixed): ?string)|null */
    public private(set) string|\Closure|null $url = null;
    public private(set) string $method = self::METHOD_GET;
    public private(set) Variant $variant = Variant::Secondary;
    public private(set) Icon|string|null $icon = null;
    public private(set) bool $iconOnly = false;
    /** null: the bundle default token id (same-origin targets only); false: no CSRF token; Closure(row): string|null|false */
    public private(set) string|\Closure|false|null $csrfTokenId = null;
    public private(set) string|TranslatableInterface|null $confirm = null;
    public private(set) string|TranslatableInterface|null $title = null;
    /** @var (\Closure(mixed): bool)|null */
    public private(set) ?\Closure $visibleIf = null;
    public private(set) ?string $grantedAttribute = null;
    public private(set) mixed $grantedSubject = null;
    public private(set) bool $hasGrantedSubject = false;
    /** @var array<string, string|int|float|bool|null> */
    public private(set) array $attr = [];
    public private(set) ?string $target = null;

    private function __construct(string|TranslatableInterface $label)
    {
        $this->label = $label;
    }

    /**
     * @param array<string, mixed>                     $params
     * @param string|(\Closure(mixed): ?string)|null    $url
     */
    public static function link(string|TranslatableInterface $label, ?string $route = null, array $params = [], string|\Closure|null $url = null): self
    {
        return new self($label)->to($route, $params, $url);
    }

    /**
     * @param array<string, mixed>                  $params
     * @param string|(\Closure(mixed): ?string)|null $url
     */
    public static function post(string|TranslatableInterface $label, ?string $route = null, array $params = [], string|\Closure|null $url = null): self
    {
        return new self($label)->to($route, $params, $url)->method(self::METHOD_POST)->variant(Variant::Primary);
    }

    /**
     * @param array<string, mixed>                  $params
     * @param string|(\Closure(mixed): ?string)|null $url
     */
    public static function back(?string $route = null, array $params = [], string|\Closure|null $url = null): self
    {
        return self::link(self::trans('action.back'), $route, $params, $url)->icon(Icon::ArrowLeft);
    }

    /**
     * @param array<string, mixed>                  $params
     * @param string|(\Closure(mixed): ?string)|null $url
     */
    public static function cancel(?string $route = null, array $params = [], string|\Closure|null $url = null): self
    {
        return self::link(self::trans('action.cancel'), $route, $params, $url);
    }

    /**
     * @param array<string, mixed>                  $params
     * @param string|(\Closure(mixed): ?string)|null $url
     */
    public static function create(?string $route = null, array $params = [], string|\Closure|null $url = null): self
    {
        return self::link(self::trans('action.create'), $route, $params, $url)->icon(Icon::Plus)->variant(Variant::Primary);
    }

    /**
     * @param array<string, mixed>                  $params
     * @param string|(\Closure(mixed): ?string)|null $url
     */
    public static function show(?string $route = null, array $params = [], string|\Closure|null $url = null): self
    {
        return self::link(self::trans('action.show'), $route, $params, $url)->icon(Icon::Eye);
    }

    /**
     * @param array<string, mixed>                  $params
     * @param string|(\Closure(mixed): ?string)|null $url
     */
    public static function edit(?string $route = null, array $params = [], string|\Closure|null $url = null): self
    {
        return self::link(self::trans('action.edit'), $route, $params, $url)->icon(Icon::Edit)->variant(Variant::Primary);
    }

    /**
     * POST + CSRF + confirmation. The token id defaults to the bundle-wide "csrf_token_id" option ("page_render_action").
     * Validate it in the controller with #[IsCsrfTokenValid('page_render_action')] (this attribute needs
     * symfony/security-bundle; without it Symfony ignores it silently) or with CsrfTokenProvider::isTokenValid($request).
     *
     * @param array<string, mixed>                  $params
     * @param string|(\Closure(mixed): ?string)|null $url
     */
    public static function delete(?string $route = null, array $params = [], string|\Closure|null $url = null): self
    {
        return self::link(self::trans('action.delete'), $route, $params, $url)
            ->method(self::METHOD_POST)
            ->icon(Icon::Trash)
            ->variant(Variant::Danger)
            ->confirm(self::trans('action.delete_confirm'));
    }

    /**
     * @param array<string, mixed>                  $params
     * @param string|(\Closure(mixed): ?string)|null $url
     */
    public function to(?string $route = null, array $params = [], string|\Closure|null $url = null): static
    {
        if ((null === $route) === (null === $url)) {
            throw new InvalidArgumentException('An action needs exactly one target: a route name or a URL.');
        }
        if ('' === $route || '' === $url) {
            throw new InvalidArgumentException('An action route or URL cannot be empty.');
        }
        if (null === $route && [] !== $params) {
            throw new InvalidArgumentException('Route parameters can only be used together with a route.');
        }
        $this->route = $route;
        $this->routeParams = $params;
        $this->url = $url;

        return $this;
    }

    public function label(string|TranslatableInterface $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function method(string $method): static
    {
        $method = strtoupper($method);
        if (!\in_array($method, [self::METHOD_GET, self::METHOD_POST], true)) {
            throw new InvalidArgumentException(\sprintf('Unsupported action method "%s": use GET or POST (HTML forms cannot send other methods).', $method));
        }
        $this->method = $method;

        return $this;
    }

    public function variant(Variant $variant): static
    {
        $this->variant = $variant;

        return $this;
    }

    public function icon(Icon|string|null $icon): static
    {
        if (\is_string($icon) && 1 !== preg_match('/^[a-z0-9][a-z0-9-]*$/', $icon)) {
            throw new InvalidArgumentException(\sprintf('Invalid icon name "%s": use lowercase letters, digits and dashes.', $icon));
        }
        $this->icon = $icon;

        return $this;
    }

    public function iconOnly(bool $iconOnly = true): static
    {
        $this->iconOnly = $iconOnly;

        return $this;
    }

    /**
     * null (default): the bundle-wide token id, attached only when the target is same-origin (a route or a relative URL),
     * so the shared token never leaks to another host. A string or Closure is an explicit opt-in and is attached to any
     * target; the Closure gets the row and may return null/false to send no token for that row. false: never a token.
     *
     * @param string|(\Closure(mixed): (string|false|null))|false|null $tokenId
     */
    public function csrfTokenId(string|\Closure|false|null $tokenId): static
    {
        if ('' === $tokenId) {
            throw new InvalidArgumentException('A CSRF token id cannot be empty.');
        }
        $this->csrfTokenId = $tokenId;

        return $this;
    }

    public function confirm(string|TranslatableInterface|null $message): static
    {
        $this->confirm = $message;

        return $this;
    }

    /**
     * Tooltip (title attribute). Icon-only actions use the label when no title is set.
     */
    public function title(string|TranslatableInterface|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    /**
     * @param (\Closure(mixed): bool)|null $condition receives the row (null outside of rows)
     */
    public function visibleIf(?\Closure $condition): static
    {
        $this->visibleIf = $condition;

        return $this;
    }

    /**
     * Shows the action only when isGranted($attribute, $subject) is true. Without an explicit subject,
     * row actions use the row as subject. Requires symfony/security-bundle (the "security.authorization_checker" service).
     */
    public function grantedIf(?string $attribute, mixed $subject = null): static
    {
        $this->grantedAttribute = $attribute;
        $this->grantedSubject = $subject;
        $this->hasGrantedSubject = \func_num_args() > 1;

        return $this;
    }

    /**
     * Extra HTML attributes for the link/button ("class" is appended to the theme classes). For POST actions "rel" goes to
     * the <form>; a "rel" is merged with the noopener the bundle adds (see target()). Use ['rel' => 'opener'] to keep
     * window.opener. On confirmed links data-turbo-prefetch is always "false".
     *
     * @param array<string, string|int|float|bool|null> $attr
     */
    public function attr(array $attr): static
    {
        Html::attributes($attr); // validates attribute names early
        $this->attr = array_replace($this->attr, $attr);

        return $this;
    }

    /**
     * Browsing context of the link or POST form ("_blank", a window name). "_blank", and a named target with an absolute
     * or protocol-relative URL, get rel="noopener noreferrer" (forms: "noopener") against reverse tabnabbing;
     * attr(['rel' => 'opener']) keeps window.opener.
     */
    public function target(?string $target): static
    {
        $this->target = $target;

        return $this;
    }

    public function isPost(): bool
    {
        return self::METHOD_POST === $this->method;
    }

    private static function trans(string $key): TranslatableMessage
    {
        return new TranslatableMessage($key, [], 'PageRenderBundle');
    }
}
