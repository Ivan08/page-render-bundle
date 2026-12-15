<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Details\DetailsItem;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Formatter\FormatterInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * "Show" view of one object: a card with a definition list (<dl>/<dt>/<dd>).
 *
 *     DetailsBlock::create($user)
 *         ->title('User')
 *         ->field('Email', 'email', Format::email())
 *         ->field('Author', 'author.name')->help('Who created the record')
 *         ->field('Roles', fn (User $u) => $u->getRoles())
 *         ->row('Generated at', new \DateTimeImmutable(), Format::date('d.m.Y'))
 *         ->actions(Action::edit('app_user_edit', ['id' => Row::path('id')]))
 *         ->columns(2);
 *
 * Values go through the escaping boundary (page_render_path() / page_render_value()), labels are escaped text.
 * The subject is the "row" of the actions and formatters: Row::path('id') reads from it, grantedIf() without
 * subject checks it.
 */
final class DetailsBlock extends AbstractBlock
{
    public private(set) mixed $subject;
    public private(set) string|TranslatableInterface|null $title = null;
    public private(set) string|TranslatableInterface|null $description = null;
    /** @var list<DetailsItem> */
    public private(set) array $items = [];
    /** @var list<Action|Dropdown> card header actions, resolved with the subject as row */
    public private(set) array $actions = [];
    /** 1: label and value side by side; 2: two columns of stacked items on medium screens and wider. */
    public private(set) int $columns = 1;
    /** Text shown when there are no (visible) items; null: the translated default "details.empty". */
    public private(set) string|TranslatableInterface|null $emptyMessage = null;

    private function __construct(mixed $subject)
    {
        $this->subject = $subject;
    }

    /**
     * @param mixed $subject object or array the fields are read from (null renders every field as the empty value)
     */
    public static function create(mixed $subject = null): self
    {
        return new self($subject);
    }

    public function getTemplate(): string
    {
        return '@PageRender/blocks/details.html.twig';
    }

    public function title(string|TranslatableInterface|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function description(string|TranslatableInterface|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Adds an item whose value is read from the subject.
     *
     * @param string|(\Closure(mixed): mixed) $path property path ("author.name") or Closure(subject)
     */
    public function field(string|TranslatableInterface $label, string|\Closure $path, FormatterInterface ...$formatters): static
    {
        $this->items[] = DetailsItem::field($label, $path, ...$formatters);

        return $this;
    }

    /**
     * Adds an item with an explicit value (escaped like any other value; formatters may return Markup).
     */
    public function row(string|TranslatableInterface $label, mixed $value, FormatterInterface ...$formatters): static
    {
        $this->items[] = DetailsItem::value($label, $value, ...$formatters);

        return $this;
    }

    public function addItem(DetailsItem ...$items): static
    {
        foreach ($items as $item) {
            $this->items[] = $item;
        }

        return $this;
    }

    /**
     * Hint under the value of the last added item.
     */
    public function help(string|TranslatableInterface|null $help): static
    {
        $this->lastItem('help')->help($help);

        return $this;
    }

    /**
     * Shows the last added item only when isGranted($attribute, $subject) is true (default subject: the details
     * subject). Requires symfony/security-bundle (the "security.authorization_checker" service).
     */
    public function grantedIf(?string $attribute, mixed $subject = null): static
    {
        $item = $this->lastItem('grantedIf');
        if (\func_num_args() > 1) {
            $item->grantedIf($attribute, $subject);
        } else {
            $item->grantedIf($attribute);
        }

        return $this;
    }

    /**
     * Card header actions. The subject is the row: Action::edit('app_user_edit', ['id' => Row::path('id')]).
     */
    public function actions(Action|Dropdown ...$actions): static
    {
        foreach ($actions as $action) {
            $this->actions[] = $action;
        }

        return $this;
    }

    /**
     * @param int $columns 1 (label next to value) or 2 (two columns of items on medium screens and wider)
     */
    public function columns(int $columns): static
    {
        if (1 !== $columns && 2 !== $columns) {
            throw new InvalidArgumentException(\sprintf('Invalid number of details columns %d: use 1 or 2.', $columns));
        }
        $this->columns = $columns;

        return $this;
    }

    public function emptyMessage(string|TranslatableInterface|null $message): static
    {
        $this->emptyMessage = $message;

        return $this;
    }

    private function lastItem(string $method): DetailsItem
    {
        $last = array_key_last($this->items);
        if (null === $last) {
            throw new LogicException(\sprintf('DetailsBlock::%s() applies to the last added item: call field() or row() first.', $method));
        }

        return $this->items[$last];
    }
}
