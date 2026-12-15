<?php

declare(strict_types=1);

namespace PageRender\Twig;

use PageRender\Action\Icon;
use PageRender\Exception\LogicException;
use Twig\Environment;

/**
 * Helpers of the component templates (icons, action links and forms). Static: they need no services, so the
 * functions also work in a Twig environment that only registers PageRenderExtension.
 */
final class ComponentHelper
{
    /** Application icons: templates/bundles/PageRenderBundle/icons/<name>.svg.twig (receives "class"). */
    public const string ICON_TEMPLATE = '@PageRender/icons/%s.svg.twig';

    /** Same rule as Action::icon(), Tab::icon(), TabPanel::icon() and AlertBlock::icon(). */
    private const string ICON_NAME = '/^[a-z0-9][a-z0-9-]*$/';

    /** Targets that never open another browsing context. */
    private const array SAME_CONTEXT_TARGETS = ['_self', '_parent', '_top'];

    /**
     * Template of an application icon ("@PageRender/icons/<name>.svg.twig"), or null when there is none.
     *
     * icons.html.twig checks the built-in icons first and calls this only for other names. An unknown name renders
     * nothing (callers such as action.html.twig then show the text label); in debug mode it throws instead, listing
     * the built-in icons and the override path, so a typo does not silently produce an empty control.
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

        $builtIn = implode(', ', array_map(static fn (Icon $icon): string => $icon->value, Icon::cases()));
        if (!$valid) {
            throw new LogicException(\sprintf('Invalid icon name "%s": use lowercase letters, digits and dashes. Built-in icons: %s.', $key, $builtIn));
        }

        throw new LogicException(\sprintf('Unknown icon "%s": it is not a built-in icon and the template "%s" does not exist. Built-in icons: %s. To add an application icon, create "templates/bundles/PageRenderBundle/icons/%s.svg.twig" (an <svg> that uses the "class" variable). Unknown icons render nothing when Twig debug is off.', $key, \sprintf(self::ICON_TEMPLATE, $key), $builtIn, $key));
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
