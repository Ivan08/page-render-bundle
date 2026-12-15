<?php

declare(strict_types=1);

namespace PageRender\Value;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\UnrenderableValueException;
use PageRender\Formatter\FormatContext;
use PageRender\Formatter\FormatterInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\Markup;

/**
 * The single escaping boundary of the bundle: value -> formatters -> escaped Markup.
 *
 * Default text representation (toText()):
 *  null -> empty value ("—"), bool -> "Yes"/"No" (translated), int/float -> string,
 *  TranslatableInterface -> translated, BackedEnum -> value, UnitEnum -> name,
 *  DateTimeInterface -> date_format in the Twig timezone, \Stringable -> string,
 *  iterable -> items joined with ", " (empty -> empty value), anything else -> UnrenderableValueException.
 */
final class ValueRenderer
{
    public const string TRANSLATION_DOMAIN = 'PageRenderBundle';

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ValueAccessor $accessor = new ValueAccessor(),
        private readonly ?UrlGeneratorInterface $urlGenerator = null,
        private readonly string $dateFormat = 'd.m.Y H:i',
        private readonly string $emptyValue = '—',
    ) {
    }

    /**
     * Formats a value and returns safe Markup (text is escaped, Markup returned by formatters is trusted).
     *
     * @param iterable<FormatterInterface> $formatters
     */
    public function render(mixed $value, iterable $formatters = [], mixed $row = null, bool $hasRow = false, ?string $path = null, ?Environment $twig = null): Markup
    {
        $context = $this->createContext($value, $row, $hasRow, $path, $twig);
        $result = $this->format($value, $formatters, $context);

        if ($result instanceof Markup) {
            return $result;
        }

        return Html::text($this->toText($result, $path, $context->timezone));
    }

    /**
     * Reads $path from $row and renders it.
     *
     * @param string|\Closure(mixed): mixed $path
     * @param iterable<FormatterInterface>  $formatters
     */
    public function renderPath(mixed $row, string|\Closure $path, iterable $formatters = [], ?Environment $twig = null): Markup
    {
        $value = $this->accessor->get($row, $path);

        return $this->render($value, $formatters, $row, true, \is_string($path) ? $path : null, $twig);
    }

    /**
     * Applies the formatter chain without the final escaping step.
     *
     * @param iterable<FormatterInterface> $formatters
     */
    public function format(mixed $value, iterable $formatters, FormatContext $context): mixed
    {
        $current = $value;
        foreach ($formatters as $formatter) {
            if (!$formatter instanceof FormatterInterface) {
                throw new InvalidArgumentException(\sprintf('Expected an instance of "%s", got "%s".', FormatterInterface::class, get_debug_type($formatter)));
            }
            $current = $formatter->format($current, $context);
        }

        return $current;
    }

    public function createContext(mixed $original, mixed $row = null, bool $hasRow = false, ?string $path = null, ?Environment $twig = null): FormatContext
    {
        return new FormatContext($this, $original, $row, $hasRow, $path, $twig, $this->resolveTimezone($twig));
    }

    /**
     * Default (unescaped) text representation of a value.
     */
    public function toText(mixed $value, ?string $path = null, ?\DateTimeZone $timezone = null): string
    {
        return match (true) {
            null === $value => $this->emptyValue,
            \is_string($value) => $value,
            \is_bool($value) => $this->translator->trans($value ? 'value.yes' : 'value.no', [], self::TRANSLATION_DOMAIN),
            \is_int($value), \is_float($value) => (string) $value,
            $value instanceof TranslatableInterface => $value->trans($this->translator),
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \UnitEnum => $value->name,
            $value instanceof \DateTimeInterface => self::formatDate($value, $this->dateFormat, $timezone),
            $value instanceof \Stringable => (string) $value,
            is_iterable($value) => $this->iterableToText($value, $path, $timezone),
            default => throw UnrenderableValueException::create($value, $path),
        };
    }

    /**
     * Translates a label: TranslatableInterface is translated, a string is returned as is
     * (or translated in $domain when a domain is given), null gives "".
     *
     * @param array<string, mixed> $parameters
     */
    public function translate(string|TranslatableInterface|null $message, array $parameters = [], ?string $domain = null): string
    {
        if (null === $message) {
            return '';
        }
        if ($message instanceof TranslatableInterface) {
            return $message->trans($this->translator);
        }
        if (null !== $domain) {
            return $this->translator->trans($message, $parameters, $domain);
        }

        return [] === $parameters ? $message : strtr($message, array_map(static fn (mixed $v): string => \is_scalar($v) || $v instanceof \Stringable ? (string) $v : '', $parameters));
    }

    public static function formatDate(\DateTimeInterface $date, string $format, ?\DateTimeZone $timezone = null): string
    {
        $immutable = \DateTimeImmutable::createFromInterface($date);
        if (null !== $timezone) {
            $immutable = $immutable->setTimezone($timezone);
        }

        return $immutable->format($format);
    }

    public function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }

    public function getAccessor(): ValueAccessor
    {
        return $this->accessor;
    }

    public function getUrlGenerator(): ?UrlGeneratorInterface
    {
        return $this->urlGenerator;
    }

    public function getDateFormat(): string
    {
        return $this->dateFormat;
    }

    public function getEmptyValue(): string
    {
        return $this->emptyValue;
    }

    /**
     * @param iterable<mixed> $value
     */
    private function iterableToText(iterable $value, ?string $path, ?\DateTimeZone $timezone): string
    {
        $parts = [];
        foreach ($value as $item) {
            $parts[] = $this->toText($item, $path, $timezone);
        }

        return [] === $parts ? $this->emptyValue : implode(', ', $parts);
    }

    private function resolveTimezone(?Environment $twig): \DateTimeZone
    {
        if (null !== $twig && $twig->hasExtension(CoreExtension::class)) {
            return $twig->getExtension(CoreExtension::class)->getTimezone();
        }

        return new \DateTimeZone(date_default_timezone_get());
    }
}
