<?php

declare(strict_types=1);

namespace PageRender\Form;

use PageRender\Exception\InvalidArgumentException;

/**
 * Form field widgets: built-in ones plus application widgets from "page_render.form.widgets".
 *
 * A widget template receives: field (FormView), config (PageRender\Form\Field), block (the form block),
 * label (string|false|null), help (string|null) and must render label, widget, help and errors of the field.
 */
final class WidgetRegistry
{
    public const string AUTO = 'auto';
    public const string SWITCH = 'switch';
    public const string CODE = 'code';
    public const string CHOICE_BUTTONS = 'choice_buttons';
    public const string COLLECTION = 'collection';

    public const array BUILTIN = [
        self::AUTO => null,
        self::SWITCH => '@PageRender/form/widgets/switch.html.twig',
        self::CODE => '@PageRender/form/widgets/code.html.twig',
        self::CHOICE_BUTTONS => '@PageRender/form/widgets/choice_buttons.html.twig',
        self::COLLECTION => '@PageRender/form/widgets/collection.html.twig',
    ];

    /** @var array<string, WidgetDefinition> */
    private array $widgets = [];

    /**
     * @param array<string, array{template: string, stylesheets?: list<string>, scripts?: list<string>}> $widgets
     */
    public function __construct(array $widgets = [])
    {
        foreach (self::BUILTIN as $name => $template) {
            $this->widgets[$name] = new WidgetDefinition($name, $template);
        }
        foreach ($widgets as $name => $config) {
            if (1 !== preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                throw new InvalidArgumentException(\sprintf('Invalid widget name "%s": use lowercase letters, digits and "_".', $name));
            }
            $this->widgets[$name] = new WidgetDefinition($name, $config['template'], array_values($config['stylesheets'] ?? []), array_values($config['scripts'] ?? []));
        }
    }

    public function has(string $name): bool
    {
        return isset($this->widgets[$name]);
    }

    public function get(string $name): WidgetDefinition
    {
        return $this->widgets[$name] ?? throw new InvalidArgumentException(\sprintf('Unknown form widget "%s". Known widgets: "%s". Register application widgets under "page_render.form.widgets".', $name, implode('", "', array_keys($this->widgets))));
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->widgets);
    }
}
