<?php

declare(strict_types=1);

namespace PageRender\Table;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Pagination\Pagination;
use Symfony\Component\HttpFoundation\Request;

/**
 * Immutable sort state of a list, restricted to an allow-list of fields.
 *
 * Fields are the public names used in the query string (?sort=name&direction=desc); each one maps to an expression
 * that the data source understands (e.g. a DQL path "u.name"). Only allowed fields are accepted, so a request can
 * never inject an arbitrary ORDER BY expression.
 *
 *     $sort = Sort::fromRequest($request, ['name' => 'u.name', 'created' => 'u.createdAt'], 'created', Sort::DESC);
 *     $sort = Sort::fromRequest($request, ['name', 'email']);                   // field = expression
 *     $sort = Sort::fromRequest($request, [...], parameter: 'users_sort', directionParameter: 'users_direction');
 */
final readonly class Sort
{
    public const string ASC = 'asc';
    public const string DESC = 'desc';
    public const string DEFAULT_PARAMETER = 'sort';
    public const string DEFAULT_DIRECTION_PARAMETER = 'direction';

    /** @var array<string, string> allowed field => expression */
    public array $allowed;
    /** Current field, or null when the list is not sorted. */
    public ?string $field;
    /** "asc" or "desc". */
    public string $direction;
    /** Expression of the current field (e.g. "u.name"), or null when not sorted. */
    public ?string $expression;
    /** Query parameter carrying the field. */
    public string $parameter;
    /** Query parameter carrying the direction. */
    public string $directionParameter;

    /**
     * @param array<string, string>|list<string> $allowed field => expression, or a list of fields used as expressions
     *
     * @throws InvalidArgumentException when the field is not allowed or a value is invalid
     */
    public function __construct(
        array $allowed,
        ?string $field = null,
        string $direction = self::ASC,
        string $parameter = self::DEFAULT_PARAMETER,
        string $directionParameter = self::DEFAULT_DIRECTION_PARAMETER,
    ) {
        $this->allowed = self::normalizeAllowed($allowed);
        if (null !== $field && !isset($this->allowed[$field])) {
            throw new InvalidArgumentException(\sprintf('Sort field "%s" is not allowed. Allowed fields: %s.', $field, self::describe($this->allowed)));
        }
        $normalized = self::normalizeDirection($direction);
        if (null === $normalized) {
            throw new InvalidArgumentException(\sprintf('Invalid sort direction "%s": use "asc" or "desc".', $direction));
        }
        Pagination::assertValidParameter($parameter, 'sort');
        Pagination::assertValidParameter($directionParameter, 'sort direction');
        if ($parameter === $directionParameter) {
            throw new InvalidArgumentException(\sprintf('The sort field and direction parameters must differ, both are "%s".', $parameter));
        }

        $this->field = $field;
        $this->direction = $normalized;
        $this->expression = null === $field ? null : $this->allowed[$field];
        $this->parameter = $parameter;
        $this->directionParameter = $directionParameter;
    }

    /**
     * Reads the sort from the query string. A missing or not allowed field gives $default; a missing or invalid
     * direction (anything but asc/desc, case-insensitive) gives $direction. Array values are ignored.
     *
     * @param array<string, string>|list<string> $allowed field => expression, or a list of fields used as expressions
     * @param string|null                        $default field used when the request has no valid field (null: unsorted)
     */
    public static function fromRequest(
        Request $request,
        array $allowed,
        ?string $default = null,
        string $direction = self::ASC,
        string $parameter = self::DEFAULT_PARAMETER,
        string $directionParameter = self::DEFAULT_DIRECTION_PARAMETER,
    ): self {
        $query = $request->query->all();
        $normalizedAllowed = self::normalizeAllowed($allowed);

        $requestedField = $query[$parameter] ?? null;
        $field = \is_string($requestedField) && isset($normalizedAllowed[$requestedField]) ? $requestedField : $default;

        $requestedDirection = $query[$directionParameter] ?? null;
        $requestedDirection = \is_string($requestedDirection) ? self::normalizeDirection($requestedDirection) : null;

        return new self($normalizedAllowed, $field, $requestedDirection ?? $direction, $parameter, $directionParameter);
    }

    public function isAllowed(string $field): bool
    {
        return isset($this->allowed[$field]);
    }

    public function isSorted(): bool
    {
        return null !== $this->field;
    }

    public function isSortedBy(string $field): bool
    {
        return $this->field === $field;
    }

    public function isDescending(): bool
    {
        return self::DESC === $this->direction;
    }

    /**
     * Direction a sort link for $field should request: the opposite one when the list is already sorted
     * by $field, "asc" otherwise.
     */
    public function toggledDirection(string $field): string
    {
        if (!$this->isSortedBy($field)) {
            return self::ASC;
        }

        return self::ASC === $this->direction ? self::DESC : self::ASC;
    }

    /**
     * Returns a copy sorted by another (allowed) field.
     */
    public function withField(?string $field, ?string $direction = null): self
    {
        return new self($this->allowed, $field, $direction ?? $this->direction, $this->parameter, $this->directionParameter);
    }

    /**
     * @param array<array-key, mixed> $allowed
     *
     * @return array<string, string>
     */
    private static function normalizeAllowed(array $allowed): array
    {
        if ([] === $allowed) {
            throw new InvalidArgumentException('A sort needs at least one allowed field, e.g. ["name" => "u.name"].');
        }
        $normalized = [];
        foreach ($allowed as $field => $expression) {
            if (\is_int($field)) {
                $field = $expression;
            }
            if (!\is_string($field) || '' === trim($field) || !\is_string($expression) || '' === trim($expression)) {
                throw new InvalidArgumentException('Allowed sort fields must be non-empty strings: ["field" => "expression"] or ["field", ...].');
            }
            $normalized[$field] = $expression;
        }

        return $normalized;
    }

    private static function normalizeDirection(string $direction): ?string
    {
        $direction = strtolower(trim($direction));

        return self::ASC === $direction || self::DESC === $direction ? $direction : null;
    }

    /**
     * @param array<string, string> $allowed
     */
    private static function describe(array $allowed): string
    {
        return '"'.implode('", "', array_keys($allowed)).'"';
    }
}
