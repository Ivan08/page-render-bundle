<?php

declare(strict_types=1);

namespace PageRender\Pagination;

use PageRender\Exception\InvalidArgumentException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Immutable page position of a paginated list: current page, page size, optional total and the query parameter
 * that carries the page number.
 *
 *     $pagination = Pagination::fromRequest($request, perPage: 20);           // ?page=3
 *     $pagination = Pagination::fromRequest($request, 10, 'comments_page');   // a second table on the same page
 *     $pagination = $pagination->withTotal($count);                           // page is clamped to the last page
 *
 * Invariants: page >= 1, 1 <= perPage <= MAX_PER_PAGE, total >= 0 or null (unknown), and when the total is known
 * the page never exceeds the last page (the constructor and withTotal() clamp it). No method divides by zero.
 */
final readonly class Pagination
{
    public const string DEFAULT_PARAMETER = 'page';
    public const int DEFAULT_PER_PAGE = 20;
    /** Default upper limit for a page size read from the request (see fromRequest()). */
    public const int DEFAULT_MAX_PER_PAGE = 100;
    /** Hard upper limit of the page size. */
    public const int MAX_PER_PAGE = 1000;
    /** Query parameter names: no dots or brackets (PHP rewrites them in query strings). */
    public const string PARAMETER_PATTERN = '/^[A-Za-z_][A-Za-z0-9_-]*$/';

    /**
     * Current page, 1-based.
     *
     * @var positive-int
     */
    public int $page;
    /**
     * Number of items per page.
     *
     * @var int<1, self::MAX_PER_PAGE>
     */
    public int $perPage;
    /**
     * Total number of items, null when unknown.
     *
     * @var non-negative-int|null
     */
    public ?int $total;
    /** Query parameter carrying the page number (unique per table when several tables share a page). */
    public string $parameter;

    /**
     * @throws InvalidArgumentException when a value is out of range
     */
    public function __construct(int $page = 1, int $perPage = self::DEFAULT_PER_PAGE, ?int $total = null, string $parameter = self::DEFAULT_PARAMETER)
    {
        if ($page < 1) {
            throw new InvalidArgumentException(\sprintf('Invalid page %d: pages start at 1. Use Pagination::fromRequest() to read the page from the query string safely.', $page));
        }
        if ($perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            throw new InvalidArgumentException(\sprintf('Invalid number of items per page %d: it must be between 1 and %d.', $perPage, self::MAX_PER_PAGE));
        }
        if (null !== $total && $total < 0) {
            throw new InvalidArgumentException(\sprintf('Invalid total %d: it cannot be negative (use null when the total is unknown).', $total));
        }
        self::assertValidParameter($parameter, 'page');

        $this->perPage = $perPage;
        $this->total = $total;
        $this->parameter = $parameter;
        // Keep getOffset() an int, and never point past the last page when the total is known.
        $page = min($page, self::maxPage($perPage));
        $this->page = null === $total ? $page : min($page, self::lastPageFor($total, $perPage));
    }

    /**
     * Reads the page (and optionally the page size) from the query string. Values that are not positive integers
     * (missing, "abc", "-3", "0", arrays, overflowing numbers) fall back to page 1 / the default page size;
     * a requested page size is clamped to $maxPerPage.
     *
     * @param int|null    $maxPerPage       upper limit for a page size from the request (default: max($perPage, 100))
     * @param string|null $perPageParameter query parameter that may override the page size (e.g. "per_page"); null disables it
     */
    public static function fromRequest(
        Request $request,
        int $perPage = self::DEFAULT_PER_PAGE,
        string $parameter = self::DEFAULT_PARAMETER,
        ?int $maxPerPage = null,
        ?string $perPageParameter = null,
    ): self {
        $maxPerPage ??= max($perPage, self::DEFAULT_MAX_PER_PAGE);
        if ($maxPerPage < 1 || $maxPerPage > self::MAX_PER_PAGE) {
            throw new InvalidArgumentException(\sprintf('Invalid maximum page size %d: it must be between 1 and %d.', $maxPerPage, self::MAX_PER_PAGE));
        }
        if ($perPage > $maxPerPage) {
            throw new InvalidArgumentException(\sprintf('The default page size %d exceeds the maximum page size %d: raise $maxPerPage or lower $perPage.', $perPage, $maxPerPage));
        }
        self::assertValidParameter($parameter, 'page');

        $query = $request->query->all();
        if (null !== $perPageParameter) {
            self::assertValidParameter($perPageParameter, 'per-page');
            $requested = self::positiveInt($query[$perPageParameter] ?? null);
            if (null !== $requested) {
                $perPage = min($requested, $maxPerPage);
            }
        }
        $page = self::positiveInt($query[$parameter] ?? null) ?? 1;

        return new self($page, $perPage, null, $parameter);
    }

    /**
     * Returns a copy with the total number of items; the page is clamped to the last page
     * (the last page of an empty list is 1).
     */
    public function withTotal(int $total): self
    {
        return new self($this->page, $this->perPage, $total, $this->parameter);
    }

    /**
     * Returns a copy positioned on another page (clamped to the last page when the total is known).
     */
    public function withPage(int $page): self
    {
        return new self($page, $this->perPage, $this->total, $this->parameter);
    }

    public function hasTotal(): bool
    {
        return null !== $this->total;
    }

    /**
     * Number of items to skip (SQL OFFSET).
     *
     * @return non-negative-int
     */
    public function getOffset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /**
     * Last page number, at least 1. While the total is unknown it is the current page.
     *
     * @return positive-int
     */
    public function getLastPage(): int
    {
        return null === $this->total ? $this->page : self::lastPageFor($this->total, $this->perPage);
    }

    /**
     * 1-based index of the first item on the current page; 0 when the list is empty.
     */
    public function getFrom(): int
    {
        if (0 === $this->total) {
            return 0;
        }

        return $this->getOffset() + 1;
    }

    /**
     * 1-based index of the last item on the current page; 0 when the list is empty.
     */
    public function getTo(): int
    {
        $to = $this->getOffset() + $this->perPage;

        return null === $this->total ? $to : min($to, $this->total);
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    /**
     * Whether a next page exists. Always false while the total is unknown.
     */
    public function hasNext(): bool
    {
        return null !== $this->total && $this->page < $this->getLastPage();
    }

    /**
     * Whether there is more than one page (pager links are useful).
     */
    public function hasPages(): bool
    {
        return $this->getLastPage() > 1;
    }

    /**
     * Page numbers to display: the first and the last page, a window of $window pages around the current one,
     * and null where pages are skipped (ellipsis). A gap of exactly one page shows that page instead of an ellipsis.
     *
     *     (page 10 of 20, window 5) => [1, null, 8, 9, 10, 11, 12, null, 20]
     *
     * @return list<int|null>
     */
    public function pages(int $window = 5): array
    {
        if ($window < 1) {
            throw new InvalidArgumentException(\sprintf('Invalid pagination window %d: it must be at least 1.', $window));
        }
        $last = $this->getLastPage();
        $start = max(1, $this->page - intdiv($window - 1, 2));
        $end = min($last, $start + $window - 1);
        $start = max(1, $end - $window + 1);

        $pages = [];
        if ($start > 1) {
            $pages[] = 1;
            if (3 === $start) {
                $pages[] = 2;
            } elseif ($start > 3) {
                $pages[] = null;
            }
        }
        for ($page = $start; $page <= $end; ++$page) {
            $pages[] = $page;
        }
        if ($end < $last) {
            if ($end === $last - 2) {
                $pages[] = $last - 1;
            } elseif ($end < $last - 2) {
                $pages[] = null;
            }
            $pages[] = $last;
        }

        return $pages;
    }

    /**
     * @internal shared with Sort
     */
    public static function assertValidParameter(string $parameter, string $kind): void
    {
        if (1 !== preg_match(self::PARAMETER_PATTERN, $parameter)) {
            throw new InvalidArgumentException(\sprintf('Invalid %s query parameter name "%s": use letters, digits, "_" and "-", starting with a letter or "_" (dots and brackets are rewritten by PHP).', $kind, $parameter));
        }
    }

    /**
     * A positive int from a raw query value, or null (non-numeric, zero, negative, arrays, overflow).
     */
    private static function positiveInt(mixed $value): ?int
    {
        if (\is_int($value)) {
            return $value >= 1 ? $value : null;
        }
        if (!\is_string($value)) {
            return null;
        }
        $int = filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return \is_int($int) ? $int : null;
    }

    /**
     * @param non-negative-int $total
     * @param positive-int     $perPage
     *
     * @return positive-int
     */
    private static function lastPageFor(int $total, int $perPage): int
    {
        return max(1, intdiv($total, $perPage) + ($total % $perPage > 0 ? 1 : 0));
    }

    /**
     * Highest page whose offset still fits into an int.
     *
     * @param int<1, self::MAX_PER_PAGE> $perPage
     *
     * @return positive-int
     */
    private static function maxPage(int $perPage): int
    {
        return intdiv(\PHP_INT_MAX, $perPage);
    }
}
