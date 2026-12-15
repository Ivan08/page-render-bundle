<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Value\Html;
use Twig\Markup;

/**
 * Shows a value as JSON inside <pre> (@PageRender/formatter/json.html.twig), for JSON columns, payloads, settings.
 *
 *     Format::json()        // pretty printed
 *     Format::json(false)   // compact
 *
 * Accepts arrays, \stdClass, \JsonSerializable, scalars and BackedEnum. A string that is a JSON object or array is decoded
 * and re-encoded (so raw JSON strings are pretty printed too). The JSON is produced with Html::json() (unescaped unicode,
 * < > & ' " as \u escapes) and escaped again by the template. Markup, null and other objects are returned unchanged.
 * Requires a Twig environment.
 */
final class JsonFormatter implements FormatterInterface
{
    public const string TEMPLATE = '@PageRender/formatter/json.html.twig';

    public function __construct(public readonly bool $pretty = true)
    {
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        if (null === $value || $value instanceof Markup) {
            return $value;
        }
        if (\is_string($value) && self::isJsonDocument($value)) {
            $value = json_decode($value, false, 512, \JSON_THROW_ON_ERROR);
        } elseif (!\is_array($value) && !\is_scalar($value) && !$value instanceof \stdClass && !$value instanceof \JsonSerializable && !$value instanceof \BackedEnum) {
            return $value;
        }

        try {
            $json = Html::json($value, $this->pretty);
        } catch (\JsonException $e) {
            throw new InvalidArgumentException(\sprintf('JsonFormatter cannot encode the value%s: %s. Clean the data (e.g. invalid UTF-8) or use another formatter.', null !== $context->path ? \sprintf(' at path "%s"', $context->path) : '', $e->getMessage()), 0, $e);
        }

        return $context->render(self::TEMPLATE, ['json' => $json, 'pretty' => $this->pretty]);
    }

    private static function isJsonDocument(string $value): bool
    {
        $trimmed = ltrim($value);

        return ('' !== $trimmed && ('{' === $trimmed[0] || '[' === $trimmed[0])) && json_validate($value);
    }
}
