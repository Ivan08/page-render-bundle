<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Tests\KernelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Accessibility of the class strings of @PageRender/components/_theme.html.twig of a theme built from Tailwind utilities
 * (the subclass pins the theme): opaque keyboard focus indicators, WCAG AA text contrast computed from the palette of
 * the theme (ColorPalette), dark mode and forced colors.
 *
 * @phpstan-type Roles array{
 *     focus: string,
 *     focus_dark: string,
 *     invalid_focus: string,
 *     invalid_focus_dark: string,
 *     error_text: string,
 *     error_text_dark: string,
 *     light_surfaces: list<string>,
 *     dark_surfaces: list<string>,
 *     dark_outline_surfaces: list<string>,
 *     light_text_surfaces: list<string>,
 *     dark_text_surfaces: list<string>,
 *     selected_vertical_tab: array{string, string},
 *     tab: array{string, string},
 *     danger_menu_item: string,
 *     danger_menu_item_backgrounds: list<string>,
 *     menu_item_focus_background: string,
 *     switch_dark_track: string,
 *     switch_dark_checked: string,
 *     danger_row_action_hover: string,
 * }
 */
abstract class ThemeMacrosTestCase extends KernelTestCase
{
    protected const string THEME = '@PageRender/components/_theme.html.twig';

    /** A colour class: "text-red-700", "bg-white/[0.03]" (not a font size "text-xs" or a TailAdmin "text-theme-sm"). */
    protected const string COLOR = '((?:[a-z]+(?:-[a-z]+)*-\d+|white|black)(?:/(?:\d+|\[\d*\.\d+\]))?)';

    private ?ColorPalette $palette = null;

    /**
     * The colours of the theme ("brand-500" or "indigo-600" => sRGB).
     */
    abstract protected function loadPalette(): ColorPalette;

    /**
     * Colour roles of the theme checked below (colour names without the utility prefix).
     *
     * @return Roles
     */
    abstract protected function roles(): array;

    /**
     * Interactive macros whose keyboard focus is an outline drawn on focus-visible.
     *
     * @return iterable<string, array{string}>
     */
    public static function focusableMacros(): iterable
    {
        foreach ([
            "button('primary')", "button('secondary', 'sm')", "button('danger', 'md', true)",
            "row_action()", "row_action('danger', false)", "menu_item()", "menu_item('danger')",
            'link()', 'checkbox()', 'tab()', 'vertical_tab()',
            'details_tab_panel()', 'details_dismiss()',
            'page_skip_link()', 'page_breadcrumbs_link()', 'page_dismiss()',
            'table_row_link()', 'table_sort_link(true)', 'table_sort_link(false)',
            "table_pagination_item('default')", "table_pagination_item('current')",
            'form_radio()', 'form_file()', 'form_file(true)', 'form_range()', 'form_color()', 'form_check_all_button()',
            'form_tab_panel()', 'form_filter_summary()', 'focus_ring()', 'focus_ring(true)', 'formatter_json()', 'formatter_json(true)',
        ] as $call) {
            yield $call => [$call];
        }
    }

    #[DataProvider('focusableMacros')]
    public function testFocusIsAnOpaqueOutline(string $call): void
    {
        $classes = $this->classes($call);
        $roles = $this->roles();

        self::assertContains('focus-visible:outline-2', $classes);
        // Tailwind v4 "focus:outline-hidden" sets --tw-outline-style: none; "outline-2" alone would stay invisible.
        self::assertContains('focus-visible:outline-solid', $classes);
        self::assertContains('focus-visible:outline-'.$roles['focus'], $classes);
        self::assertContains('dark:focus-visible:outline-'.$roles['focus_dark'], $classes);
        self::assertTrue(\in_array('focus-visible:outline-offset-2', $classes, true) || \in_array('focus-visible:-outline-offset-2', $classes, true));
        $this->assertNoTranslucentRing($classes);
        if (\in_array('opacity-70', $classes, true)) {
            self::assertContains('focus-visible:opacity-100', $classes, 'A translucent control must become opaque on focus, or its outline fades with it.');
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function peerFocusMacros(): iterable
    {
        yield 'choice button' => ['form_choice_button()'];
        yield 'switch track' => ['form_switch_track()'];
    }

    #[DataProvider('peerFocusMacros')]
    public function testCustomControlsShowAnOpaqueOutlineWhenTheirInputIsFocused(string $call): void
    {
        $classes = $this->classes($call);
        $roles = $this->roles();

        foreach (['peer-focus-visible:outline-2', 'peer-focus-visible:outline-offset-2', 'peer-focus-visible:outline-solid', 'peer-focus-visible:outline-'.$roles['focus'], 'dark:peer-focus-visible:outline-'.$roles['focus_dark']] as $class) {
            self::assertContains($class, $classes);
        }
        $this->assertNoTranslucentRing($classes);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function inputs(): iterable
    {
        yield 'input' => ['input()', false];
        yield 'invalid input' => ['input(true)', true];
        yield 'code' => ['form_code()', false];
        yield 'invalid code' => ['form_code(true)', true];
        yield 'select' => ['form_select()', false];
        yield 'invalid select' => ['form_select(true)', true];
        yield 'textarea' => ['form_textarea()', false];
        yield 'invalid textarea' => ['form_textarea(true)', true];
        yield 'filter input' => ["input(false, 'filter')", false];
        yield 'invalid filter select' => ["form_select(true, 'filter')", true];
    }

    #[DataProvider('inputs')]
    public function testInputsGetAnOpaqueTwoPixelFocusBorder(string $call, bool $invalid): void
    {
        $classes = $this->classes($call);
        $roles = $this->roles();
        $light = $invalid ? $roles['invalid_focus'] : $roles['focus'];
        $dark = $invalid ? $roles['invalid_focus_dark'] : $roles['focus_dark'];

        self::assertContains('focus:ring-1', $classes);
        self::assertContains('focus:border-'.$light, $classes);
        self::assertContains('focus:ring-'.$light, $classes);
        self::assertContains('dark:focus:border-'.$dark, $classes, '"dark:border-*" would otherwise override the focus border in dark mode.');
        self::assertContains('dark:focus:ring-'.$dark, $classes);
        $this->assertNoTranslucentRing($classes);
        foreach ($roles['light_surfaces'] as $surface) {
            self::assertGreaterThanOrEqual(3.0, $this->contrast($light, $surface), $call.' focus border on '.$surface);
        }
        foreach ($roles['dark_surfaces'] as $surface) {
            self::assertGreaterThanOrEqual(3.0, $this->contrast($dark, $surface), $call.' dark focus border on '.$surface);
        }
    }

    public function testFocusOutlineColorsReachThreeToOne(): void
    {
        $roles = $this->roles();
        foreach ($roles['light_surfaces'] as $surface) {
            self::assertGreaterThanOrEqual(3.0, $this->contrast($roles['focus'], $surface), $roles['focus'].' outline on '.$surface);
        }
        foreach ([...$roles['dark_surfaces'], ...$roles['dark_outline_surfaces']] as $surface) {
            self::assertGreaterThanOrEqual(3.0, $this->contrast($roles['focus_dark'], $this->surface($surface)), $roles['focus_dark'].' outline on '.$surface);
        }
    }

    public function testNoMacroUsesTranslucentFocusRings(): void
    {
        $source = $this->twig()->getLoader()->getSourceContext(self::THEME)->getCode();

        self::assertDoesNotMatchRegularExpression('~ring-[a-z]+(?:-[a-z]+)*-\d+/\d+~', $source, 'A translucent ring is about 1.3:1 against the page: use the opaque outline.');
        self::assertStringNotContainsString('ring-3', $source);
    }

    public function testMenuItemFocusHasAnOutlineBesidesTheBackground(): void
    {
        $classes = $this->classes('menu_item()');

        self::assertContains('focus-visible:bg-'.$this->roles()['menu_item_focus_background'], $classes);
        self::assertContains('focus-visible:-outline-offset-2', $classes, 'Inset: the outline is not clipped by the menu.');
    }

    public function testErrorTextReachesAa(): void
    {
        $classes = $this->classes('error()');
        $roles = $this->roles();

        self::assertContains('text-'.$roles['error_text'], $classes);
        self::assertContains('dark:text-'.$roles['error_text_dark'], $classes);
        foreach ($roles['light_text_surfaces'] as $surface) {
            self::assertGreaterThanOrEqual(4.5, $this->contrast($roles['error_text'], $surface), 'error text on '.$surface);
        }
        foreach ($roles['dark_text_surfaces'] as $surface) {
            self::assertGreaterThanOrEqual(4.5, $this->contrast($roles['error_text_dark'], $surface), 'dark error text on '.$surface);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badgeVariants(): iterable
    {
        foreach (['primary', 'secondary', 'success', 'danger', 'warning', 'info'] as $variant) {
            yield $variant => [$variant];
        }
    }

    #[DataProvider('badgeVariants')]
    public function testBadgeTextReachesAaInLightAndDarkMode(string $variant): void
    {
        $classes = $this->classes("badge('".$variant."')");

        $background = $this->single($classes, '~^bg-'.self::COLOR.'$~');
        $text = $this->single($classes, '~^text-'.self::COLOR.'$~');
        foreach ($this->roles()['light_text_surfaces'] as $surface) {
            $behind = $this->palette()->composite($background, $surface);
            self::assertGreaterThanOrEqual(4.5, $this->contrast($text, $behind), \sprintf('Light %s badge: text-%s on bg-%s over %s (12px text needs 4.5:1).', $variant, $text, $background, $surface));
        }

        $darkBackground = $this->single($classes, '~^dark:bg-'.self::COLOR.'$~');
        $darkText = $this->single($classes, '~^dark:text-'.self::COLOR.'$~');
        foreach ($this->roles()['dark_text_surfaces'] as $surface) {
            $behind = $this->palette()->composite($darkBackground, $surface);
            self::assertGreaterThanOrEqual(4.5, $this->contrast($darkText, $behind), \sprintf('Dark %s badge: text-%s on bg-%s over %s.', $variant, $darkText, $darkBackground, $surface));
        }
    }

    public function testTabAndMenuTextsReachAaOnTheirStateBackgrounds(): void
    {
        $roles = $this->roles();

        [$text, $background] = $roles['selected_vertical_tab'];
        self::assertContains('aria-selected:text-'.$text, $this->classes('vertical_tab()'));
        self::assertContains('aria-selected:bg-'.$background, $this->classes('vertical_tab()'));
        self::assertGreaterThanOrEqual(4.5, $this->contrast($text, $background), 'Selected vertical tab.');

        [$text, $background] = $roles['tab'];
        self::assertContains('text-'.$text, $this->classes('tab()'));
        self::assertContains('bg-'.$background, $this->classes('tab_list()'));
        self::assertGreaterThanOrEqual(4.5, $this->contrast($text, $background), 'Tab on the tab list background.');

        self::assertContains('text-'.$roles['danger_menu_item'], $this->classes("menu_item('danger')"));
        foreach ($roles['danger_menu_item_backgrounds'] as $background) {
            self::assertGreaterThanOrEqual(4.5, $this->contrast($roles['danger_menu_item'], $background), 'Hovered or focused danger menu item on '.$background.'.');
        }
    }

    public function testCheckedSwitchIsColoredInDarkMode(): void
    {
        $classes = $this->classes('form_switch_track()');
        $roles = $this->roles();

        // "dark:bg-*" comes after "peer-checked:bg-*" with the same specificity: it needs its own checked variant.
        self::assertContains('dark:bg-'.$roles['switch_dark_track'], $classes);
        self::assertContains('dark:peer-checked:bg-'.$roles['switch_dark_checked'], $classes);
    }

    public function testSwitchIsDrawnWithSystemColorsInForcedColorsMode(): void
    {
        $classes = $this->classes('form_switch_track()');

        foreach ([
            'forced-colors:forced-color-adjust-none', // otherwise the track and the knob are both forced to Canvas
            'forced-colors:bg-[Canvas]!',
            'forced-colors:outline-1', 'forced-colors:outline-solid', 'forced-colors:outline-[CanvasText]',
            'forced-colors:after:bg-[CanvasText]',
            'forced-colors:peer-checked:bg-[Highlight]!', 'forced-colors:peer-checked:after:bg-[HighlightText]',
            'forced-colors:peer-focus-visible:outline-2', 'forced-colors:peer-focus-visible:outline-[Highlight]!',
        ] as $class) {
            self::assertContains($class, $classes);
        }
    }

    public function testCheckedChoiceButtonUsesHighlightInForcedColorsMode(): void
    {
        $classes = $this->classes('form_choice_button()');

        foreach ([
            'forced-colors:peer-checked:forced-color-adjust-none',
            'forced-colors:peer-checked:bg-[Highlight]!', 'forced-colors:peer-checked:text-[HighlightText]!',
            'forced-colors:peer-checked:border-[Highlight]!', 'forced-colors:peer-focus-visible:outline-[Highlight]!',
        ] as $class) {
            self::assertContains($class, $classes);
        }
    }

    public function testRowActionHasATextVariant(): void
    {
        $icon = $this->classes("row_action('danger')");
        $text = $this->classes("row_action('danger', false)");

        self::assertContains('size-8', $icon);
        self::assertNotContains('size-8', $text, 'A text label does not fit in the 32px square.');
        self::assertContains('h-8', $text);
        self::assertContains('px-2.5', $text);
        self::assertContains('hover:text-'.$this->roles()['danger_row_action_hover'], $text);
    }

    protected function palette(): ColorPalette
    {
        return $this->palette ??= $this->loadPalette();
    }

    /**
     * WCAG 2 contrast ratio of two colours of the palette (see ColorPalette).
     */
    protected function contrast(string $foreground, string $background): float
    {
        return $this->palette()->contrast($foreground, $background);
    }

    /**
     * "#rrggbb" of a surface: a colour, or "<translucent colour> on <surface>" ("white/5 on gray-900").
     */
    protected function surface(string $surface): string
    {
        $layers = explode(' on ', $surface);
        $color = $this->palette()->hex(array_pop($layers));
        while ([] !== $layers) {
            $color = $this->palette()->composite(array_pop($layers), $color);
        }

        return $color;
    }

    /**
     * @param list<string> $classes
     */
    protected function single(array $classes, string $pattern): string
    {
        $found = [];
        foreach ($classes as $class) {
            if (1 === preg_match($pattern, $class, $match)) {
                $found[] = $match[1];
            }
        }
        self::assertCount(1, $found, 'Exactly one class matches '.$pattern);

        return $found[0];
    }

    /**
     * @param list<string> $classes
     */
    protected function assertNoTranslucentRing(array $classes): void
    {
        foreach ($classes as $class) {
            self::assertDoesNotMatchRegularExpression('~ring-[a-z]+(?:-[a-z]+)*-\d+/\d+$~', $class);
            self::assertStringNotContainsString('ring-3', $class);
        }
    }

    /**
     * @return list<string>
     */
    protected function classes(string $call): array
    {
        $html = $this->renderString("{% import '".self::THEME."' as theme %}{{ theme.".$call.' }}');

        return preg_split('/\s+/', html_entity_decode(trim($html)), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
