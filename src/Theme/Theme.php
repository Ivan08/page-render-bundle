<?php

declare(strict_types=1);

namespace PageRender\Theme;

/**
 * Built-in visual themes ("page_render.theme.name").
 *
 * A theme is a template overlay plus a stylesheet:
 *  - templates: "@PageRender/<name>" resolves to the application override (templates/bundles/PageRenderBundle/<name>),
 *    then to the theme overlay (themes/<theme>/templates/<name>), then to the base template (templates/<name>).
 *    The base templates are the structure shared by all themes; their class strings come from the macros of
 *    "@PageRender/components/_theme.html.twig", which every theme provides. The base macros are the plain Tailwind theme.
 *  - stylesheet: a prebuilt CSS file public/themes/<theme>.css (served as bundles/pagerender/themes/<theme>.css),
 *    compiled with Tailwind CSS v4 from themes/<theme>/build.css. Applications with their own Tailwind build import
 *    themes/<theme>/theme.css instead and switch the prebuilt file off ("page_render.theme.stylesheet: false").
 */
enum Theme: string
{
    /** Rose UI (https://github.com/Ivan08/rose-ui, MIT): the default. Styles "petal" and "rail", light and dark. */
    case Rose = 'rose';

    /** TailAdmin v2 design tokens on Tailwind CSS v4. */
    case TailAdmin = 'tailadmin';

    /** Tailwind CSS v4 with its stock palette and no custom tokens. */
    case Tailwind = 'tailwind';

    /** Public path of the bundle assets after assets:install. */
    public const string PUBLIC_PREFIX = 'bundles/pagerender/';

    /** Bundle root directory (contains templates/, themes/, public/). */
    public static function bundleDir(): string
    {
        return \dirname(__DIR__, 2);
    }

    /** Base templates, shared by every theme ("@!PageRender" in Twig). */
    public static function baseTemplatesDir(): string
    {
        return self::bundleDir().'/templates';
    }

    /** Template overlay of the theme, or null when the theme only uses the base templates. */
    public function templatesDir(): ?string
    {
        $dir = self::bundleDir().'/themes/'.$this->value.'/templates';

        return is_dir($dir) ? $dir : null;
    }

    /**
     * Template directories in lookup order (overlay first), without the application override directory.
     *
     * @return non-empty-list<string>
     */
    public function templateDirs(): array
    {
        $overlay = $this->templatesDir();

        return null === $overlay ? [self::baseTemplatesDir()] : [$overlay, self::baseTemplatesDir()];
    }

    /** Public path of the prebuilt theme stylesheet, for asset(). */
    public function stylesheetPath(): string
    {
        return self::PUBLIC_PREFIX.'themes/'.$this->value.'.css';
    }

    /** Public path of the web fonts stylesheet of the theme, or null when the theme uses system fonts. */
    public function fontsStylesheetPath(): ?string
    {
        return self::Rose === $this ? self::PUBLIC_PREFIX.'themes/rose-fonts.css' : null;
    }

    /** Whether the theme has the "petal" and "rail" styles (html data-style). */
    public function hasStyles(): bool
    {
        return self::Rose === $this;
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_map(static fn (self $theme): string => $theme->value, self::cases());
    }
}
