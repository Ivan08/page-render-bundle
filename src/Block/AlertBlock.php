<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Action\Icon;
use PageRender\Action\Variant;
use PageRender\Exception\InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A message box: info, success, warning or danger.
 *
 *     AlertBlock::warning('The import is still running.', 'Import')->dismissible();
 *
 * Danger and warning alerts use role="alert" (announced immediately), info and success use role="status".
 * Message and title are plain text (escaped). Dismissible alerts get a close button handled by page-render.js
 * ([data-pr-dismiss] removes the closest [data-pr-dismissible]).
 */
final class AlertBlock extends AbstractBlock
{
    public private(set) Variant $variant;
    public private(set) string|TranslatableInterface $message;
    public private(set) string|TranslatableInterface|null $title;
    public private(set) bool $dismissible = false;
    public private(set) Icon|string|null $icon;

    private function __construct(Variant $variant, string|TranslatableInterface $message, string|TranslatableInterface|null $title)
    {
        $this->variant = $variant;
        $this->message = $message;
        $this->title = $title;
        $this->icon = match ($variant) {
            Variant::Success => Icon::Check,
            Variant::Warning, Variant::Danger => Icon::Warning,
            default => Icon::Info,
        };
    }

    public static function info(string|TranslatableInterface $message, string|TranslatableInterface|null $title = null): self
    {
        return new self(Variant::Info, $message, $title);
    }

    public static function success(string|TranslatableInterface $message, string|TranslatableInterface|null $title = null): self
    {
        return new self(Variant::Success, $message, $title);
    }

    public static function warning(string|TranslatableInterface $message, string|TranslatableInterface|null $title = null): self
    {
        return new self(Variant::Warning, $message, $title);
    }

    public static function danger(string|TranslatableInterface $message, string|TranslatableInterface|null $title = null): self
    {
        return new self(Variant::Danger, $message, $title);
    }

    public function getTemplate(): string
    {
        return '@PageRender/blocks/alert.html.twig';
    }

    /**
     * Adds a close button (requires page-render.js).
     */
    public function dismissible(bool $dismissible = true): static
    {
        $this->dismissible = $dismissible;

        return $this;
    }

    /**
     * Replaces the default icon of the variant; null removes the icon.
     */
    public function icon(Icon|string|null $icon): static
    {
        if (\is_string($icon) && 1 !== preg_match('/^[a-z0-9][a-z0-9-]*$/', $icon)) {
            throw new InvalidArgumentException(\sprintf('Invalid icon name "%s": use lowercase letters, digits and dashes.', $icon));
        }
        $this->icon = $icon;

        return $this;
    }

    /**
     * ARIA role: "alert" for danger and warning, "status" otherwise.
     */
    public function getRole(): string
    {
        return Variant::Danger === $this->variant || Variant::Warning === $this->variant ? 'alert' : 'status';
    }
}
