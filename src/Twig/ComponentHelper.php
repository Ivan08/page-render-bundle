<?php

declare(strict_types=1);

namespace PageRender\Twig;

use PageRender\Exception\LogicException;
use PageRender\Theme\Theme;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * Helpers of the component templates (icons, action links and forms). Static: they need no services, so the
 * functions also work in a Twig environment that only registers PageRenderExtension.
 */
final class ComponentHelper
{
    /**
     * Icons: one template per icon, built-in ones in templates/icons/ (one per case of PageRender\Action\Icon); a theme
     * overlay (themes/<theme>/templates/icons/) or the application (templates/bundles/PageRenderBundle/icons/) adds or
     * replaces single icons. See templates/components/icons.html.twig for the variables an icon template receives.
     */
    public const string ICON_TEMPLATE = '@PageRender/icons/%s.svg.twig';

    private const string ICON_NAMESPACE = 'PageRender';
    private const string ICON_DIR = 'icons';
    private const string ICON_SUFFIX = '.svg.twig';

    /** Same rule as Action::icon(), Tab::icon(), TabPanel::icon() and AlertBlock::icon(). */
    private const string ICON_NAME = '/^[a-z0-9][a-z0-9-]*$/';

    /** Targets that never open another browsing context. */
    private const array SAME_CONTEXT_TARGETS = ['_self', '_parent', '_top'];

    /**
     * Template of an icon ("@PageRender/icons/<name>.svg.twig"), or null when there is none.
     *
     * An unknown name renders nothing (callers such as action.html.twig then show the text label); in debug mode it
     * throws instead, listing the available icons and the override path, so a typo does not silently produce an empty
     * control.
     *
     * @throws LogicException in debug mode, when the name is not an icon
     */
    public static function iconTemplate(Environment $twig, mixed $name): ?string
    {
        $key = match (true) {
            $name instanceof \BackedEnum => (string) $name->value,
            \is_string($name) => $name,
            \is_int($name) => (string) $name,
            default => null,
        };
        if (null === $key || '' === $key) {
            return null;
        }

        $valid = 1 === preg_match(self::ICON_NAME, $key);
        if ($valid) {
            $template = \sprintf(self::ICON_TEMPLATE, $key);
            if ($twig->getLoader()->exists($template)) {
                return $template;
            }
        }

        if (!$twig->isDebug()) {
            return null;
        }

        $available = implode(', ', self::iconNames($twig));
        if (!$valid) {
            throw new LogicException(\sprintf('Invalid icon name "%s": use lowercase letters, digits and dashes. Available icons: %s.', $key, $available));
        }

        throw new LogicException(\sprintf('Unknown icon "%s": the template "%s" does not exist. Available icons: %s. To add an icon (or replace a built-in one), create "templates/bundles/PageRenderBundle/icons/%s.svg.twig": an <svg> element that starts with <svg{{ page_render_attrs(attrs) }} (see "@PageRender/components/icons.html.twig"). Unknown icons render nothing when Twig debug is off.', $key, \sprintf(self::ICON_TEMPLATE, $key), $available, $key));
    }

    /**
     * Names of the icons the Twig loader can find, sorted: the icon templates of every "@PageRender" directory of the
     * filesystem loaders (application override, theme overlay, base templates) and always the built-in icons.
     * Loaders that cannot list their templates (e.g. an ArrayLoader) add nothing.
     *
     * @return list<string>
     */
    public static function iconNames(Environment $twig): array
    {
        $dirs = [Theme::baseTemplatesDir().'/'.self::ICON_DIR];
        $loaders = [$twig->getLoader()];
        while (null !== $loader = array_shift($loaders)) {
            if ($loader instanceof ChainLoader) {
                array_push($loaders, ...$loader->getLoaders());
            } elseif ($loader instanceof FilesystemLoader) {
                foreach ($loader->getPaths(self::ICON_NAMESPACE) as $path) {
                    $dirs[] = $path.'/'.self::ICON_DIR;
                }
            }
        }

        $names = [];
        foreach ($dirs as $dir) {
            foreach (glob($dir.'/*'.self::ICON_SUFFIX) ?: [] as $file) {
                $name = substr(basename($file), 0, -\strlen(self::ICON_SUFFIX));
                if (1 === preg_match(self::ICON_NAME, $name)) {
                    $names[$name] = true;
                }
            }
        }
        $names = array_map(strval(...), array_keys($names));
        sort($names);

        return $names;
    }

    /**
     * Value of the rel attribute of a link (or a form, $noreferrer = false) with the given target, or null for none.
     *
     * A page opened in another window gets window.opener unless rel contains "noopener", and it can then navigate
     * this page (reverse tabnabbing). Browsers imply noopener only for "_blank", so "noopener" is added:
     * - for "_blank";
     * - for a named target ("preview") when the URL is absolute or protocol-relative, i.e. possibly cross-origin.
     *   Relative URLs keep the opener, so a named window stays reusable for same-origin pages.
     * "noreferrer" is added to links only: on a POST form it would also send "Origin: null", which breaks
     * same-origin (Origin based) CSRF checks.
     *
     * $rel (attr(['rel' => ...]) of the action) is kept; a rel containing "opener" disables the automatic tokens.
     */
    public static function linkRel(?string $target, ?string $url, mixed $rel = null, bool $noreferrer = true): ?string
    {
        $tokens = [];
        if (\is_string($rel) || $rel instanceof \Stringable) {
            foreach (preg_split('/[\t\n\f\r ]+/', strtolower((string) $rel), -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                $tokens[$token] = true;
            }
        }

        if (!isset($tokens['opener']) && self::opensUntrustedContext($target, $url)) {
            $tokens['noopener'] = true;
            if ($noreferrer) {
                $tokens['noreferrer'] = true;
            }
        }

        return [] === $tokens ? null : implode(' ', array_keys($tokens));
    }

    /**
     * True for URLs that carry their own scheme or host ("https://…", "mailto:…", "//host", "\\host"), as browsers parse
     * them: ASCII tab/newline anywhere and C0 controls or spaces around the URL are ignored, "\" counts as "/".
     */
    private static function isAbsoluteUrl(string $url): bool
    {
        $normalized = (string) preg_replace('/[\x00-\x20\x7F]+/', '', $url);

        return 1 === preg_match('~^(?:[a-z][a-z0-9+.\-]*:|[/\\\\]{2})~i', $normalized);
    }

    private static function opensUntrustedContext(?string $target, ?string $url): bool
    {
        $target = strtolower(trim((string) $target));
        if ('' === $target || \in_array($target, self::SAME_CONTEXT_TARGETS, true)) {
            return false;
        }

        return '_blank' === $target || (null !== $url && self::isAbsoluteUrl($url));
    }
}
