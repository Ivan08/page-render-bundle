<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Action\Variant;
use PageRender\Form\Width;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\MacroNode;
use Twig\Node\Node;
use Twig\Source;

/**
 * The theme "tailwind" (the base macros of templates/components/_theme.html.twig): stock Tailwind CSS v4 utilities
 * only, and the accessibility checks of ThemeMacrosTestCase with the stock palette (node_modules/tailwindcss/theme.css,
 * OKLCH converted to sRGB; skipped without npm install). Besides, every text of every state of the interactive
 * macros reaches WCAG AA on its background in light and dark mode.
 *
 * @phpstan-import-type Roles from ThemeMacrosTestCase
 */
#[PinnedTheme(Theme::Tailwind)]
final class TailwindThemeMacrosTest extends ThemeMacrosTestCase
{
    /** Classes that only mark an element for other selectors (group-*, peer-* variants) and generate no CSS. */
    private const array MARKER_CLASSES = ['group', 'peer'];

    /** Twig prefixes macro arguments named like reserved words with this character (TempNameExpression::RESERVED_NAME_PREFIX since Twig 3.31). */
    private const string RESERVED_NAME_PREFIX = "\u{035C}";

    /** Surfaces of texts: cards and the page (light); the page, cards and menus (dark). */
    private const array LIGHT_TEXT_SURFACES = ['white', 'gray-50'];
    private const array DARK_TEXT_SURFACES = ['gray-950', 'gray-900', 'gray-800'];

    protected function loadPalette(): ColorPalette
    {
        return ColorPalette::tailwind() ?? self::markTestSkipped('The stock Tailwind palette needs the dev dependencies: npm install ('.ColorPalette::tailwindThemeFile().').');
    }

    /**
     * @return Roles
     */
    protected function roles(): array
    {
        return [
            'focus' => 'indigo-600',
            'focus_dark' => 'indigo-400',
            'invalid_focus' => 'red-600',
            'invalid_focus_dark' => 'red-400',
            'error_text' => 'red-700',
            'error_text_dark' => 'red-400',
            // Outlines are drawn on pages, cards, tab lists (light) and on the page, cards, menus and dark buttons (dark).
            'light_surfaces' => ['white', 'gray-50', 'gray-100'],
            'dark_surfaces' => ['gray-950', 'gray-900', 'gray-800'],
            // Inset outlines: focused menu item, selected tab, selected vertical tab.
            'dark_outline_surfaces' => ['white/5 on gray-800', 'gray-700', 'indigo-400/10 on gray-900'],
            'light_text_surfaces' => self::LIGHT_TEXT_SURFACES,
            'dark_text_surfaces' => self::DARK_TEXT_SURFACES,
            'selected_vertical_tab' => ['indigo-700', 'indigo-50'],
            'tab' => ['gray-600', 'gray-100'],
            'danger_menu_item' => 'red-700',
            'danger_menu_item_backgrounds' => ['red-50', 'gray-100'],
            'menu_item_focus_background' => 'gray-100',
            'switch_dark_track' => 'gray-700',
            'switch_dark_checked' => 'indigo-500',
            'danger_row_action_hover' => 'red-700',
        ];
    }

    public function testEveryClassIsAStockTailwindUtilityOfThePrebuiltStylesheet(): void
    {
        $css = (string) file_get_contents(Theme::bundleDir().'/public/themes/tailwind.css');
        $calls = $this->allCalls();
        $template = "{% import '".self::THEME."' as theme %}";
        foreach ($calls as $call) {
            $template .= '{{ theme.'.$call." }}\n@@\n";
        }
        $outputs = explode("\n@@\n", $this->renderString($template));
        self::assertCount(\count($calls) + 1, $outputs);

        $missing = [];
        foreach ($calls as $i => $call) {
            foreach ($this->classesOf($outputs[$i]) as $class) {
                self::assertDoesNotMatchRegularExpression('~(?:^|[:-])(?:brand|success|error|warning|blue-light|gray-dark|gray-25|theme-(?:xs|sm|md|lg|xl))(?:-|$)~', $class, $call.': a TailAdmin token.');
                if (!\in_array($class, self::MARKER_CLASSES, true) && 1 !== preg_match('/\.'.preg_quote(self::cssEscape($class), '/').'(?![\w\\\\-])/', $css)) {
                    $missing[$class] = $call;
                }
            }
        }

        self::assertSame([], $missing, 'Classes not in public/themes/tailwind.css (not a stock Tailwind v4 utility, or run npm run build:css).');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function stateBackgrounds(): iterable
    {
        yield 'tab' => ['tab()', 'aria-selected:'];
        yield 'vertical tab' => ['vertical_tab()', 'aria-selected:'];
        yield 'current page' => ["table_pagination_item('current')", ''];
    }

    /**
     * A state drawn only with a background colour would vanish in forced colors (backgrounds become Canvas).
     */
    #[DataProvider('stateBackgrounds')]
    public function testStateBackgroundsUseHighlightInForcedColorsMode(string $call, string $state): void
    {
        $classes = $this->classes($call);

        foreach (['forced-color-adjust-none', 'bg-[Highlight]!', 'text-[HighlightText]!'] as $class) {
            self::assertContains('forced-colors:'.$state.$class, $classes);
        }
        $outline = array_values(array_filter($classes, static fn (string $class): bool => str_starts_with($class, 'forced-colors:'.$state.'focus-visible:outline-[')));
        self::assertCount(1, $outline, 'The focus outline keeps a system colour.');
    }

    public function testButtonsKeepTheirShapeInForcedColorsMode(): void
    {
        foreach (Variant::cases() as $variant) {
            $classes = $this->classes("button('".$variant->value."')");

            self::assertContains('forced-colors:border', $classes, 'Backgrounds and box shadows (ring) vanish in forced colors.');
            self::assertContains('forced-colors:border-[ButtonText]', $classes);
        }
    }

    public function testDarkModeSwitchesTheColorSchemeOfNativeControls(): void
    {
        $css = (string) file_get_contents(Theme::bundleDir().'/public/themes/tailwind.css');

        self::assertMatchesRegularExpression("~\\[data-theme=['\"]?dark['\"]?\\]\\{color-scheme:dark\\}~", $css);
        self::assertMatchesRegularExpression("~\\[data-theme=['\"]?light['\"]?\\]\\{color-scheme:light\\}~", $css);
    }

    /**
     * Text and background of a macro in a state; the background (when the state has none) is the surface the
     * element is drawn on. State variants: "" (rest), "hover:", "aria-selected:", "peer-checked:" ...; in dark mode
     * "dark:<state>" wins, then "<state>" (more specific than "dark:"), then "dark:", then the rest classes.
     *
     * @return iterable<string, array{string, string, bool, list<string>}>
     */
    public static function stateTexts(): iterable
    {
        $light = self::LIGHT_TEXT_SURFACES;
        $dark = self::DARK_TEXT_SURFACES;
        foreach (['primary', 'success', 'danger', 'warning', 'info', 'secondary'] as $variant) {
            foreach (['', 'hover:'] as $state) {
                yield from self::stateCase("button('{$variant}')", $state, false, $light);
                yield from self::stateCase("button('{$variant}')", $state, true, $dark);
            }
        }
        foreach (['', 'hover:'] as $state) {
            yield from self::stateCase("table_pagination_item('current')", $state, false, $light);
            yield from self::stateCase("table_pagination_item('current')", $state, true, $dark);
            yield from self::stateCase("table_pagination_item('default')", $state, false, ['white']);
            yield from self::stateCase("table_pagination_item('default')", $state, true, ['gray-900']);
            yield from self::stateCase('menu_item()', $state, false, ['white']);
            yield from self::stateCase('menu_item()', $state, true, ['gray-800']);
            yield from self::stateCase("menu_item('danger')", $state, false, ['white']);
            yield from self::stateCase("menu_item('danger')", $state, true, ['gray-800']);
            yield from self::stateCase("row_action('danger', false)", $state, false, $light);
            yield from self::stateCase("row_action('danger', false)", $state, true, ['gray-900', 'white/[0.03] on gray-900']);
            yield from self::stateCase("row_action('primary', false)", $state, false, $light);
            yield from self::stateCase("row_action('primary', false)", $state, true, ['gray-900']);
            yield from self::stateCase('vertical_tab()', $state, false, ['white']);
            yield from self::stateCase('vertical_tab()', $state, true, ['gray-900']);
            yield from self::stateCase('form_choice_button()', $state, false, ['white']);
            yield from self::stateCase('form_choice_button()', $state, true, ['gray-900']);
            yield from self::stateCase('link()', $state, false, $light);
            yield from self::stateCase('link()', $state, true, $dark);
            yield from self::stateCase('form_check_all_button()', $state, false, $light);
            yield from self::stateCase('form_check_all_button()', $state, true, $dark);
            yield from self::stateCase('page_breadcrumbs_link()', $state, false, ['gray-50']);
            yield from self::stateCase('page_breadcrumbs_link()', $state, true, ['gray-950']);
        }
        // Menu items keyboard-focused (background without hover).
        yield from self::stateCase('menu_item()', 'focus-visible:', false, ['white']);
        yield from self::stateCase('menu_item()', 'focus-visible:', true, ['gray-800']);
        yield from self::stateCase("menu_item('danger')", 'focus-visible:', false, ['white']);
        yield from self::stateCase("menu_item('danger')", 'focus-visible:', true, ['gray-800']);
        // Tabs on their tab list (gray-100; white/5 over the page or a card in dark mode).
        foreach (['', 'hover:', 'aria-selected:'] as $state) {
            yield from self::stateCase('tab()', $state, false, ['gray-100']);
            yield from self::stateCase('tab()', $state, true, ['white/5 on gray-950', 'white/5 on gray-900']);
        }
        yield from self::stateCase('vertical_tab()', 'aria-selected:', false, ['white']);
        yield from self::stateCase('vertical_tab()', 'aria-selected:', true, ['gray-900']);
        yield from self::stateCase('form_choice_button()', 'peer-checked:', false, ['white']);
        yield from self::stateCase('form_choice_button()', 'peer-checked:', true, ['gray-900']);
        foreach (['success', 'danger', 'warning', 'info'] as $variant) {
            yield from self::stateCase("alert('{$variant}')", '', false, $light);
            yield from self::stateCase("alert('{$variant}')", '', true, $dark);
        }
        foreach (['counter()', 'form_filter_counter()'] as $call) {
            yield from self::stateCase($call, '', false, $light);
            yield from self::stateCase($call, '', true, $dark);
        }
        // Secondary texts on cards and the page.
        foreach ([
            'muted()', 'help()', 'card_description()', 'details_term()', 'table_empty()', 'table_pagination_ellipsis()',
            'form_collection_empty()', 'formatter_key_value_term()', 'form_filter_description()', 'form_addon()',
            'page_breadcrumbs_text()', 'table_td()', 'label()', 'form_legend()', 'form_check_label()', 'form_option_label()',
            'details_value()', 'formatter_key_value_value()', 'card_title()', 'page_title()', 'page_body()',
        ] as $call) {
            yield from self::stateCase($call, '', false, $light);
            yield from self::stateCase($call, '', true, $dark);
        }
        yield from self::stateCase('table_th()', '', false, ['gray-50']);
        yield from self::stateCase('table_th()', '', true, ['gray-950/40 on gray-900']);
        yield from self::stateCase('table_sort_link(true)', '', false, ['gray-50']);
        yield from self::stateCase('table_sort_link(true)', '', true, ['gray-950/40 on gray-900']);
        foreach (['input()', 'form_select()', 'form_textarea()', 'form_code()', 'form_file()', 'formatter_json()'] as $call) {
            yield from self::stateCase($call, '', false, ['white']);
            yield from self::stateCase($call, '', true, ['gray-900']);
        }
        yield from self::stateCase('page_skip_link()', 'focus:', false, ['gray-50']);
        yield from self::stateCase('page_skip_link()', 'focus:', true, ['gray-950']);
    }

    /**
     * @param list<string> $surfaces
     *
     * @return iterable<string, array{string, string, bool, list<string>}>
     */
    private static function stateCase(string $call, string $state, bool $dark, array $surfaces): iterable
    {
        yield \sprintf('%s%s %s', $call, $dark ? ' dark' : '', '' === $state ? 'rest' : rtrim($state, ':')) => [$call, $state, $dark, $surfaces];
    }

    /**
     * @param list<string> $surfaces
     */
    #[DataProvider('stateTexts')]
    public function testStateTextReachesAa(string $call, string $state, bool $dark, array $surfaces): void
    {
        $classes = $this->classes($call);
        $variants = array_values(array_unique($dark ? ['dark:'.$state, $state, 'dark:', ''] : [$state, '']));
        $text = $this->firstColor($classes, $variants, 'text');
        self::assertNotNull($text, $call.' has a text colour.');
        $background = $this->firstColor($classes, $variants, 'bg');

        foreach ($surfaces as $surface) {
            $behind = $this->surface(null !== $background ? $background.' on '.$surface : $surface);
            self::assertGreaterThanOrEqual(4.5, $this->contrast($text, $behind), \sprintf(
                '%s %s%s: text-%s on %s over %s.',
                $call, $dark ? 'dark ' : '', '' === $state ? 'rest' : rtrim($state, ':'), $text, $background ?? 'no background', $surface,
            ));
        }
    }

    /**
     * Colour of the first variant (in the given order) that sets one: "text-red-700" with variant "" => "red-700".
     *
     * @param list<string> $classes
     * @param list<string> $variants
     */
    private function firstColor(array $classes, array $variants, string $utility): ?string
    {
        foreach ($variants as $variant) {
            foreach ($classes as $class) {
                if (1 === preg_match('~^'.preg_quote($variant.$utility, '~').'-'.self::COLOR.'$~', $class, $match)) {
                    return $match[1];
                }
            }
        }

        return null;
    }

    private static function nodeName(Node $node): string
    {
        $name = $node->getAttribute('name');
        self::assertIsString($name);

        return $name;
    }

    /**
     * Calls of every macro of the base file with every combination of its argument values.
     *
     * @return list<string>
     */
    private function allCalls(): array
    {
        $values = [
            'variant' => array_map(static fn (Variant $variant): string => $variant->value, Variant::cases()),
            'size' => ['sm', 'md'],
            'context' => ['default', 'button', 'button_icon', 'menu_item', 'alert', 'dismiss', 'tab', 'pagination', 'filter', 'filter_caret', 'external_link', 'collection_remove', 'form'],
            'columns' => [1, 2, 3, 4],
            'span' => [1, 2, 3, 4],
            'align' => ['left', 'center', 'right'],
            'direction' => [null, 'asc', 'desc'],
            'state' => ['default', 'current', 'disabled'],
            'width' => array_map(static fn (Width $width): string => $width->value, Width::cases()),
            'kind' => ['label', 'legend', 'check'],
        ];
        foreach (['icon_only', 'inset', 'menu', 'has_title', 'vertical', 'compact', 'active', 'current', 'clickable', 'pretty', 'card', 'required', 'nowrap', 'invalid'] as $flag) {
            $values[$flag] = [false, true];
        }

        $file = Theme::baseTemplatesDir().'/components/_theme.html.twig';
        $twig = $this->twig();
        $module = $twig->parse($twig->tokenize(new Source((string) file_get_contents($file), 'components/_theme.html.twig', $file)));
        $calls = [];
        foreach ($module->getNode('macros') as $macro) {
            self::assertInstanceOf(MacroNode::class, $macro);
            $definition = $macro->getNode('arguments');
            self::assertInstanceOf(ArrayExpression::class, $definition);
            $combinations = [[]];
            foreach ($definition->getKeyValuePairs() as $pair) {
                self::assertIsArray($pair);
                $key = $pair['key'] ?? null;
                self::assertInstanceOf(Node::class, $key);
                $name = self::nodeName($key);
                if (str_starts_with($name, self::RESERVED_NAME_PREFIX)) {
                    $name = substr($name, \strlen(self::RESERVED_NAME_PREFIX));
                }
                self::assertArrayHasKey($name, $values, \sprintf('Add the values of the argument "%s" of the macro "%s" to %s.', $name, self::nodeName($macro), __METHOD__));
                $next = [];
                foreach ($combinations as $combination) {
                    foreach ($values[$name] as $value) {
                        $next[] = [...$combination, null === $value ? 'null' : (\is_bool($value) ? ($value ? 'true' : 'false') : (\is_int($value) ? (string) $value : "'".$value."'"))];
                    }
                }
                $combinations = $next;
            }
            foreach ($combinations as $arguments) {
                $calls[] = self::nodeName($macro).'('.implode(', ', $arguments).')';
            }
        }
        self::assertGreaterThan(100, \count($calls));

        return $calls;
    }

    /**
     * Classes of a macro output: a class string, or markup (the class attributes of its elements).
     *
     * @return list<string>
     */
    private function classesOf(string $output): array
    {
        $output = trim($output);
        if (str_contains($output, '<')) {
            preg_match_all('/\sclass="([^"]*)"/', $output, $matches);
            $output = implode(' ', $matches[1]);
        }

        return preg_split('/\s+/', html_entity_decode($output), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * The class name as Tailwind writes it in a selector: every character but [A-Za-z0-9_-] escaped.
     */
    private static function cssEscape(string $class): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_-]/', '\\\\$0', $class);
    }
}
