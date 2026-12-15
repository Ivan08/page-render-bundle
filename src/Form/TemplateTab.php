<?php

declare(strict_types=1);

namespace PageRender\Form;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Page\Page;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A tab whose panel is rendered by an application template.
 *
 *     TemplateTab::create('preview', 'Preview', 'admin/item/_preview.html.twig', ['item' => $item])
 *
 * The template is included without the caller's context and receives the same context as a TemplateBlock template,
 * plus the form: in order of priority, the page variables (Page::with()), then $vars, then "form" (the root FormView,
 * with the bundle form theme applied), "block" (the TabbedFormBlock), "page" (Page|null) and "page_render" (the page
 * view or null). The names of these variables are reserved (see RESERVED_VARIABLES): passing them in $vars throws.
 * The template may render form fields (form_row(form.notes)): fields rendered there are not rendered again at the
 * end of the form, and their errors mark this tab.
 */
final class TemplateTab extends AbstractTab
{
    /** Variable names set by the bundle (Page::RESERVED_VARIABLES plus "form"): they cannot be used in $vars. */
    public const array RESERVED_VARIABLES = [...Page::RESERVED_VARIABLES, 'form'];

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
            if (\in_array($name, self::RESERVED_VARIABLES, true)) {
                throw new InvalidArgumentException(\sprintf('"%s" cannot be used as a variable name of TemplateTab "%s": "%s" are reserved (set by the bundle).', $name, $id, implode('", "', self::RESERVED_VARIABLES)));
            }
        }
        $this->template = $template;
        $this->vars = $vars;
    }

    /**
     * @param array<string, mixed> $vars template variables (reserved names such as "form", "block" or "page" are rejected)
     */
    public static function create(string $id, string|TranslatableInterface $label, string $template, array $vars = []): self
    {
        return new self($id, $label, $template, $vars);
    }
}
