<?php

declare(strict_types=1);

namespace PageRender\Form;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Action\Variant;
use PageRender\Block\AbstractBlock;
use PageRender\Block\FormAwareBlockInterface;
use PageRender\Block\WidgetAwareBlockInterface;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Value\Html;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Common part of FormBlock and TabbedFormBlock: the form, the card header and the footer.
 *
 * Footer: secondary actions on the left (POST actions such as Action::delete() render as <button form="..."> bound to a
 * standalone form printed after the closing </form>, so forms are never nested), then reset, cancel and the submit button.
 *
 * The block keeps the form: a FormInterface is turned into a FormView once (getFormView() always returns the same
 * instance, the one that is rendered). A submitted invalid form makes the page respond with HTTP 422.
 */
abstract class AbstractFormBlock extends AbstractBlock implements FormAwareBlockInterface, WidgetAwareBlockInterface
{
    public protected(set) string|TranslatableInterface|null $title = null;
    public protected(set) string|TranslatableInterface|null $description = null;
    /** Label of the submit button; null when the block has no submit button (noSubmit()). */
    public protected(set) string|TranslatableInterface|null $submitLabel;
    public protected(set) Variant $submitVariant = Variant::Primary;
    /** false: no reset link; true: the current URL without the form parameters; a URL or a GET/POST Action. */
    public protected(set) Action|string|bool $reset = false;
    /** @var list<Action|Dropdown> */
    public protected(set) array $secondary = [];
    public protected(set) ?Action $cancel = null;

    /** @var FormInterface<covariant mixed>|null */
    private ?FormInterface $form;
    private ?FormView $view;

    /**
     * @param FormInterface<covariant mixed>|FormView $form the root form (its view is created once) or the root view
     *
     * @throws InvalidArgumentException when a child form or view is given
     */
    protected function __construct(FormInterface|FormView $form, string|TranslatableInterface $submitLabel)
    {
        if ($form instanceof FormInterface) {
            if (!$form->isRoot()) {
                throw new InvalidArgumentException(\sprintf('Form blocks render a whole form: pass the root form, not its child "%s".', $form->getName()));
            }
            $this->form = $form;
            $this->view = null;
        } else {
            if (null !== $form->parent) {
                $childName = $form->vars['name'] ?? null;
                throw new InvalidArgumentException(\sprintf('Form blocks render a whole form: pass the root FormView ($form->createView()), not the view of child "%s".', \is_string($childName) ? $childName : '?'));
            }
            $this->form = null;
            $this->view = $form;
        }
        $this->submitLabel = $submitLabel;
    }

    /**
     * The view that is rendered (created once from the FormInterface).
     */
    public function getFormView(): FormView
    {
        if (null === $this->view) {
            \assert(null !== $this->form);
            $this->view = $this->form->createView();
        }

        return $this->view;
    }

    /**
     * The form passed to create(), or null when the block was created from a FormView.
     *
     * @return FormInterface<covariant mixed>|null
     */
    public function getForm(): ?FormInterface
    {
        return $this->form;
    }

    /**
     * Title of the card header.
     */
    public function title(string|TranslatableInterface|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    /**
     * Text under the title of the card header.
     */
    public function description(string|TranslatableInterface|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Configures the submit button (type="submit"). The label defaults to "Save" ("Apply" for filters).
     */
    public function submit(string|TranslatableInterface|null $label = null, Variant $variant = Variant::Primary): static
    {
        $this->submitLabel = $label ?? $this->defaultSubmitLabel();
        $this->submitVariant = $variant;

        return $this;
    }

    /**
     * Removes the submit button (e.g. the FormType has its own SubmitType buttons).
     */
    public function noSubmit(): static
    {
        $this->submitLabel = null;

        return $this;
    }

    /**
     * Reset link in the footer (never a type="reset" button: it would only restore the values just submitted).
     *
     * true: the current URL without the parameters of this form (and without the pagination parameter for filters);
     * a string: this URL; an Action: this action; false/null: no reset link.
     */
    public function reset(Action|string|bool|null $reset = true): static
    {
        if (\is_string($reset) && null === Html::safeUrl($reset)) {
            throw new InvalidArgumentException(\sprintf('Invalid reset URL "%s": use a relative or http(s) URL, or true for the current URL without the form parameters.', $reset));
        }
        $this->reset = $reset ?? false;

        return $this;
    }

    /**
     * Extra footer actions, shown on the left (e.g. Action::delete('app_item_delete', ['id' => $id])).
     */
    public function secondary(Action|Dropdown ...$actions): static
    {
        foreach ($actions as $action) {
            $this->secondary[] = $action;
        }

        return $this;
    }

    /**
     * Cancel link next to the submit button, e.g. Action::cancel('app_item_index').
     */
    public function cancel(?Action $action): static
    {
        $this->cancel = $action;

        return $this;
    }

    /**
     * Names of the widgets used by the configured fields (their assets are added to the page).
     *
     * @return list<string>
     */
    public function getWidgets(): array
    {
        $widgets = [];
        foreach ($this->getConfiguredFields() as $field) {
            if (null !== $field->widget && !\in_array($field->widget, $widgets, true)) {
                $widgets[] = $field->widget;
            }
        }

        return $widgets;
    }

    /**
     * Every Field configured on the block (in rows, tabs, header, field()).
     *
     * @return iterable<Field>
     */
    abstract public function getConfiguredFields(): iterable;

    protected function defaultSubmitLabel(): TranslatableInterface
    {
        return new TranslatableMessage('action.save', [], 'PageRenderBundle');
    }
}
