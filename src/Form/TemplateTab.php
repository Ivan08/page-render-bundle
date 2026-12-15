<?php

declare(strict_types=1);

namespace PageRender\Form;

use PageRender\Exception\InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A tab whose panel is rendered by an application template.
 *
 *     TemplateTab::create('preview', 'Preview', 'admin/item/_preview.html.twig', ['item' => $item])
 *
 * The template receives $vars plus "form" (the root FormView, with the bundle form theme applied) and "block"
 * (the TabbedFormBlock); "form" and "block" win over $vars. It may render form fields (form_row(form.notes)):
 * fields rendered there are not rendered again at the end of the form, and their errors mark this tab.
 */
final class TemplateTab extends AbstractTab
{
    public private(set) string $template;
    /** @var array<string, mixed> */
    public private(set) array $vars;

    /**
     * @param array<string, mixed> $vars
     */
    protected function __construct(string $id, string|TranslatableInterface $label, string $template, array $vars)
    {
        parent::__construct($id, $label);
        if ('' === trim($template)) {
            throw new InvalidArgumentException(\sprintf('TemplateTab "%s" needs a template name.', $id));
        }
        foreach (array_keys($vars) as $name) {
            if (!\is_string($name) || 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
                throw new InvalidArgumentException(\sprintf('Invalid variable name "%s" for TemplateTab "%s": use letters, digits and "_".', $name, $id));
            }
        }
        $this->template = $template;
        $this->vars = $vars;
    }

    /**
     * @param array<string, mixed> $vars
     */
    public static function create(string $id, string|TranslatableInterface $label, string $template, array $vars = []): self
    {
        return new self($id, $label, $template, $vars);
    }
}
