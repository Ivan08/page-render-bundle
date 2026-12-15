<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Formatter\Internal\Values;
use PageRender\Value\Html;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Markup;

/**
 * Renders an <img loading="lazy"> (@PageRender/formatter/image.html.twig).
 *
 *     Format::image()                                            // the value is the image URL
 *     Format::image('/uploads/avatars/{value}', 40, 40)          // {value}: each path segment rawurlencode()d, "/" kept
 *     Format::image(fn (string $file, User $row): string => $storage->publicUrl($file), alt: fn ($v, User $u) => $u->name)
 *     Format::image(width: 64)->cssClass('size-16 rounded-full object-cover')
 *
 * The URL is built from the original value of the cell (like LinkFormatter) and must be relative or http(s):
 * javascript:, data: and other schemes are rejected and the value is shown as plain escaped text instead.
 * alt defaults to "" (decorative image); pass a label or a Closure(value, row) when the image carries information.
 * Markup is returned unchanged, null stays null. Requires a Twig environment in the format context.
 */
final class ImageFormatter implements FormatterInterface
{
    public const string TEMPLATE = '@PageRender/formatter/image.html.twig';

    /** Schemes allowed in src (data: is rejected on purpose: it can carry SVG with scripts). */
    private const array SCHEMES = ['http', 'https'];

    /** CSS classes of the <img> (null: the default classes of the template). */
    public private(set) ?string $cssClass = null;

    /**
     * @param string|\Closure(mixed, mixed): mixed|null                    $url    URL template with {value}, Closure(value, row) or null (the value is the URL)
     * @param int|null                                                      $width  width attribute in pixels
     * @param int|null                                                      $height height attribute in pixels
     * @param string|TranslatableInterface|\Closure(mixed, mixed): mixed|null $alt    alternative text or Closure(value, row)
     */
    public function __construct(
        public readonly string|\Closure|null $url = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly string|TranslatableInterface|\Closure|null $alt = null,
    ) {
        if (\is_string($url)) {
            Values::assertSafeTemplate($url, 'ImageFormatter');
        }
        foreach (['width' => $width, 'height' => $height] as $name => $size) {
            if (null !== $size && $size < 1) {
                throw new InvalidArgumentException(\sprintf('ImageFormatter: the %s must be a positive number of pixels, got %d.', $name, $size));
            }
        }
    }

    /**
     * CSS classes of the <img> instead of the default ones.
     */
    public function cssClass(?string $class): static
    {
        $this->cssClass = $class;

        return $this;
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        if (null === $value || $value instanceof Markup) {
            return $value;
        }

        $source = Values::source($value, $context);
        $src = Html::safeUrl($this->resolveUrl($source ?? $value, $context), self::SCHEMES);
        if (null === $src) {
            return $value;
        }

        return $context->render(self::TEMPLATE, [
            'src' => $src,
            'alt' => $this->resolveAlt($source ?? $value, $context),
            'width' => $this->width,
            'height' => $this->height,
            'class' => $this->cssClass,
        ]);
    }

    private function resolveUrl(mixed $source, FormatContext $context): ?string
    {
        if ($this->url instanceof \Closure) {
            $url = ($this->url)($source, $context->row);
            if (null !== $url && !\is_string($url) && !$url instanceof \Stringable) {
                throw new InvalidArgumentException(\sprintf('ImageFormatter: the URL callback must return a string or null, got "%s".', get_debug_type($url)));
            }

            return null === $url ? null : (string) $url;
        }

        if (!Values::isPlain($source)) {
            return null;
        }
        $text = trim($context->text($source));
        if ('' === $text) {
            return null;
        }

        return null === $this->url ? $text : Values::substitute($this->url, $text, keepSlashes: true);
    }

    private function resolveAlt(mixed $source, FormatContext $context): string
    {
        $alt = $this->alt instanceof \Closure ? ($this->alt)($source, $context->row) : $this->alt;

        return match (true) {
            null === $alt => '',
            \is_string($alt), $alt instanceof TranslatableInterface => $context->translate($alt),
            $alt instanceof \Stringable => (string) $alt,
            default => throw new InvalidArgumentException(\sprintf('ImageFormatter: the alt callback must return a string, a TranslatableInterface or null, got "%s".', get_debug_type($alt))),
        };
    }
}
