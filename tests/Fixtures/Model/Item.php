<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Model;

/**
 * Plain object used as a table / details row in tests.
 */
final class Item
{
    public ?Item $parent = null;
    public private(set) string $uninitialized;

    /**
     * @param list<string> $tags
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $email = null,
        public bool $active = true,
        public ?\DateTimeImmutable $createdAt = null,
        public ?Status $status = null,
        public array $tags = [],
        private string $secret = 's3cret',
    ) {
    }

    /**
     * Narrows a row received by a Closure(mixed) callback of the library to an Item.
     */
    public static function of(mixed $row): self
    {
        return $row instanceof self ? $row : throw new \InvalidArgumentException(\sprintf('Expected %s, got %s.', self::class, get_debug_type($row)));
    }

    public function getSecretLength(): int
    {
        return \strlen($this->secret);
    }

    public function isPublished(): bool
    {
        return $this->active;
    }
}
