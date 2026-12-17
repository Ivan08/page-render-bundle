<?php

declare(strict_types=1);

namespace PageRender\Action;

/**
 * Built-in icons: one template per case, templates/icons/<value>.svg.twig (Heroicons v2 outline, MIT); a theme overlay
 * may draw them in its own style (themes/<theme>/templates/icons/). Custom icons: pass a string name and add
 * templates/bundles/PageRenderBundle/icons/<name>.svg.twig in the application (the same path replaces a built-in icon).
 * The icon template contract is described in templates/components/icons.html.twig.
 */
enum Icon: string
{
    /** Rule for icon names given as strings (Action::icon(), Tab::icon(), TabPanel::icon(), AlertBlock::icon(), templates). */
    public const string NAME_PATTERN = '/^[a-z0-9][a-z0-9-]*$/D';

    case Plus = 'plus';
    case Edit = 'edit';
    case Eye = 'eye';
    case Trash = 'trash';
    case ArrowLeft = 'arrow-left';
    case ArrowRight = 'arrow-right';
    case Search = 'search';
    case Filter = 'filter';
    case Download = 'download';
    case Upload = 'upload';
    case Copy = 'copy';
    case Check = 'check';
    case Close = 'close';
    case ChevronDown = 'chevron-down';
    case ChevronUp = 'chevron-up';
    case ChevronLeft = 'chevron-left';
    case ChevronRight = 'chevron-right';
    case ChartBar = 'chart-bar';
    case ExternalLink = 'external-link';
    case Refresh = 'refresh';
    case Settings = 'settings';
    case Sort = 'sort';
    case SortAsc = 'sort-asc';
    case SortDesc = 'sort-desc';
    case Link = 'link';
    case Calendar = 'calendar';
    case Dots = 'dots';
    case Info = 'info';
    case Warning = 'warning';
    case Lock = 'lock';
    case User = 'user';
}
