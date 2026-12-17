<?php

declare(strict_types=1);

namespace PageRender\Value;

use PageRender\Exception\InvalidArgumentException;
use Twig\Markup;

/**
 * Small, dependency-free HTML helpers. Every piece of markup built in PHP must go through here.
 */
final class Html
{
    private const string CHARSET = 'UTF-8';

    /** URL schemes that are allowed in href/src attributes. Relative URLs are always allowed. */
    private const array SAFE_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /** Attributes whose value is a URL: attributes() passes them through safeUrl() and drops an unsafe one. */
    private const array URL_ATTRIBUTES = ['href', 'src', 'action', 'formaction', 'poster', 'cite', 'ping', 'xlink:href', 'data-pr-href'];

    private function __construct()
    {
    }

    public static function escape(string|\Stringable|int|float|null $text): string
    {
        if ($text instanceof Markup) {
            return (string) $text;
        }

        return htmlspecialchars((string) $text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, self::CHARSET);
    }

    public static function markup(string $html): Markup
    {
        return new Markup($html, self::CHARSET);
    }

    /**
     * Escapes plain text and wraps it into Markup; Markup is returned unchanged.
     */
    public static function text(string|\Stringable|int|float|null $text): Markup
    {
        if ($text instanceof Markup) {
            return $text;
        }

        return self::markup(self::escape($text));
    }

    /**
     * Builds an attribute string (with a leading space when not empty).
     * null/false values are skipped, true renders a boolean attribute, arrays are joined with spaces (for "class").
     * An empty or blank "class" is skipped too, so a theme macro that returns no classes leaves no class="" behind.
     * Event handler attributes (on*) and srcdoc are rejected with an exception.
     * URL attributes (href, src, action, formaction, ...) go through safeUrl(): an unsafe value such as "javascript:..."
     * or "data:..." drops the attribute instead of rendering it.
     *
     * @param array<string, string|int|float|bool|\Stringable|list<string>|null> $attributes
     */
    public static function attributes(array $attributes): string
    {
        $html = '';
        foreach ($attributes as $name => $value) {
            if (!\is_string($name) || 1 !== preg_match('/^[a-zA-Z_:@][a-zA-Z0-9_:.\-]*$/', $name)) {
                throw new InvalidArgumentException(\sprintf('Invalid HTML attribute name "%s".', (string) $name));
            }
            // Inline event handlers and srcdoc run code: the bundle outputs none (CSP), and attributes may come from callers.
            if (1 === preg_match('/^(?:on|srcdoc$)/i', $name)) {
                throw new InvalidArgumentException(\sprintf('The HTML attribute "%s" is not allowed: use page-render.js data-* hooks or your own script file instead of inline handlers.', $name));
            }
            if (null === $value || false === $value) {
                continue;
            }
            if (true === $value) {
                $html .= ' '.$name;
                continue;
            }
            if (\is_array($value)) {
                $value = implode(' ', array_filter(array_map('strval', $value), static fn (string $v): bool => '' !== $v));
            }
            if ('class' === $name && '' === trim((string) $value)) {
                continue;
            }
            if (\in_array(strtolower($name), self::URL_ATTRIBUTES, true)) {
                $value = self::safeUrl((string) $value);
                if (null === $value) {
                    continue;
                }
            }
            $html .= ' '.$name.'="'.self::escape($value).'"';
        }

        return $html;
    }

    /**
     * Builds an element. String content is escaped, Markup content is inserted as is.
     *
     * @param array<string, string|int|float|bool|\Stringable|list<string>|null> $attributes
     */
    public static function tag(string $name, array $attributes = [], string|\Stringable|int|float|null $content = null, bool $void = false): Markup
    {
        if (1 !== preg_match('/^[a-z][a-z0-9-]*$/', $name)) {
            throw new InvalidArgumentException(\sprintf('Invalid HTML tag name "%s".', $name));
        }
        $open = '<'.$name.self::attributes($attributes).'>';
        if ($void) {
            return self::markup($open);
        }

        return self::markup($open.self::text($content).'</'.$name.'>');
    }

    /**
     * Returns the URL when it is safe to put into href/src (relative, or one of the allowed schemes), null otherwise.
     * Rejects javascript:, data:, vbscript: and obfuscated variants (control characters, whitespace, entities are not decoded here
     * because the value is escaped afterwards).
     *
     * @param list<string> $allowedSchemes
     */
    public static function safeUrl(?string $url, array $allowedSchemes = self::SAFE_SCHEMES): ?string
    {
        if (null === $url) {
            return null;
        }
        $trimmed = trim($url);
        if ('' === $trimmed) {
            return null;
        }
        // Browsers ignore ASCII control chars and whitespace inside the scheme ("java\nscript:").
        $normalized = strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', $trimmed));
        if (1 === preg_match('/^([a-z][a-z0-9+.\-]*):/', $normalized, $m)) {
            return \in_array($m[1], $allowedSchemes, true) ? $trimmed : null;
        }
        // Scheme-relative "//host" is fine. Browsers also read "\host", "/\host" and "/<tab>/host" as "//host":
        // such obfuscated forms have no legitimate use, so they are rejected instead of passing as relative URLs.
        if (str_starts_with($normalized, '\\') || str_starts_with($normalized, '/\\')
            || (str_starts_with($normalized, '//') && !str_starts_with($trimmed, '//'))) {
            return null;
        }

        return $trimmed;
    }

    /**
     * JSON that is safe inside HTML attributes and <script> elements.
     */
    public static function json(mixed $data, bool $pretty = false): string
    {
        $flags = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES
            | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT;

        return json_encode($data, $pretty ? $flags | \JSON_PRETTY_PRINT : $flags);
    }
}
