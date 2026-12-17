<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Action\Icon;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Value\Html;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * One tab of a TabsBlock: a label (with optional icon and counter) and either child blocks or a lazy Turbo frame.
 *
 *     TabPanel::create('info', 'Info')->add(DetailsBlock::create($land)->field('Name', 'name'));
 *     TabPanel::create('lands', 'Lands')->count(\count($lands))->add(TableBlock::create($lands)->column('Name', 'name'));
 *     TabPanel::create('log', 'Log')->lazy($urlGenerator->generate('app_land_log', ['id' => $land->getId()]), 'land-log');
 *
 * Lazy panels render <turbo-frame id="{frameId}" src="{url}" loading="lazy">: they need Hotwired Turbo
 * (@hotwired/turbo or symfony/ux-turbo) on the page, and the target page must be built with
 * Page::turboFrame('{frameId}') so that Turbo finds the frame in the response. Without Turbo a fallback link is shown.
 */
final class TabPanel
{
    public private(set) string $id;
    public private(set) string|TranslatableInterface $label;
    public private(set) Icon|string|null $icon = null;
    /** Counter badge next to the label; null hides it (0 is shown). */
    public private(set) ?int $count = null;
    /** @var list<BlockInterface> */
    public private(set) array $blocks = [];
    /** URL of the lazy Turbo frame (relative or http/https), null for a regular panel. */
    public private(set) ?string $lazyUrl = null;
    /** Id of the lazy Turbo frame (the target page must use Page::turboFrame() with the same id). */
    public private(set) ?string $frameId = null;
    public private(set) ?string $grantedAttribute = null;
    public private(set) mixed $grantedSubject = null;

    private function __construct(string $id, string|TranslatableInterface $label)
    {
        AbstractBlock::assertValidId($id);
        $this->id = $id;
        $this->label = $label;
    }

    /**
     * @param string $id tab id (letters, digits, "_" and "-", starting with a letter), unique within the TabsBlock;
     *                   used in DOM ids and in the location hash ("#tab={id}", a path for nested groups); differs from
     *                   the ids of the other hash-synced tab groups of the page
     */
    public static function create(string $id, string|TranslatableInterface $label): self
    {
        return new self($id, $label);
    }

    public function label(string|TranslatableInterface $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * @param Icon|string|null $icon an Icon case or the name of an application icon (templates/bundles/PageRenderBundle/icons/<name>.svg.twig)
     */
    public function icon(Icon|string|null $icon): static
    {
        if (\is_string($icon) && 1 !== preg_match(Icon::NAME_PATTERN, $icon)) {
            throw new InvalidArgumentException(\sprintf('Invalid icon name "%s": use lowercase letters, digits and dashes.', $icon));
        }
        $this->icon = $icon;

        return $this;
    }

    /**
     * Counter badge next to the label. null hides the badge, 0 is shown.
     */
    public function count(?int $count): static
    {
        if (null !== $count && $count < 0) {
            throw new InvalidArgumentException(\sprintf('Invalid tab count %d: it cannot be negative (use null to hide the badge).', $count));
        }
        $this->count = $count;

        return $this;
    }

    /**
     * Child blocks, rendered in order with page_render_block() (isolated context).
     */
    public function add(BlockInterface ...$blocks): static
    {
        if (null !== $this->lazyUrl && [] !== $blocks) {
            throw new LogicException(\sprintf('Tab "%s" is lazy (its content is loaded from "%s"): it cannot have child blocks. Remove lazy() or the blocks.', $this->id, $this->lazyUrl));
        }
        foreach ($blocks as $block) {
            $this->blocks[] = $block;
        }

        return $this;
    }

    /**
     * Loads the panel content from $url into <turbo-frame loading="lazy"> when the tab is first shown.
     *
     * Requires Hotwired Turbo on the page. The page behind $url must be built with Page::turboFrame($frameId), so that
     * the response contains the frame. Frame ids are DOM ids (unique per page): pass $frameId when several tab groups
     * on one page use the same tab id. Without Turbo the panel shows a loading text and a link to $url.
     *
     * The frame has target="_top": links inside it (row links, actions) open the whole page; only the pagination, sort
     * links and the filter form of the loaded page stay in the frame. To keep another link in the frame, give it
     * data-turbo-frame="{frameId}", e.g. Action::attr(['data-turbo-frame' => $frameId]).
     *
     * @param string      $url     relative URL or http(s) URL (javascript:, data:, ... are rejected)
     * @param string|null $frameId Turbo frame id; defaults to the tab id
     */
    public function lazy(string $url, ?string $frameId = null): static
    {
        if ([] !== $this->blocks) {
            throw new LogicException(\sprintf('Tab "%s" already has child blocks: a lazy tab loads its whole content from the URL. Remove the blocks or do not call lazy().', $this->id));
        }
        $safe = Html::safeUrl($url, ['http', 'https']);
        if (null === $safe) {
            throw new InvalidArgumentException(\sprintf('Unsafe or empty lazy tab URL "%s": use a relative URL or an http(s) URL (generate it with the router).', $url));
        }
        $frameId ??= $this->id;
        AbstractBlock::assertValidId($frameId);
        $this->lazyUrl = $safe;
        $this->frameId = $frameId;

        return $this;
    }

    /**
     * Shows the tab only when isGranted($attribute, $subject) is true. Requires symfony/security-bundle (the "security.authorization_checker" service).
     */
    public function grantedIf(?string $attribute, mixed $subject = null): static
    {
        $this->grantedAttribute = $attribute;
        $this->grantedSubject = $subject;

        return $this;
    }

    public function isLazy(): bool
    {
        return null !== $this->lazyUrl;
    }

    /**
     * Whether a form inside this panel (at any depth) was submitted and is invalid. Such a tab is selected first
     * and marked with data-pr-tab-error.
     */
    public function hasErrors(): bool
    {
        return self::containsInvalidForm($this->blocks);
    }

    /**
     * @param iterable<BlockInterface> $blocks
     */
    private static function containsInvalidForm(iterable $blocks): bool
    {
        foreach ($blocks as $block) {
            if ($block instanceof FormAwareBlockInterface && false === ($block->getFormView()->vars['valid'] ?? true)) {
                return true;
            }
            if ($block instanceof ContainerBlockInterface && self::containsInvalidForm($block->getChildren())) {
                return true;
            }
        }

        return false;
    }
}
