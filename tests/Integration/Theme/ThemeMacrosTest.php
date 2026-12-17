<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;

/**
 * Accessibility of the macros of the theme "tailadmin" (themes/tailadmin/templates/components/_theme.html.twig),
 * contrast computed from the TailAdmin tokens of themes/tailadmin/tokens.css. The checks: ThemeMacrosTestCase.
 *
 * @phpstan-import-type Roles from ThemeMacrosTestCase
 */
#[PinnedTheme(Theme::TailAdmin)]
final class ThemeMacrosTest extends ThemeMacrosTestCase
{
    protected function loadPalette(): ColorPalette
    {
        return ColorPalette::tailAdmin();
    }

    /**
     * @return Roles
     */
    protected function roles(): array
    {
        return [
            'focus' => 'brand-500',
            'focus_dark' => 'brand-400',
            'invalid_focus' => 'error-500',
            'invalid_focus_dark' => 'error-400',
            'error_text' => 'error-600',
            'error_text_dark' => 'error-400',
            // Backgrounds a focus outline is drawn on: pages, cards, tab lists (light) and pages, menus, dark buttons (dark).
            'light_surfaces' => ['white', 'gray-50', 'gray-100'],
            'dark_surfaces' => ['gray-900', 'gray-dark', 'gray-800'],
            'dark_outline_surfaces' => ['white/5 on gray-dark'],
            // Backgrounds of error texts and badges: cards and pages; in dark mode also a card (white/[0.03]) over the page.
            'light_text_surfaces' => ['white', 'gray-50'],
            'dark_text_surfaces' => ['gray-900', 'gray-dark', '#171f2e'],
            'selected_vertical_tab' => ['brand-600', 'brand-50'],
            'tab' => ['gray-600', 'gray-100'],
            'danger_menu_item' => 'error-700',
            'danger_menu_item_backgrounds' => ['error-50', 'gray-100'],
            'menu_item_focus_background' => 'gray-100',
            'switch_dark_track' => 'gray-700',
            'switch_dark_checked' => 'brand-500',
            'danger_row_action_hover' => 'error-600',
        ];
    }
}
