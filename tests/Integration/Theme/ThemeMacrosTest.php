<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Tests\KernelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Accessibility of the class strings of @PageRender/components/_theme.html.twig: opaque keyboard focus indicators,
 * WCAG AA text contrast (computed from the TailAdmin tokens of assets/tailadmin-theme.css), dark mode and forced colors.
 */
final class ThemeMacrosTest extends KernelTestCase
{
    private const string THEME = '@PageRender/components/_theme.html.twig';

    /** Backgrounds a focus outline is drawn on: pages, cards, tab lists (light) and pages, menus, dark buttons (dark). */
    private const array LIGHT_SURFACES = ['white', 'gray-50', 'gray-100'];
    private const array DARK_SURFACES = ['gray-900', 'gray-dark', 'gray-800'];

    /** Backgrounds of error texts and badges: cards and pages; in dark mode also a card (white/[0.03]) over the page. */
    private const array LIGHT_TEXT_SURFACES = ['white', 'gray-50'];
    private const array DARK_TEXT_SURFACES = ['gray-900', 'gray-dark', '#171f2e'];

    /** @var array<string, string>|null */
    private static ?array $tokens = null;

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
            'form_tab_panel()', 'form_filter_summary()', 'focus_ring()', 'focus_ring(true)',
        ] as $call) {
            yield $call => [$call];
        }
    }

    #[DataProvider('focusableMacros')]
    public function testFocusIsAnOpaqueOutline(string $call): void
    {
        $classes = $this->classes($call);

        self::assertContains('focus-visible:outline-2', $classes);
        // Tailwind v4 "focus:outline-hidden" sets --tw-outline-style: none; "outline-2" alone would stay invisible.
        self::assertContains('focus-visible:outline-solid', $classes);
        self::assertContains('focus-visible:outline-brand-500', $classes);
        self::assertContains('dark:focus-visible:outline-brand-400', $classes);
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

        foreach (['peer-focus-visible:outline-2', 'peer-focus-visible:outline-offset-2', 'peer-focus-visible:outline-solid', 'peer-focus-visible:outline-brand-500', 'dark:peer-focus-visible:outline-brand-400'] as $class) {
            self::assertContains($class, $classes);
        }
        $this->assertNoTranslucentRing($classes);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function inputs(): iterable
    {
        yield 'input' => ['input()', 'brand'];
        yield 'invalid input' => ['input(true)', 'error'];
        yield 'code' => ['form_code()', 'brand'];
        yield 'invalid code' => ['form_code(true)', 'error'];
    }

    #[DataProvider('inputs')]
    public function testInputsGetAnOpaqueTwoPixelFocusBorder(string $call, string $color): void
    {
        $classes = $this->classes($call);
        $light = 'brand' === $color ? 'brand-500' : 'error-500';
        $dark = 'brand' === $color ? 'brand-400' : 'error-400';

        self::assertContains('focus:ring-1', $classes);
        self::assertContains('focus:border-'.$light, $classes);
        self::assertContains('focus:ring-'.$light, $classes);
        self::assertContains('dark:focus:border-'.$dark, $classes, '"dark:border-*" would otherwise override the focus border in dark mode.');
        self::assertContains('dark:focus:ring-'.$dark, $classes);
        $this->assertNoTranslucentRing($classes);
        foreach (self::LIGHT_SURFACES as $surface) {
            self::assertGreaterThanOrEqual(3.0, $this->contrast($light, $surface), $call.' focus border on '.$surface);
        }
        foreach (self::DARK_SURFACES as $surface) {
            self::assertGreaterThanOrEqual(3.0, $this->contrast($dark, $surface), $call.' dark focus border on '.$surface);
        }
    }

    public function testFocusOutlineColorsReachThreeToOne(): void
    {
        foreach (self::LIGHT_SURFACES as $surface) {
            self::assertGreaterThanOrEqual(3.0, $this->contrast('brand-500', $surface), 'brand-500 outline on '.$surface);
        }
        foreach ([...self::DARK_SURFACES, $this->composite('white/5', 'gray-dark')] as $surface) {
            self::assertGreaterThanOrEqual(3.0, $this->contrast('brand-400', $surface), 'brand-400 outline on '.$surface);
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

        self::assertContains('focus-visible:bg-gray-100', $classes);
        self::assertContains('focus-visible:-outline-offset-2', $classes, 'Inset: the outline is not clipped by the menu.');
    }

    public function testErrorTextReachesAa(): void
    {
        $classes = $this->classes('error()');

        self::assertContains('text-error-600', $classes);
        self::assertContains('dark:text-error-400', $classes);
        foreach (self::LIGHT_TEXT_SURFACES as $surface) {
            self::assertGreaterThanOrEqual(4.5, $this->contrast('error-600', $surface), 'error text on '.$surface);
        }
        foreach (self::DARK_TEXT_SURFACES as $surface) {
            self::assertGreaterThanOrEqual(4.5, $this->contrast('error-400', $surface), 'dark error text on '.$surface);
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

        $background = $this->single($classes, '~^bg-(.+)$~');
        $text = $this->single($classes, '~^text-(?!theme-)(.+)$~');
        self::assertGreaterThanOrEqual(4.5, $this->contrast($text, $background), \sprintf('Light %s badge: text-%s on bg-%s (12px text needs 4.5:1).', $variant, $text, $background));

        $darkBackground = $this->single($classes, '~^dark:bg-(.+)$~');
        $darkText = $this->single($classes, '~^dark:text-(.+)$~');
        foreach (self::DARK_TEXT_SURFACES as $surface) {
            $behind = $this->composite($darkBackground, $surface);
            self::assertGreaterThanOrEqual(4.5, $this->contrast($this->composite($darkText, $behind), $behind), \sprintf('Dark %s badge: text-%s on bg-%s over %s.', $variant, $darkText, $darkBackground, $surface));
        }
    }

    public function testTabAndMenuTextsReachAaOnTheirStateBackgrounds(): void
    {
        self::assertContains('aria-selected:text-brand-600', $this->classes('vertical_tab()'));
        self::assertGreaterThanOrEqual(4.5, $this->contrast('brand-600', 'brand-50'), 'Selected vertical tab.');

        self::assertContains('text-gray-600', $this->classes('tab()'));
        self::assertGreaterThanOrEqual(4.5, $this->contrast('gray-600', 'gray-100'), 'Tab on the tab list background.');

        self::assertContains('text-error-700', $this->classes("menu_item('danger')"));
        self::assertGreaterThanOrEqual(4.5, $this->contrast('error-700', 'error-50'), 'Hovered danger menu item.');
        self::assertGreaterThanOrEqual(4.5, $this->contrast('error-700', 'gray-100'), 'Focused danger menu item.');
    }

    public function testCheckedSwitchIsColoredInDarkMode(): void
    {
        $classes = $this->classes('form_switch_track()');

        // "dark:bg-gray-700" comes after "peer-checked:bg-brand-500" with the same specificity: it needs its own checked variant.
        self::assertContains('dark:bg-gray-700', $classes);
        self::assertContains('dark:peer-checked:bg-brand-500', $classes);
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
        self::assertContains('hover:text-error-600', $text);
    }

    /**
     * @param list<string> $classes
     */
    private function single(array $classes, string $pattern): string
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
    private function assertNoTranslucentRing(array $classes): void
    {
        foreach ($classes as $class) {
            self::assertDoesNotMatchRegularExpression('~ring-[a-z]+(?:-[a-z]+)*-\d+/\d+$~', $class);
            self::assertStringNotContainsString('ring-3', $class);
        }
    }

    /**
     * @return list<string>
     */
    private function classes(string $call): array
    {
        $html = $this->renderString("{% import '".self::THEME."' as theme %}{{ theme.".$call.' }}');

        return preg_split('/\s+/', html_entity_decode(trim($html)), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * WCAG 2 contrast ratio; colors are token names ("brand-500", "white/5") or "#rrggbb".
     */
    private function contrast(string $foreground, string $background): float
    {
        $a = $this->luminance($this->hex($foreground));
        $b = $this->luminance($this->hex($background));

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * "#rrggbb" of a token drawn over a surface ("success-500/15" over "gray-dark").
     */
    private function composite(string $color, string $surface): string
    {
        $alpha = 1.0;
        if (str_contains($color, '/')) {
            [$color, $percent] = explode('/', $color, 2);
            $alpha = (int) $percent / 100;
        }
        $front = $this->rgb($this->hex($color));
        $back = $this->rgb($this->hex($surface));

        return \sprintf('#%02x%02x%02x', ...array_map(static fn (int $f, int $b): int => (int) round($alpha * $f + (1 - $alpha) * $b), $front, $back));
    }

    private function hex(string $color): string
    {
        if (str_starts_with($color, '#')) {
            return $color;
        }
        if (str_contains($color, '/')) {
            return $this->composite($color, 'white');
        }
        self::$tokens ??= $this->tokens();
        self::assertArrayHasKey($color, self::$tokens, 'Unknown color token '.$color);

        return self::$tokens[$color];
    }

    /**
     * @return array<string, string>
     */
    private function tokens(): array
    {
        $css = (string) file_get_contents(\dirname(__DIR__, 3).'/themes/tailadmin/tokens.css');
        preg_match_all('/--color-([a-z0-9-]+):\s*(#[0-9a-f]{6})\s*;/i', $css, $matches, \PREG_SET_ORDER);
        $tokens = ['white' => '#ffffff', 'black' => '#000000'];
        foreach ($matches as $match) {
            $tokens[$match[1]] = strtolower($match[2]);
        }

        return $tokens;
    }

    /**
     * @return array{int, int, int}
     */
    private function rgb(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }

    private function luminance(string $hex): float
    {
        $channel = static function (int $value): float {
            $c = $value / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = $this->rgb($hex);

        return 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
    }
}
