<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Formatter\Internal\Values;
use PageRender\Value\Html;
use PageRender\Value\RowPath;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

/**
 * Renders the value as a link (@PageRender/formatter/link.html.twig).
 *
 *     Format::route('app_user_show', ['id' => Row::path('id')])          // route params may reference the row
 *     Format::route('app_user_show', ['id' => Row::path('author.id')])->label('Открыть')
 *     Format::url('https://github.com/{value}')->external()               // {value} is replaced with rawurlencode(value)
 *     Format::url(fn ($value, User $row): ?string => $row->getProfileUrl()) // Closure(value, row): ?string (value: see below)
 *     Format::linkValue()                                                  // the value is the URL
 *     Format::email()                                                      // mailto:
 *     Format::tel()                                                        // tel: (digits and a leading "+")
 *
 * Link text: the custom label if set, else the incoming value (escaped text; Markup from a previous HTML formatter such as
 * Format::truncate() is kept as is).
 *
 * URL of linkValue()/url('{value}')/email()/tel() (and the value passed to a url() Closure): built from the original value
 * of the cell (before any formatter), so text formatters placed before the link only change the visible text. When the
 * original value is not a scalar (inside Format::list(), after Format::callback() on an object) the incoming value is used instead.
 *
 * The href always goes through Html::safeUrl(): javascript:, data: and other unsafe URLs, empty URLs and route parameters
 * that resolve to null render the value as plain escaped text instead of a link. null stays null unless a label is set.
 * Requires a Twig environment in the format context.
 */
final class LinkFormatter implements FormatterInterface
{
    public const string TEMPLATE = '@PageRender/formatter/link.html.twig';

    private const string ROUTE = 'route';
    private const string URL = 'url';
    private const string VALUE = 'value';
    private const string EMAIL = 'email';
    private const string TEL = 'tel';

    /** Open in a new tab: target="_blank" rel="noopener noreferrer" (+ an icon and a screen-reader hint). */
    public private(set) bool $external = false;
    public private(set) string|TranslatableInterface|null $title = null;
    public private(set) string|TranslatableInterface|null $label = null;

    /**
     * @param array<array-key, mixed>                     $params
     * @param string|\Closure(mixed, mixed): mixed|null $url Closure(value, row)
     */
    private function __construct(
        private readonly string $mode,
        public readonly ?string $route = null,
        public readonly array $params = [],
        public readonly string|\Closure|null $url = null,
    ) {
    }

    /**
     * Link to a route. Parameters may be Row::path('...') or Closure(row) (resolved against the current row) or plain values;
     * BackedEnum and \Stringable parameters are converted to strings. A row parameter (Row::path / Closure) resolving to null
     * renders plain text; a static null is passed to the router, which drops optional parameters.
     *
     * @param array<array-key, mixed> $params
     */
    public static function route(string $route, array $params = []): self
    {
        if ('' === trim($route)) {
            throw new InvalidArgumentException('LinkFormatter::route(): the route name cannot be empty.');
        }

        return new self(self::ROUTE, $route, $params);
    }

    /**
     * Link to a URL: a string (with an optional "{value}" placeholder, replaced with rawurlencode() of the value) or
     * Closure(value, row): ?string (null or an unsafe URL renders plain text), the same argument order as Format::image().
     *
     * @param string|\Closure(mixed, mixed): mixed $url
     */
    public static function url(string|\Closure $url): self
    {
        if (\is_string($url)) {
            Values::assertSafeTemplate($url, 'LinkFormatter::url()');
        }

        return new self(self::URL, url: $url);
    }

    /**
     * The value itself is the URL (only relative and http(s)/mailto/tel URLs become links).
     */
    public static function value(): self
    {
        return new self(self::VALUE);
    }

    /**
     * mailto: link; values without "@" render plain text.
     */
    public static function email(): self
    {
        return new self(self::EMAIL);
    }

    /**
     * tel: link; the URL keeps digits and a leading "+" ("+7 (495) 123-45-67" -> "tel:+74951234567").
     */
    public static function tel(): self
    {
        return new self(self::TEL);
    }

    /**
     * Opens the link in a new tab (target="_blank" rel="noopener noreferrer").
     */
    public function external(bool $external = true): static
    {
        $this->external = $external;

        return $this;
    }

    /**
     * Tooltip (title attribute).
     */
    public function title(string|TranslatableInterface|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    /**
     * Fixed link text instead of the value (e.g. "Открыть"); the link is rendered even when the value is null.
     */
    public function label(string|TranslatableInterface|null $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        if (null === $value && null === $this->label) {
            return null;
        }

        $text = null !== $this->label ? $context->translate($this->label) : ($value instanceof Markup ? $value : $context->text($value));
        if ('' === (string) $text) {
            return $value;
        }

        $href = $this->href($value, $context);
        if (null === $href) {
            // No usable URL: the value as plain (escaped) text.
            return $value;
        }

        $title = null !== $this->title ? $context->translate($this->title) : null;

        return $context->render(self::TEMPLATE, [
            'href' => $href,
            'label' => $text,
            'title' => '' === $title ? null : $title,
            'external' => $this->external,
        ]);
    }

    private function href(mixed $value, FormatContext $context): ?string
    {
        $url = match ($this->mode) {
            self::ROUTE => $this->routeUrl($context),
            self::URL => $this->templateUrl($value, $context),
            self::VALUE => Values::sourceText($value, $context),
            self::EMAIL => self::emailUrl(Values::sourceText($value, $context)),
            self::TEL => self::telUrl(Values::sourceText($value, $context)),
            default => throw new InvalidArgumentException(\sprintf('Unknown link mode "%s".', $this->mode)),
        };

        return Html::safeUrl($url);
    }

    private function routeUrl(FormatContext $context): ?string
    {
        $params = [];
        foreach ($this->params as $name => $parameter) {
            $resolved = $context->resolve($parameter);
            if (null === $resolved && ($parameter instanceof RowPath || $parameter instanceof \Closure)) {
                return null; // e.g. Row::path('parent.id') on a row without a parent
            }
            $params[$name] = $resolved; // normalized (enums, Stringable) by FormatContext::generateUrl()
        }

        return $context->generateUrl((string) $this->route, $params);
    }

    private function templateUrl(mixed $value, FormatContext $context): ?string
    {
        if ($this->url instanceof \Closure) {
            $url = ($this->url)(Values::source($value, $context) ?? $value, $context->row);
            if (null === $url) {
                return null;
            }
            if (!\is_string($url) && !$url instanceof \Stringable) {
                throw new InvalidArgumentException(\sprintf('LinkFormatter::url(): the URL callback must return a string or null, got "%s".', get_debug_type($url)));
            }

            return (string) $url;
        }

        $template = (string) $this->url;
        if (!str_contains($template, '{value}')) {
            return $template;
        }
        $source = Values::sourceText($value, $context);

        return null === $source ? null : Values::substitute($template, $source);
    }

    private static function emailUrl(?string $email): ?string
    {
        if (null === $email || 1 !== preg_match('/^[^@\s\x00-\x1F\x7F]+@[^@\s\x00-\x1F\x7F]+$/u', $email)) {
            return null;
        }

        // Percent-encode everything ("?", "&", "#" cannot add headers like ?bcc=), keep "@" readable.
        return 'mailto:'.str_replace('%40', '@', rawurlencode($email));
    }

    private static function telUrl(?string $phone): ?string
    {
        if (null === $phone) {
            return null;
        }
        $digits = (string) preg_replace('/\D+/', '', $phone);
        if (\strlen($digits) < 3) {
            return null;
        }

        return 'tel:'.(str_starts_with(ltrim($phone), '+') ? '+' : '').$digits;
    }
}
