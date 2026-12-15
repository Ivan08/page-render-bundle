<?php

declare(strict_types=1);

namespace PageRender\Details;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Formatter\FormatterInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * One line (term + value) of a DetailsBlock.
 *
 * - DetailsItem::field(): the value is read from the details subject with a property path or a Closure(subject)
 *   (an unreadable path throws PageRender\Exception\UnreadablePathException at render time, typos are never silent);
 * - DetailsItem::value(): the value is given explicitly.
 *
 * Both are printed through the escaping boundary (ValueRenderer): text is escaped, only Markup returned by a
 * formatter is trusted. Formatters receive the details subject as the row (Row::path() works in LinkFormatter etc.).
 */
final class DetailsItem
{
    public private(set) string|TranslatableInterface $label;
    /** @var string|(\Closure(mixed): mixed)|null property path or Closure(subject); null for explicit values */
    public private(set) string|\Closure|null $path = null;
    /** Explicit value (only used when $path is null). */
    public private(set) mixed $value = null;
    /** @var list<FormatterInterface> */
    public private(set) array $formatters = [];
    /** Optional hint printed under the value. */
    public private(set) string|TranslatableInterface|null $help = null;
    public private(set) ?string $grantedAttribute = null;
    public private(set) mixed $grantedSubject = null;
    public private(set) bool $hasGrantedSubject = false;

    /**
     * @param list<FormatterInterface> $formatters
     */
    private function __construct(string|TranslatableInterface $label, array $formatters)
    {
        $this->label = $label;
        $this->formatters = $formatters;
    }

    /**
     * A value read from the details subject.
     *
     * @param string|(\Closure(mixed): mixed) $path "email", "author.name" or Closure(subject)
     */
    public static function field(string|TranslatableInterface $label, string|\Closure $path, FormatterInterface ...$formatters): self
    {
        if (\is_string($path) && ('' === trim($path) || \in_array('', explode('.', $path), true))) {
            throw new InvalidArgumentException(\sprintf('Invalid details field path "%s": use a property path such as "name" or "author.name", or a Closure(subject).', $path));
        }
        $item = new self($label, array_values($formatters));
        $item->path = $path;

        return $item;
    }

    /**
     * An explicitly given value (not read from the subject).
     */
    public static function value(string|TranslatableInterface $label, mixed $value, FormatterInterface ...$formatters): self
    {
        $item = new self($label, array_values($formatters));
        $item->value = $value;

        return $item;
    }

    /**
     * Hint printed under the value (plain text, escaped).
     */
    public function help(string|TranslatableInterface|null $help): static
    {
        $this->help = $help;

        return $this;
    }

    /**
     * Shows the item only when isGranted($attribute, $subject) is true. Without an explicit subject the details
     * subject is used. Requires symfony/security-bundle (the "security.authorization_checker" service).
     */
    public function grantedIf(?string $attribute, mixed $subject = null): static
    {
        $this->grantedAttribute = $attribute;
        $this->grantedSubject = $subject;
        $this->hasGrantedSubject = \func_num_args() > 1;

        return $this;
    }

    public function hasPath(): bool
    {
        return null !== $this->path;
    }
}
