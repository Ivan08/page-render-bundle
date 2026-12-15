<?php

declare(strict_types=1);

namespace PageRender\Form;

use PageRender\Action\Action;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Value\Html;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A tab that is a plain link to another page (e.g. a separate SEO or history page of the same record).
 * Rendered as <a role="tab" href="...">; page-render.js does not intercept it.
 *
 *     LinkTab::create('history', 'History', Action::link('History', 'app_item_history', ['id' => $item->getId()]))
 *     LinkTab::create('docs', 'Help', '/help/items')
 *
 * Only GET actions are allowed. An action hidden by visibleIf()/grantedIf() hides the tab. The tab label is used,
 * not the label of the action.
 */
final class LinkTab extends AbstractTab
{
    public private(set) Action|string $link;

    protected function __construct(string $id, string|TranslatableInterface $label, Action|string $link)
    {
        parent::__construct($id, $label);
        if ($link instanceof Action && $link->isPost()) {
            throw new InvalidArgumentException(\sprintf('LinkTab "%s" needs a GET action: a POST action cannot be a link. Put POST actions into the form footer (secondary()).', $id));
        }
        if (\is_string($link) && null === Html::safeUrl($link)) {
            throw new InvalidArgumentException(\sprintf('Unsafe URL "%s" for LinkTab "%s": only relative URLs and http(s)/mailto/tel are allowed.', $link, $id));
        }
        $this->link = $link;
    }

    /**
     * A tab that is a link to another page: a GET Action (resolved by the ActionResolver, omitted when hidden or
     * not granted) or a safe URL.
     *
     * @throws InvalidArgumentException for an invalid id, a POST Action or an unsafe URL
     */
    public static function create(string $id, string|TranslatableInterface $label, Action|string $link): self
    {
        return new self($id, $label, $link);
    }
}
