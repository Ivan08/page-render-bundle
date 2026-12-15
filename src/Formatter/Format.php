<?php

declare(strict_types=1);

namespace PageRender\Formatter;

use PageRender\Action\Variant;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Static facade of the built-in formatters: one factory per formatter.
 *
 *     TableBlock::create($users)
 *         ->column('Имя', 'name', Format::truncate(40), Format::route('app_user_show', ['id' => Row::path('id')]))
 *         ->column('Статус', 'status', Format::badge([Status::Active->value => Variant::Success]))
 *         ->column('Активен', 'active', Format::booleanBadge())
 *         ->column('Создан', 'createdAt', Format::date('d.m.Y'))
 *         ->column('Баланс', 'balance', Format::number(2, suffix: "\u{00A0}₽"))
 *         ->column('Теги', 'tags', Format::badges(), Format::default('Нет тегов'));
 *
 * Formatters run in order; each one receives the output of the previous one (FormatContext::$original holds the value read
 * from the row). Text formatters (date, number, boolean, enumLabel, capitalize, default) return Markup unchanged, so put
 * HTML formatters (badge, link, list, keyValue, json, image, template, truncate with title) last. Values a formatter does
 * not handle are passed through unchanged, and null stays null (the configured empty value is printed) except for
 * Format::default(), Format::template() and Format::callback().
 */
final class Format
{
    private function __construct()
    {
    }

    /**
     * Date in the Twig timezone or in a given one. See DateFormatter.
     *
     * @param string|null                     $format   PHP date() format (null: "page_render.date_format")
     * @param \DateTimeZone|string|false|null $timezone null: Twig timezone, false: keep the timezone of the value
     */
    public static function date(?string $format = null, \DateTimeZone|string|false|null $timezone = null): DateFormatter
    {
        return new DateFormatter($format, $timezone);
    }

    /**
     * Number with separators (defaults: "1 234 567,89"). See NumberFormatter.
     */
    public static function number(
        int $decimals = 0,
        string $decPoint = NumberFormatter::DEFAULT_DECIMAL_POINT,
        string $thousandsSep = NumberFormatter::DEFAULT_THOUSANDS_SEPARATOR,
        string|TranslatableInterface|null $suffix = null,
    ): NumberFormatter {
        return new NumberFormatter($decimals, $decPoint, $thousandsSep, $suffix);
    }

    /**
     * Text labels for booleans (default: translated "Да"/"Нет"). See BooleanFormatter.
     */
    public static function boolean(string|TranslatableInterface|null $true = null, string|TranslatableInterface|null $false = null): BooleanFormatter
    {
        return new BooleanFormatter($true, $false);
    }

    /**
     * Badge coloured by value. See BadgeFormatter.
     *
     * @param array<array-key, Variant|string>|\Closure(mixed): (Variant|string|null) $variants
     * @param array<array-key, string|TranslatableInterface>                          $labels
     */
    public static function badge(array|\Closure $variants = [], array $labels = [], Variant|string $default = Variant::Secondary): BadgeFormatter
    {
        return new BadgeFormatter($variants, $labels, $default);
    }

    /**
     * Badge for booleans: true -> success, false -> secondary (labels default to translated "Да"/"Нет").
     */
    public static function booleanBadge(
        string|TranslatableInterface|null $true = null,
        string|TranslatableInterface|null $false = null,
        Variant|string $trueVariant = Variant::Success,
        Variant|string $falseVariant = Variant::Secondary,
    ): BadgeFormatter {
        return BadgeFormatter::boolean($true, $false, $trueVariant, $falseVariant);
    }

    /**
     * Label of an enum case (map, TranslatableInterface, label()/getLabel()). See EnumLabelFormatter.
     *
     * @param array<array-key, string|TranslatableInterface> $labels case name or backing value => label
     */
    public static function enumLabel(array $labels = []): EnumLabelFormatter
    {
        return new EnumLabelFormatter($labels);
    }

    /**
     * Link to a route; params may be Row::path('…') or Closure(row). See LinkFormatter::route().
     *
     * @param array<array-key, mixed> $params
     */
    public static function route(string $route, array $params = []): LinkFormatter
    {
        return LinkFormatter::route($route, $params);
    }

    /**
     * Link to a URL: "https://…/{value}" or Closure(value, row): ?string. See LinkFormatter::url().
     *
     * @param string|\Closure(mixed, mixed): mixed $url
     */
    public static function url(string|\Closure $url): LinkFormatter
    {
        return LinkFormatter::url($url);
    }

    /**
     * The value is the URL of the link. See LinkFormatter::value().
     */
    public static function linkValue(): LinkFormatter
    {
        return LinkFormatter::value();
    }

    /**
     * mailto: link. See LinkFormatter::email().
     */
    public static function email(): LinkFormatter
    {
        return LinkFormatter::email();
    }

    /**
     * tel: link. See LinkFormatter::tel().
     */
    public static function tel(): LinkFormatter
    {
        return LinkFormatter::tel();
    }

    /**
     * Shortens text (multibyte-safe), full text in a tooltip. See TruncateFormatter.
     */
    public static function truncate(int $length = 50, string $ellipsis = '…', bool $title = true): TruncateFormatter
    {
        return new TruncateFormatter($length, $ellipsis, $title);
    }

    /**
     * Several formatters as one, e.g. as the item formatter of list()/keyValue(). See ChainFormatter.
     */
    public static function chain(FormatterInterface ...$formatters): ChainFormatter
    {
        return new ChainFormatter(...$formatters);
    }

    /**
     * Iterable as a list: "a, b, c". See ListFormatter.
     */
    public static function list(?FormatterInterface $item = null, string $separator = ', '): ListFormatter
    {
        return new ListFormatter($item, $separator);
    }

    /**
     * Iterable as a group of badges. See ListFormatter::badges() and BadgeFormatter.
     *
     * @param array<array-key, Variant|string>|\Closure(mixed): (Variant|string|null) $variants
     * @param array<array-key, string|TranslatableInterface>                          $labels
     */
    public static function badges(array|\Closure $variants = [], array $labels = [], Variant|string $default = Variant::Secondary): ListFormatter
    {
        return ListFormatter::badges($variants, $labels, $default);
    }

    /**
     * Associative array as a <dl>. See KeyValueFormatter.
     *
     * @param array<array-key, string|TranslatableInterface> $labels key => label
     */
    public static function keyValue(array $labels = [], ?FormatterInterface $item = null): KeyValueFormatter
    {
        return new KeyValueFormatter($labels, $item);
    }

    /**
     * JSON in a <pre>. See JsonFormatter.
     */
    public static function json(bool $pretty = true): JsonFormatter
    {
        return new JsonFormatter($pretty);
    }

    /**
     * First letter upper-cased (multibyte-safe). See CapitalizeFormatter.
     */
    public static function capitalize(): CapitalizeFormatter
    {
        return new CapitalizeFormatter();
    }

    /**
     * Twig template with value, original, row + $vars. See TemplateFormatter.
     *
     * @param array<string, mixed> $vars
     */
    public static function template(string $template, array $vars = []): TemplateFormatter
    {
        return new TemplateFormatter($template, $vars);
    }

    /**
     * Closure(value, FormatContext): mixed. See CallbackFormatter.
     *
     * @param \Closure(mixed, FormatContext): mixed $callback
     */
    public static function callback(\Closure $callback): CallbackFormatter
    {
        return new CallbackFormatter($callback);
    }

    /**
     * <img loading="lazy">. See ImageFormatter.
     *
     * @param string|\Closure(mixed, mixed): mixed|null                      $url URL template with {value}, Closure(value, row) or null (the value is the URL)
     * @param string|TranslatableInterface|\Closure(mixed, mixed): mixed|null $alt
     */
    public static function image(
        string|\Closure|null $url = null,
        ?int $width = null,
        ?int $height = null,
        string|TranslatableInterface|\Closure|null $alt = null,
    ): ImageFormatter {
        return new ImageFormatter($url, $width, $height, $alt);
    }

    /**
     * Text for empty values (null, "", []). See DefaultFormatter.
     */
    public static function default(string|TranslatableInterface $text): DefaultFormatter
    {
        return new DefaultFormatter($text);
    }
}
