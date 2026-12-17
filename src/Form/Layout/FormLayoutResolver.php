<?php

declare(strict_types=1);

namespace PageRender\Form\Layout;

use PageRender\Action\ActionResolver;
use PageRender\Action\ResolvedAction;
use PageRender\Block\FormBlock;
use PageRender\Block\TabbedFormBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Form\AbstractFormBlock;
use PageRender\Form\AbstractTab;
use PageRender\Form\Field;
use PageRender\Form\LinkTab;
use PageRender\Form\Row;
use PageRender\Form\Tab;
use PageRender\Form\TemplateTab;
use PageRender\Form\VerticalTab;
use PageRender\Form\WidgetRegistry;
use PageRender\Form\Width;
use PageRender\Value\ValueRenderer;
use Symfony\Component\Form\FormView;

/**
 * Resolves the layout of a form block against its FormView before anything is rendered:
 *
 * - every field name must exist in the form (InvalidArgumentException listing the available children);
 * - a field can be placed once (a field and its own child cannot both be placed either);
 * - widgets must exist in the WidgetRegistry and fit the field (e.g. "switch" needs a checkbox);
 * - tab DOM ids must be unique, active() must name a tab with a panel;
 * - tabs containing a field with errors are marked; row widths are computed (see Width).
 */
final class FormLayoutResolver
{
    /** Location of the fields placed by the default layout of a FormBlock (no rows()), used in error messages. */
    private const string DEFAULT_LAYOUT = 'the form';

    public function __construct(
        private readonly WidgetRegistry $widgets,
        private readonly ValueRenderer $values,
        private readonly ?ActionResolver $actions = null,
    ) {
    }

    /**
     * Resolves the layout of a form block against its FormView: field views, widths, widget templates, tab DOM ids
     * and tab errors.
     *
     * @throws InvalidArgumentException for unknown or duplicate fields, unknown widgets, widgets
     *                                                    that do not fit their field, unknown active tabs, DOM id collisions
     */
    public function resolve(AbstractFormBlock $block): FormLayout
    {
        $view = $block->getFormView();
        $placed = [];

        if ($block instanceof TabbedFormBlock) {
            $rows = $this->resolveRows($view, $block->header, 'the header', $placed);
            $tabs = [] === $block->tabs ? null : $this->resolveTabs($block, $view, $placed);

            return new FormLayout($view, $rows, $tabs);
        }

        if ($block instanceof FormBlock) {
            return $this->resolveFormBlock($block, $view, $placed);
        }

        throw new LogicException(\sprintf('Cannot resolve the layout of "%s": only FormBlock and TabbedFormBlock are supported.', get_debug_type($block)));
    }

    /**
     * @param array<string, string> $placed
     */
    private function resolveFormBlock(FormBlock $block, FormView $view, array &$placed): FormLayout
    {
        foreach ($block->fields as $config) {
            $this->findView($view, $config, 'field()');
        }

        if ([] !== $block->rows) {
            $rows = $this->resolveRows($view, $block->rows, 'rows()', $placed, $block->fields);
        } else {
            $fields = [];
            foreach ($view->children as $name => $child) {
                if (!$this->isHidden($child)) {
                    $fields[] = $block->fields[(string) $name] ?? Field::create((string) $name);
                }
            }
            if ($block->isFilter) {
                // Filters: every field in one compact grid row.
                $layoutRows = [] === $fields ? [] : [Row::create(...$fields)];
            } else {
                $layoutRows = array_map(static fn (Field $field): Row => Row::create($field), $fields);
            }
            $rows = $this->resolveRows($view, $layoutRows, self::DEFAULT_LAYOUT, $placed);
        }

        $rest = [];
        foreach ($block->fields as $name => $config) {
            if (!isset($placed[$name])) {
                $rest[] = new RowLayout([$this->resolveField($view, $config, Width::Full, 'field()', $placed)]);
            }
        }

        return new FormLayout($view, $rows, null, $rest);
    }

    /**
     * @param list<Row>             $rows
     * @param array<string, string> $placed
     * @param array<string, Field>  $configs field() configurations applied to fields named by a plain string
     *
     * @return list<RowLayout>
     */
    private function resolveRows(FormView $view, array $rows, string $location, array &$placed, array $configs = []): array
    {
        $resolved = [];
        foreach ($rows as $row) {
            $fields = [];
            foreach ($row->fields as $field) {
                if (isset($configs[$field->name]) && $configs[$field->name] !== $field) {
                    if ($field->isConfigured()) {
                        throw new InvalidArgumentException(\sprintf('Form field "%s" is configured twice: in a Row and with FormBlock::field(). Configure it in one place.', $field->name));
                    }
                    $field = $configs[$field->name];
                }
                $fields[] = $field;
            }

            $widths = $this->computeWidths($fields);
            $layouts = [];
            foreach ($fields as $i => $field) {
                $layouts[] = $this->resolveField($view, $field, $widths[$i], $location, $placed);
            }

            $attr = $row->attr;
            $class = $attr['class'] ?? null;
            unset($attr['class']);
            $resolved[] = new RowLayout($layouts, \is_string($class) && '' !== trim($class) ? trim($class) : null, $attr);
        }

        return $resolved;
    }

    /**
     * Fields without a width share the columns left in the row (see Width).
     *
     * @param list<Field> $fields
     *
     * @return list<Width>
     */
    private function computeWidths(array $fields): array
    {
        $explicit = 0;
        $auto = 0;
        foreach ($fields as $field) {
            if (null === $field->width) {
                ++$auto;
            } else {
                $explicit += $field->width->span();
            }
        }
        $share = $auto > 0 ? intdiv(max(0, 12 - $explicit), $auto) : 12;
        $default = Width::fit($share) ?? (0 === $explicit ? Width::Quarter : Width::Full);

        return array_map(static fn (Field $field): Width => $field->width ?? $default, $fields);
    }

    /**
     * @param array<string, string> $placed
     */
    private function resolveField(FormView $root, Field $field, Width $width, string $location, array &$placed): FieldLayout
    {
        $view = $this->findView($root, $field, $location);
        $this->place($field->name, $location, $placed);

        $template = $field->template;
        if (null !== $field->widget) {
            $definition = $this->widgets->get($field->widget);
            $this->assertWidgetFits($field, $view);
            $template ??= $definition->template;
        }

        $label = match (true) {
            false === $field->label => false,
            null === $field->label => null,
            default => $this->values->translate($field->label),
        };
        $help = null === $field->help ? null : $this->values->translate($field->help);

        return new FieldLayout($view, $field, $width, $this->isHidden($view), $template, $label, $help, $this->fieldVars($view, $field, $label, $help));
    }

    /**
     * Variables passed to form_row() so that the bundle theme applies the Field configuration.
     *
     * @return array<string, mixed>
     */
    private function fieldVars(FormView $view, Field $field, string|false|null $label, ?string $help): array
    {
        $vars = [];
        if ([] !== $field->attr) {
            $vars['attr'] = self::mergeAttributes(\is_array($view->vars['attr'] ?? null) ? $view->vars['attr'] : [], $field->attr);
        }
        if ([] !== $field->rowAttr) {
            $vars['row_attr'] = self::mergeAttributes(\is_array($view->vars['row_attr'] ?? null) ? $view->vars['row_attr'] : [], $field->rowAttr);
        }
        if (false === $label) {
            $vars['label'] = false;
        } elseif (null !== $label) {
            // "label" for any theme (translated by it), "pr_label" is printed as is by the bundle theme.
            $vars['label'] = $label;
            $vars['pr_label'] = $label;
        }
        if (null !== $help) {
            $vars['help'] = $help;
            $vars['pr_help'] = $help;
        }

        return $vars;
    }

    /**
     * Classes are appended (FormType classes first), other attributes override; null removes an attribute.
     *
     * @param array<array-key, mixed>                  $base
     * @param array<string, string|int|float|bool|null> $extra
     *
     * @return array<array-key, mixed>
     */
    public static function mergeAttributes(array $base, array $extra): array
    {
        $merged = array_replace($base, $extra);
        if (\array_key_exists('class', $extra) && \is_string($extra['class'])) {
            $merged['class'] = trim((\is_string($base['class'] ?? null) ? $base['class'] : '').' '.$extra['class']);
        }
        foreach ($merged as $name => $value) {
            if (null === $value) {
                $merged[$name] = false; // the form theme skips false attributes
            }
        }

        return $merged;
    }

    /**
     * @param array<string, string> $placed
     */
    private function resolveTabs(TabbedFormBlock $block, FormView $view, array &$placed): TabGroupLayout
    {
        $groupId = $block->getId().'-tabs';
        $domIds = [$block->getId() => 'the block', $groupId => 'the tab list'];
        $tabs = [];
        foreach ($block->tabs as $tab) {
            $layout = match (true) {
                $tab instanceof Tab => $this->resolveTab($tab, $groupId, $view, $placed, $domIds),
                $tab instanceof LinkTab => $this->resolveLinkTab($tab, $groupId, $domIds),
                $tab instanceof TemplateTab => new TabLayout(
                    $tab->id,
                    $this->values->translate($tab->label),
                    $tab->icon,
                    TabLayout::KIND_TEMPLATE,
                    $this->domId($groupId.'-tab-'.$tab->id, $tab, $domIds),
                    $this->domId($groupId.'-panel-'.$tab->id, $tab, $domIds),
                    template: $tab->template,
                    vars: $tab->vars,
                ),
            };
            if (null !== $layout) {
                $tabs[] = $layout;
            }
        }

        if (null !== $block->activeTab) {
            $active = null;
            foreach ($block->tabs as $tab) {
                if ($tab->id === $block->activeTab) {
                    $active = $tab;
                }
            }
            if (null === $active || $active instanceof LinkTab) {
                $ids = array_map(static fn (AbstractTab $tab): string => $tab->id, array_filter($block->tabs, static fn (AbstractTab $tab): bool => !$tab instanceof LinkTab));
                throw new InvalidArgumentException(\sprintf('TabbedFormBlock::active("%s"): %s. Tabs with a panel: "%s".', $block->activeTab, null === $active ? 'there is no such tab' : 'a LinkTab has no panel', implode('", "', $ids)));
            }
        }

        $label = null !== $block->title ? $this->values->translate($block->title) : $this->values->translate('tabs.label', [], ValueRenderer::TRANSLATION_DOMAIN);

        return new TabGroupLayout($groupId, TabGroupLayout::HORIZONTAL, $block->syncHash, $label, $tabs, $block->activeTab);
    }

    /**
     * @param array<string, string> $placed
     * @param array<string, string> $domIds
     */
    private function resolveTab(Tab $tab, string $groupId, FormView $view, array &$placed, array &$domIds): TabLayout
    {
        $location = \sprintf('tab "%s"', $tab->id);
        $tabDomId = $this->domId($groupId.'-tab-'.$tab->id, $tab, $domIds);
        $panelDomId = $this->domId($groupId.'-panel-'.$tab->id, $tab, $domIds);
        $label = $this->values->translate($tab->label);

        if ([] !== $tab->tabs) {
            $subGroupId = $this->domId($groupId.'-sub-'.$tab->id, $tab, $domIds);
            $subTabs = [];
            foreach ($tab->tabs as $verticalTab) {
                $rows = $this->resolveRows($view, $verticalTab->rows, \sprintf('tab "%s" > "%s"', $tab->id, $verticalTab->id), $placed);
                $subTabs[] = new TabLayout(
                    $verticalTab->id,
                    $this->values->translate($verticalTab->label),
                    $verticalTab->icon,
                    TabLayout::KIND_ROWS,
                    $this->domId($subGroupId.'-tab-'.$verticalTab->id, $verticalTab, $domIds),
                    $this->domId($subGroupId.'-panel-'.$verticalTab->id, $verticalTab, $domIds),
                    rows: $rows,
                    hasErrors: self::rowsHaveErrors($rows),
                );
            }
            $group = new TabGroupLayout($subGroupId, TabGroupLayout::VERTICAL, false, $label, $subTabs);

            return new TabLayout($tab->id, $label, $tab->icon, TabLayout::KIND_TABS, $tabDomId, $panelDomId, group: $group, hasErrors: $group->hasErrors());
        }

        $rows = $this->resolveRows($view, $tab->rows, $location, $placed);

        return new TabLayout($tab->id, $label, $tab->icon, TabLayout::KIND_ROWS, $tabDomId, $panelDomId, rows: $rows, hasErrors: self::rowsHaveErrors($rows));
    }

    /**
     * @param array<string, string> $domIds
     */
    private function resolveLinkTab(LinkTab $tab, string $groupId, array &$domIds): ?TabLayout
    {
        if (\is_string($tab->link)) {
            $url = $tab->link;
        } else {
            $actions = $this->actions ?? throw new LogicException(\sprintf('LinkTab "%s" uses an Action, but no ActionResolver is available.', $tab->id));
            $resolved = $actions->resolve($tab->link);
            if (!$resolved instanceof ResolvedAction) {
                return null; // hidden by visibleIf() / grantedIf()
            }
            $url = $resolved->url;
        }
        $domId = $this->domId($groupId.'-tab-'.$tab->id, $tab, $domIds);

        return new TabLayout($tab->id, $this->values->translate($tab->label), $tab->icon, TabLayout::KIND_LINK, $domId, $domId, url: $url);
    }

    /**
     * @param list<RowLayout> $rows
     */
    private static function rowsHaveErrors(array $rows): bool
    {
        foreach ($rows as $row) {
            if ($row->hasErrors()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, string> $domIds
     */
    private function domId(string $id, AbstractTab $tab, array &$domIds): string
    {
        if (isset($domIds[$id])) {
            throw new InvalidArgumentException(\sprintf('Tab "%s" produces the DOM id "%s", already used by %s. Rename one of the tabs.', $tab->id, $id, $domIds[$id]));
        }
        $domIds[$id] = \sprintf('tab "%s"', $tab->id);

        return $id;
    }

    private function findView(FormView $root, Field $field, string $location): FormView
    {
        $view = $root;
        $path = [];
        foreach ($field->getPath() as $name) {
            if (!isset($view->children[$name])) {
                $rootName = $root->vars['name'] ?? null;
                $owner = [] === $path ? \sprintf('form "%s"', \is_string($rootName) ? $rootName : '') : \sprintf('field "%s"', implode('.', $path));
                $available = array_map('strval', array_keys($view->children));
                throw new InvalidArgumentException(\sprintf(
                    'Unknown form field "%s" in %s: %s has no child "%s". Available fields: %s. Check the name in the FormType (fields added conditionally may be missing).',
                    $field->name,
                    $location,
                    $owner,
                    $name,
                    [] === $available ? 'none' : '"'.implode('", "', $available).'"',
                ));
            }
            $view = $view->children[$name];
            $path[] = $name;
        }

        return $view;
    }

    /**
     * @param array<string, string> $placed
     */
    private function place(string $name, string $location, array &$placed): void
    {
        if (isset($placed[$name])) {
            throw new InvalidArgumentException(\sprintf('Form field "%s" is placed twice: in %s and in %s. A field can be rendered only once.', $name, $placed[$name], $location));
        }
        foreach ($placed as $other => $otherLocation) {
            if (str_starts_with($name, $other.'.')) {
                // The default layout of a FormBlock (no rows()) places every top-level field whole.
                $hint = self::DEFAULT_LAYOUT === $otherLocation
                    ? \sprintf(' Without rows() every top-level field is placed whole: list the children of "%s" in FormBlock::rows() to configure one of them with field().', $other)
                    : '';
                throw new InvalidArgumentException(\sprintf('Form field "%s" (%s) is inside "%s", which is already placed in %s and renders all its children. Place the children of "%s" one by one instead.%s', $name, $location, $other, $otherLocation, $other, $hint));
            }
            if (str_starts_with((string) $other, $name.'.')) {
                throw new InvalidArgumentException(\sprintf('Form field "%s" (%s) contains "%s", which is already placed in %s. Place the children of "%s" one by one instead.', $name, $location, $other, $otherLocation, $name));
            }
        }
        $placed[$name] = $location;
    }

    private function assertWidgetFits(Field $field, FormView $view): void
    {
        $blockPrefixes = $view->vars['block_prefixes'] ?? null;
        $prefixes = \is_array($blockPrefixes) ? array_filter($blockPrefixes, \is_string(...)) : [];
        $compound = true === ($view->vars['compound'] ?? false);
        $problem = match ($field->widget) {
            WidgetRegistry::SWITCH => \in_array('checkbox', $prefixes, true) ? null : 'needs a CheckboxType field',
            WidgetRegistry::CODE => $compound ? 'needs a single-value field such as TextareaType' : null,
            WidgetRegistry::CHOICE_BUTTONS => \in_array('choice', $prefixes, true) && true === ($view->vars['expanded'] ?? false) ? null : 'needs a ChoiceType/EnumType field with the option "expanded" => true',
            WidgetRegistry::COLLECTION => \in_array('collection', $prefixes, true) ? null : 'needs a CollectionType field',
            default => null,
        };
        if (null !== $problem) {
            throw new InvalidArgumentException(\sprintf('Widget "%s" of form field "%s" %s (block prefixes: "%s").', $field->widget, $field->name, $problem, implode('", "', $prefixes)));
        }
    }

    private function isHidden(FormView $view): bool
    {
        return \in_array('hidden', \is_array($view->vars['block_prefixes'] ?? null) ? $view->vars['block_prefixes'] : [], true);
    }
}
