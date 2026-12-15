<?php

declare(strict_types=1);

namespace PageRender\Action;

/**
 * Built-in icons (Heroicons outline, MIT). SVGs live in templates/components/icons.html.twig.
 * Custom icons: pass a string name and add templates/bundles/PageRenderBundle/icons/<name>.svg.twig in the application.
 */
enum Icon: string
{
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
