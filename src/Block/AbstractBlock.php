<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Exception\InvalidArgumentException;

/**
 * Base class for blocks: id (DOM id / identity) and an optional extra CSS class on the root element.
 */
abstract class AbstractBlock implements BlockInterface
{
    public const string ID_PATTERN = '/^[A-Za-z][A-Za-z0-9_-]*$/';

    /**
     * DOM id / identity of the block; generated on first read ("pr-<type>-<random hex>") unless set with id().
     * Random, not a counter: a Turbo frame response inserted into the page must not repeat ids of the host page.
     * Readable in templates as block.id.
     */
    public private(set) string $id {
        get => $this->id ??= \sprintf('pr-%s-%s', $this->getTypeName(), bin2hex(random_bytes(5)));
    }

    /** Extra CSS class(es) of the root element, readable in templates as block.cssClass. */
    public private(set) ?string $cssClass = null;

    /**
     * Sets a stable id. Used as DOM id and for scoping (e.g. Turbo frames, PageRenderer::renderBlock()).
     */
    public function id(string $id): static
    {
        self::assertValidId($id);
        $this->id = $id;

        return $this;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function cssClass(?string $cssClass): static
    {
        $this->cssClass = null === $cssClass || '' === trim($cssClass) ? null : trim($cssClass);

        return $this;
    }

    public function getCssClass(): ?string
    {
        return $this->cssClass;
    }

    public static function assertValidId(string $id): void
    {
        if (1 !== preg_match(self::ID_PATTERN, $id)) {
            throw new InvalidArgumentException(\sprintf('Invalid id "%s": it must start with a letter and contain only letters, digits, "_" and "-".', $id));
        }
    }

    /**
     * Short type name used in generated ids: TableBlock -> "table".
     */
    protected function getTypeName(): string
    {
        $class = static::class;
        $short = false === ($pos = strrpos($class, '\\')) ? $class : substr($class, $pos + 1);
        $short = (string) preg_replace('/Block$/', '', $short);

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $short)) ?: 'block';
    }
}
