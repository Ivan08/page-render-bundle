/*!
 * PageRender: behaviours of the bundle templates (tabs, dropdowns, confirmations, form collections,
 * check all/none, row links, dismissible alerts).
 *
 * Vanilla ES2020, no dependencies, CSP-friendly (no inline handlers, no eval). Everything is driven by data-pr-*
 * attributes with event delegation on document, so content added later (Turbo Drive, Turbo frames, fetch) works
 * without re-binding. Initialisation (tab state from location.hash) runs on DOMContentLoaded, turbo:load,
 * turbo:frame-load and turbo:render and is idempotent.
 *
 * Installed by "assets:install" as public/bundles/pagerender/page-render.js and added (deferred) to every page by the
 * bundle page template unless "page_render.script: false".
 *
 * No HTML string is ever parsed: collection prototypes are cloned from a <template> element, never read from an
 * attribute.
 *
 * Custom events (bubbling, on the affected element):
 *   pr:tab-change         on [data-pr-tabs]         detail: {tab, panel, id}
 *   pr:collection-add     on the new item           detail: {collection, index}
 *   pr:collection-remove  on [data-pr-collection]   detail: {collection}
 *
 * State attributes for theme CSS (the same in every theme):
 *   data-state="open|closed"  on [data-pr-dropdown]  (Rose UI shows .dropdown-menu only under .dropdown[data-state="open"])
 *
 * Elements of other scripts are left alone: role=tab/role=tablist outside the own tablists of a [data-pr-tabs] group
 * (Rose UI [data-rose-tabs], other libraries) are never switched or focused by the arrow keys.
 *
 * window.PageRender.init(root?) re-runs the initialisation for a subtree (not needed with Turbo).
 */
(function () {
    'use strict';

    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }
    if (window.PageRender && window.PageRender.loaded) {
        // The script was included twice: listeners are already bound to document.
        return;
    }

    /**
     * The tab state in location.hash: "#tab=orders,seo/meta". Entries are separated by commas, one per independent
     * top-level group; the segments of a nested path are separated by slashes. Every segment is URI-encoded.
     */
    var HASH_PREFIX = '#tab=';
    /**
     * A click inside one of these keeps its own behaviour instead of following the row link: controls, ARIA widgets
     * of any library (custom selects, menus) and whole dropdowns (also the padding of an open menu).
     */
    var INTERACTIVE = ['a', 'button', 'input', 'select', 'textarea', 'label', 'summary', 'dialog', '[contenteditable]',
        '[data-pr-no-row-link]', '[data-pr-dropdown]', '[data-rose-dropdown]'].concat(['button', 'link', 'checkbox', 'radio',
        'switch', 'tab', 'menu', 'menuitem', 'menuitemcheckbox', 'menuitemradio', 'listbox', 'option', 'combobox', 'slider',
        'spinbutton', 'textbox', 'searchbox', 'dialog'].map(function (role) {
        return '[role="' + role + '"]';
    })).join(', ');
    /**
     * Boundaries of a tab group: tabs inside a panel, a nested group or a Rose UI tab group ([data-rose-tabs]) are not
     * tabs of the enclosing [data-pr-tabs].
     */
    var TAB_SCOPE = '[data-pr-tabs], [data-pr-tab-panel], [data-rose-tabs]';

    /* ------------------------------------------------------------------ helpers */

    function closest(target, selector) {
        if (!target) {
            return null;
        }
        var element = target.nodeType === 1 ? target : target.parentElement;

        return element ? element.closest(selector) : null;
    }

    /** Elements matching selector inside container whose closest `scope` ancestor is container (nested groups excluded). */
    function own(container, selector, scope) {
        return Array.prototype.filter.call(container.querySelectorAll(selector), function (element) {
            return element.parentElement && element.parentElement.closest(scope) === container;
        });
    }

    function dispatch(element, name, detail) {
        element.dispatchEvent(new CustomEvent(name, {bubbles: true, cancelable: false, detail: detail}));
    }

    function focusFirstField(container) {
        var field = container.querySelector('input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [contenteditable="true"]');
        if (field && typeof field.focus === 'function') {
            field.focus();
        }
    }

    /* ------------------------------------------------------------------ tabs */

    function tabGroupOf(element) {
        return closest(element, '[data-pr-tabs]');
    }

    /** The role=tab elements of a tablist (not those of a tablist or a tab group nested in it). */
    function listTabs(list) {
        return own(list, '[role="tab"]', '[role="tablist"], ' + TAB_SCOPE);
    }

    /**
     * The tablists of a group: role=tablist elements of the group itself (not inside one of its panels, a nested group
     * or a Rose UI tab group) with at least one data-pr-tab tab. Tablists of other libraries are not the group's.
     */
    function tabListsOf(group) {
        return own(group, '[role="tablist"]', TAB_SCOPE).filter(function (list) {
            return listTabs(list).some(function (tab) {
                return tab.hasAttribute('data-pr-tab');
            });
        });
    }

    /** All role=tab elements of the tablists of a group (buttons and link tabs), in document order. */
    function tabsOf(group) {
        return tabListsOf(group).reduce(function (tabs, list) {
            return tabs.concat(listTabs(list));
        }, []);
    }

    /** Tabs that JS can activate: buttons with data-pr-tab (link tabs are plain links). */
    function isActivatable(tab) {
        return tab.hasAttribute('data-pr-tab') && !(tab.tagName === 'A' && tab.hasAttribute('href')) && !tab.disabled;
    }

    function panelsOf(group) {
        return own(group, '[data-pr-tab-panel]', '[data-pr-tabs]');
    }

    function panelFor(group, tab) {
        var id = tab.getAttribute('data-pr-tab');
        var controls = tab.getAttribute('aria-controls');
        var panels = panelsOf(group);
        for (var i = 0; i < panels.length; i++) {
            if (panels[i].getAttribute('data-pr-tab-panel') === id || (controls && panels[i].id === controls)) {
                return panels[i];
            }
        }

        return null;
    }

    function findTab(group, id) {
        var tabs = tabsOf(group);
        for (var i = 0; i < tabs.length; i++) {
            if (tabs[i].getAttribute('data-pr-tab') === id && isActivatable(tabs[i])) {
                return tabs[i];
            }
        }

        return null;
    }

    /** The activatable tab of `group` that controls `panel`. */
    function tabForPanel(group, panel) {
        var tabs = tabsOf(group);
        for (var i = 0; i < tabs.length; i++) {
            if (isActivatable(tabs[i]) && panelFor(group, tabs[i]) === panel) {
                return tabs[i];
            }
        }

        return null;
    }

    function hasTabErrors(group) {
        return tabsOf(group).some(function (tab) {
            return tab.hasAttribute('data-pr-tab-error');
        });
    }

    function isHashGroup(group) {
        return group.hasAttribute('data-pr-tabs-hash');
    }

    /** Tab panels around `node` (the node itself included when it is a panel), innermost first. */
    function ancestorPanels(node) {
        var panels = [];
        var panel = closest(node, '[data-pr-tab-panel]');
        while (panel) {
            var group = tabGroupOf(panel);
            if (!group) {
                break;
            }
            panels.push(panel);
            panel = closest(group.parentElement, '[data-pr-tab-panel]');
        }

        return panels;
    }

    /**
     * Tab ids of the panels of hash-synced groups around `node`, outermost first: the location of `node` in the
     * "#tab=outer/inner" path of one entry. Its length is the nesting depth of a hash group among hash groups.
     */
    function hashPath(node) {
        return ancestorPanels(node).filter(function (panel) {
            return isHashGroup(tabGroupOf(panel));
        }).map(function (panel) {
            var tab = tabForPanel(tabGroupOf(panel), panel);

            return tab ? tab.getAttribute('data-pr-tab') : panel.getAttribute('data-pr-tab-panel');
        }).reverse();
    }

    /** The outermost hash-synced group around `node` (the node itself is not counted), or null. */
    function topHashGroupOf(node) {
        var panels = ancestorPanels(node).filter(function (panel) {
            return isHashGroup(tabGroupOf(panel));
        });

        return panels.length > 0 ? tabGroupOf(panels[panels.length - 1]) : null;
    }

    function hashGroupsIn(root) {
        var groups = Array.prototype.slice.call(root.querySelectorAll('[data-pr-tabs][data-pr-tabs-hash]'));
        if (root.nodeType === 1 && root.matches('[data-pr-tabs][data-pr-tabs-hash]')) {
            groups.unshift(root);
        }

        return groups;
    }

    /** The independent hash-synced groups of the document (not nested in another hash group), in document order. */
    function topHashGroups() {
        return hashGroupsIn(document).filter(function (group) {
            return hashPath(group).length === 0;
        });
    }

    /** The hash of the entries (paths of tab ids): "#tab=orders,seo/meta", each segment URI-encoded. */
    function hashFor(entries) {
        return HASH_PREFIX + entries.map(function (path) {
            return path.map(encodeURIComponent).join('/');
        }).join(',');
    }

    /**
     * The entries of "#tab=orders,seo/meta" as paths of decoded tab ids, or null without a tab hash. An entry with
     * broken percent-coding is skipped, the others are kept.
     */
    function hashTabEntries() {
        var hash = window.location.hash || '';
        if (hash.indexOf(HASH_PREFIX) !== 0) {
            return null;
        }

        return hash.slice(HASH_PREFIX.length).split(',').reduce(function (entries, entry) {
            if (entry === '') {
                return entries;
            }
            try {
                entries.push(entry.split('/').map(decodeURIComponent));
            } catch (e) {
                // Malformed entry: ignored.
            }

            return entries;
        }, []);
    }

    /**
     * The top-level groups an entry names: those with a tab of the id of its first segment. A single-segment entry that
     * names no top-level tab is looked up in the nested hash groups, and then the groups are the top-level groups
     * around the found tabs (nested is true).
     */
    function entryGroups(path, tops) {
        var direct = tops.filter(function (top) {
            return findTab(top, path[0]) !== null;
        });
        if (direct.length > 0 || path.length !== 1) {
            return {groups: direct, nested: false};
        }

        return {
            groups: tops.filter(function (top) {
                return hashGroupsIn(top).some(function (group) {
                    return group !== top && findTab(group, path[0]) !== null;
                });
            }),
            nested: true,
        };
    }

    /**
     * The hash after `path` became the entry of the top-level group `top`: the entries of the other groups stay in
     * the order of the groups in the document, entries that name no group of the page are dropped.
     */
    function hashWith(top, path) {
        var tops = topHashGroups();
        var index = tops.indexOf(top);
        if (index === -1) {
            index = tops.length;
        }
        var slots = [];
        (hashTabEntries() || []).forEach(function (entry) {
            var owners = entryGroups(entry, tops).groups;
            if (owners.length > 0 && owners.indexOf(top) === -1) {
                slots[tops.indexOf(owners[0])] = entry;
            }
        });
        slots[index] = path;
        var entries = [];
        slots.forEach(function (entry) {
            entries.push(entry);
        });

        return hashFor(entries);
    }

    /** Activates the tabs of the hidden panels around `node`, outermost first (inner panels end up in visible parents). */
    function revealPanels(node) {
        ancestorPanels(node).reverse().forEach(function (panel) {
            if (!panel.hidden) {
                return;
            }
            var tab = tabForPanel(tabGroupOf(panel), panel);
            if (tab) {
                activateTab(tab, {focus: false, updateHash: false});
            }
        });
    }

    /**
     * Shows the panel of `tab` and hides the other panels of its group.
     * options: {focus: bool, updateHash: bool}
     */
    function activateTab(tab, options) {
        options = options || {};
        var group = tabGroupOf(tab);
        var tabs = group ? tabsOf(group) : [];
        if (!isActivatable(tab) || tabs.indexOf(tab) === -1) {
            return;
        }
        var id = tab.getAttribute('data-pr-tab');
        var panel = panelFor(group, tab);
        var changed = tab.getAttribute('aria-selected') !== 'true' || (panel !== null && panel.hidden);

        tabs.forEach(function (other) {
            var selected = other === tab;
            other.setAttribute('aria-selected', selected ? 'true' : 'false');
            other.setAttribute('tabindex', selected ? '0' : '-1');
        });
        if (panel !== null) {
            panelsOf(group).forEach(function (other) {
                other.hidden = other !== panel;
            });
        }

        if (options.focus) {
            tab.focus();
        }
        if (options.updateHash && isHashGroup(group) && window.history && window.history.replaceState) {
            // The whole path through the enclosing hash groups ("#tab=outer/inner") restores every level; the entries of
            // the other independent groups of the page stay ("#tab=orders,seo/meta").
            var url = window.location.pathname + window.location.search +
                hashWith(topHashGroupOf(group) || group, hashPath(group).concat([id]));
            // Keep history.state: Turbo stores its restoration data there.
            window.history.replaceState(window.history.state, '', url);
        }
        if (changed) {
            dispatch(group, 'pr:tab-change', {tab: tab, panel: panel, id: id});
        }
    }

    /**
     * Applies one entry of the hash ("outer/inner") to the hash-synced `groups`: every group of the top-level groups
     * that have the first segment takes the segment at its nesting depth among hash groups, unless the group has a tab
     * with errors (the server shows that one).
     * A single "#tab=id" that names no top-level tab is looked up in the nested hash groups, and the panels around
     * the found tab are activated too.
     */
    function applyHashEntry(path, groups) {
        var found = entryGroups(path, topHashGroups());
        if (found.groups.length === 0) {
            return;
        }
        groups.forEach(function (group) {
            var top = topHashGroupOf(group) || group;
            if (found.groups.indexOf(top) === -1) {
                return;
            }
            var depth = hashPath(group).length;
            if (found.nested) {
                if (depth === 0) {
                    return;
                }
                var blocked = hasTabErrors(group) || ancestorPanels(group).some(function (panel) {
                    return panel.hidden && hasTabErrors(tabGroupOf(panel));
                });
                var nestedTab = blocked ? null : findTab(group, path[0]);
                if (nestedTab) {
                    revealPanels(group);
                    activateTab(nestedTab, {focus: false, updateHash: false});
                }

                return;
            }
            if (depth >= path.length || hasTabErrors(group)) {
                return;
            }
            var tab = findTab(group, path[depth]);
            if (tab) {
                activateTab(tab, {focus: false, updateHash: false});
            }
        });
    }

    /**
     * Activates the tabs named in location.hash ("#tab=orders,seo/meta"): every entry is applied to its groups, in the
     * order of the entries (the later one wins when two entries name the same group).
     */
    function syncTabsWithHash(root) {
        var entries = hashTabEntries();
        if (entries === null) {
            return;
        }
        var groups = hashGroupsIn(root || document);
        entries.forEach(function (path) {
            applyHashEntry(path, groups);
        });
    }

    function onTabClick(event) {
        var tab = closest(event.target, '[role="tab"][data-pr-tab]');
        var group = tab ? tabGroupOf(tab) : null;
        if (!group || !isActivatable(tab) || tabsOf(group).indexOf(tab) === -1) {
            return;
        }
        event.preventDefault();
        activateTab(tab, {focus: true, updateHash: true});
    }

    function onTabKeydown(event) {
        var tab = closest(event.target, '[role="tab"]');
        var group = tab ? tabGroupOf(tab) : null;
        if (!group) {
            return;
        }
        // Only within the tablist of the group that owns the focused tab: tabs of nested groups, of tablists inside
        // the panels and of other libraries (Rose UI [data-rose-tabs]) are neither handled nor reached.
        var list = closest(tab, '[role="tablist"]');
        if (!list || tabListsOf(group).indexOf(list) === -1 || listTabs(list).indexOf(tab) === -1) {
            return;
        }
        var vertical = list.getAttribute('aria-orientation') === 'vertical';
        var prev = vertical ? 'ArrowUp' : 'ArrowLeft';
        var next = vertical ? 'ArrowDown' : 'ArrowRight';
        if ([prev, next, 'Home', 'End'].indexOf(event.key) === -1) {
            return;
        }
        var tabs = listTabs(list).filter(function (item) {
            return !item.disabled && !item.hidden;
        });
        var index = tabs.indexOf(tab);
        if (index === -1 || tabs.length === 0) {
            return;
        }
        var target;
        if (event.key === 'Home') {
            target = tabs[0];
        } else if (event.key === 'End') {
            target = tabs[tabs.length - 1];
        } else if (event.key === next) {
            target = tabs[(index + 1) % tabs.length];
        } else {
            target = tabs[(index - 1 + tabs.length) % tabs.length];
        }
        event.preventDefault();
        if (isActivatable(target)) {
            activateTab(target, {focus: true, updateHash: true});
        } else {
            // Link tabs are only focused: Enter follows the link.
            target.focus();
        }
    }

    /** Links inside panels of a hash-synced group keep the selected tab (e.g. pagination inside a tab). */
    function onPanelLinkClick(event) {
        if (event.type === 'click' && event.button !== 0) {
            return;
        }
        var link = closest(event.target, 'a[href]');
        if (!link || link.getAttribute('role') === 'tab' || link.hasAttribute('download')) {
            return;
        }
        // data-pr-hash-base keeps the original href, so the hash follows later tab changes.
        var base = link.getAttribute('data-pr-hash-base');
        if (base === null) {
            base = link.getAttribute('href') || '';
            if (base === '' || base.indexOf('#') !== -1) {
                return;
            }
        }
        if (link.origin !== window.location.origin) {
            return;
        }
        // The path through every enclosing hash group ("#tab=outer/inner"), so nested tabs survive the navigation,
        // and the entries of the other independent groups ("#tab=orders,seo/meta").
        var path = hashPath(link);
        var top = path.length > 0 ? topHashGroupOf(link) : null;
        if (top) {
            link.setAttribute('data-pr-hash-base', base);
            link.setAttribute('href', base + hashWith(top, path));
        }
    }

    /** HTML5 validation: a field in a hidden panel activates its panel (and all parent panels). */
    var invalidHandled = false;

    function onInvalid(event) {
        if (invalidHandled) {
            return;
        }
        // Only the first invalid field of a validation pass decides (the browser reports that one).
        invalidHandled = true;
        window.setTimeout(function () {
            invalidHandled = false;
        }, 0);

        revealPanels(event.target);
    }

    /* ------------------------------------------------------------------ dropdowns */

    var openDropdown = null;
    /** Viewport position of the toggle of the open menu when the menu was placed. */
    var openAnchor = null;

    function dropdownParts(dropdown) {
        var toggle = own(dropdown, '[data-pr-dropdown-toggle]', '[data-pr-dropdown]')[0] || null;
        var menu = null;
        var controls = toggle ? toggle.getAttribute('aria-controls') : null;
        if (controls) {
            menu = document.getElementById(controls);
        }
        if (!menu) {
            menu = own(dropdown, '[data-pr-dropdown-menu]', '[data-pr-dropdown]')[0] || null;
        }

        return {toggle: toggle, menu: menu};
    }

    function usableItem(item) {
        return !item.disabled && !item.hidden && item.getAttribute('aria-disabled') !== 'true';
    }

    /** Focusable items of a menu: [role=menuitem] (bundle markup), otherwise links and buttons. */
    function menuItems(menu) {
        var items = Array.prototype.filter.call(menu.querySelectorAll('[role="menuitem"]'), usableItem);

        return items.length > 0 ? items : Array.prototype.filter.call(menu.querySelectorAll('a[href], button'), usableItem);
    }

    /** Minimal distance between an open menu and the viewport edges, and between the menu and its toggle (px). */
    var MENU_MARGIN = 8;
    var MENU_GAP = 8;
    /** Inline styles set by positionMenu() and removed when the menu closes. */
    var MENU_STYLES = ['position', 'top', 'left', 'right', 'bottom', 'margin', 'max-width', 'max-height', 'overflow-y'];
    /** Inline styles (!important, through CSSOM) of the probe of fixedOrigin(): an empty, invisible, untransformed fixed box at (0, 0). */
    var PROBE_STYLES = {
        position: 'fixed', left: '0px', top: '0px', right: 'auto', bottom: 'auto', width: '0px', height: '0px', margin: '0px',
        display: 'block', visibility: 'hidden', transform: 'none', translate: 'none', scale: 'none', rotate: 'none',
    };

    /**
     * Where (0, 0) of a position: fixed element next to `menu` is in the viewport: the viewport origin, unless an
     * ancestor with a transform, a filter or containment is the containing block of fixed elements. Measured with a
     * probe inserted before the menu (same containing block) and removed at once, not with the menu itself: theme CSS
     * may animate the menu with a transform (Rose UI opens it with translateY(-4px) scale(.98)), which moves its box.
     *
     * Only the origin is measured (the probe has no size), so an ancestor that translates (transform/translate, filter,
     * contain) is handled. An ancestor that scales (transform: scale, scale) or zooms (CSS zoom, also on <body>) is NOT
     * supported: left/top are in its scaled coordinates while the anchor and the viewport are in viewport pixels, so
     * the menu is misplaced.
     */
    function fixedOrigin(menu) {
        var parent = menu.parentNode;
        if (!parent) {
            return {left: 0, top: 0};
        }
        var probe = document.createElement('span');
        Object.keys(PROBE_STYLES).forEach(function (property) {
            probe.style.setProperty(property, PROBE_STYLES[property], 'important');
        });
        probe.setAttribute('aria-hidden', 'true');
        parent.insertBefore(probe, menu);
        var box = probe.getBoundingClientRect();
        probe.remove();

        return {left: box.left, top: box.top};
    }

    /**
     * Places an open menu with position: fixed next to its toggle, so that overflow containers (table scrollers,
     * cards with overflow-hidden) do not clip it. The menu is right-aligned with the toggle (left-aligned in RTL),
     * aligned with the other edge when that does not fit, clamped into the viewport, and opens upwards when there is
     * more room above. The styles are set through CSSOM (allowed by CSP) and removed on close; the menu closes on
     * scroll and resize instead of following its toggle.
     *
     * Independent of the own transform of the menu: its size is the layout size (offsetWidth/offsetHeight) and the origin
     * comes from fixedOrigin(), so an opening animation of the theme (a scale or a translate) does not shift the menu.
     * A translating ancestor is handled by fixedOrigin(); a scaled or zoomed ancestor is not supported (see there).
     */
    function positionMenu(toggle, menu) {
        var style = menu.style;
        var viewWidth = document.documentElement.clientWidth || window.innerWidth;
        var viewHeight = document.documentElement.clientHeight || window.innerHeight;
        style.setProperty('position', 'fixed');
        style.setProperty('right', 'auto');
        style.setProperty('bottom', 'auto');
        style.setProperty('margin', '0');
        style.setProperty('left', '0px');
        style.setProperty('top', '0px');
        style.setProperty('max-width', Math.max(viewWidth - 2 * MENU_MARGIN, 0) + 'px');

        // Measured at (0, 0), so the whole width of the viewport is available: the layout size of the menu (not
        // getBoundingClientRect(), which a running transform animation scales), then where (0, 0) is in the viewport.
        var anchor = toggle.getBoundingClientRect();
        var width = menu.offsetWidth;
        var height = menu.offsetHeight;
        var origin = fixedOrigin(menu);

        var rtl = window.getComputedStyle(toggle).direction === 'rtl';
        var preferred = rtl ? anchor.left : anchor.right - width;
        var other = rtl ? anchor.right - width : anchor.left;
        var fits = function (x) {
            return x >= MENU_MARGIN && x + width <= viewWidth - MENU_MARGIN;
        };
        var left = fits(preferred) || !fits(other) ? preferred : other;
        left = Math.max(MENU_MARGIN, Math.min(left, viewWidth - MENU_MARGIN - width));

        var below = viewHeight - anchor.bottom - MENU_GAP - MENU_MARGIN;
        var above = anchor.top - MENU_GAP - MENU_MARGIN;
        var top;
        if (height <= below || below >= above) {
            if (height > below) {
                height = Math.max(below, 0);
                style.setProperty('max-height', height + 'px');
                style.setProperty('overflow-y', 'auto');
            }
            top = anchor.bottom + MENU_GAP;
        } else {
            if (height > above) {
                height = Math.max(above, 0);
                style.setProperty('max-height', height + 'px');
                style.setProperty('overflow-y', 'auto');
            }
            top = anchor.top - MENU_GAP - height;
        }
        // A toggle outside the viewport (focused, then scrolled away): keep the menu visible anyway.
        top = Math.max(MENU_MARGIN, Math.min(top, viewHeight - MENU_MARGIN - height));

        style.setProperty('left', (left - origin.left) + 'px');
        style.setProperty('top', (top - origin.top) + 'px');

        return anchor;
    }

    function resetMenuPosition(menu) {
        MENU_STYLES.forEach(function (property) {
            menu.style.removeProperty(property);
        });
    }

    function openMenu(dropdown) {
        if (openDropdown && openDropdown !== dropdown) {
            closeMenu(openDropdown, false);
        }
        var parts = dropdownParts(dropdown);
        if (!parts.toggle || !parts.menu) {
            return null;
        }
        // Fixed before it is shown: the menu never enlarges (or scrolls) the overflow container of its toggle.
        parts.menu.style.setProperty('position', 'fixed');
        // The open state for theme CSS before the menu is measured: Rose UI displays .dropdown-menu only under
        // .dropdown[data-state="open"], a menu still hidden by CSS would measure 0 x 0.
        dropdown.setAttribute('data-state', 'open');
        parts.menu.hidden = false;
        openAnchor = positionMenu(parts.toggle, parts.menu);
        parts.toggle.setAttribute('aria-expanded', 'true');
        openDropdown = dropdown;

        return parts;
    }

    function closeMenu(dropdown, returnFocus) {
        var parts = dropdownParts(dropdown);
        dropdown.setAttribute('data-state', 'closed');
        if (parts.menu) {
            parts.menu.hidden = true;
            resetMenuPosition(parts.menu);
        }
        if (parts.toggle) {
            parts.toggle.setAttribute('aria-expanded', 'false');
            if (returnFocus) {
                // The toggle may be scrolled out of view (closing on scroll): do not jump back to it.
                parts.toggle.focus({preventScroll: true});
            }
        }
        if (openDropdown === dropdown) {
            openDropdown = null;
            openAnchor = null;
        }
    }

    function currentOpenDropdown() {
        if (openDropdown && !openDropdown.isConnected) {
            openDropdown = null;
        }

        return openDropdown;
    }

    function onDropdownClick(event) {
        var current = currentOpenDropdown();
        var toggle = closest(event.target, '[data-pr-dropdown-toggle]');
        if (toggle) {
            var dropdown = closest(toggle, '[data-pr-dropdown]');
            if (dropdown) {
                event.preventDefault();
                if (toggle.getAttribute('aria-expanded') === 'true') {
                    closeMenu(dropdown, false);
                } else {
                    openMenu(dropdown);
                }

                return;
            }
        }
        if (!current) {
            return;
        }
        if (!current.contains(event.target)) {
            // Click outside: close without moving the focus away from what was clicked.
            closeMenu(current, false);

            return;
        }
        var parts = dropdownParts(current);
        if (parts.menu && parts.menu.contains(event.target) && closest(event.target, '[role="menuitem"], a[href], button')) {
            // An item was activated: close after the default action (navigation, form submission) has started.
            window.setTimeout(function () {
                if (currentOpenDropdown() === current) {
                    closeMenu(current, false);
                }
            }, 0);
        }
    }

    function onDropdownKeydown(event) {
        var toggle = closest(event.target, '[data-pr-dropdown-toggle]');
        if (toggle && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
            var dropdown = closest(toggle, '[data-pr-dropdown]');
            var parts = dropdown ? openMenu(dropdown) : null;
            if (parts) {
                event.preventDefault();
                var items = menuItems(parts.menu);
                if (items.length > 0) {
                    (event.key === 'ArrowUp' ? items[items.length - 1] : items[0]).focus();
                }
            }

            return;
        }

        var current = currentOpenDropdown();
        if (!current) {
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            closeMenu(current, true);

            return;
        }
        var menu = dropdownParts(current).menu;
        if (!menu || !menu.contains(event.target)) {
            return;
        }
        var list = menuItems(menu);
        if (list.length === 0) {
            return;
        }
        var index = list.indexOf(closest(event.target, '[role="menuitem"], a[href], button'));
        if (index === -1 && event.key === 'ArrowUp') {
            index = 0;
        }
        var target = null;
        if (event.key === 'ArrowDown') {
            target = list[(index + 1) % list.length];
        } else if (event.key === 'ArrowUp') {
            target = list[(index - 1 + list.length) % list.length];
        } else if (event.key === 'Home') {
            target = list[0];
        } else if (event.key === 'End') {
            target = list[list.length - 1];
        } else if (event.key === 'Tab') {
            closeMenu(current, false);
        }
        if (target) {
            event.preventDefault();
            target.focus();
        }
    }

    function onFocusIn(event) {
        var current = currentOpenDropdown();
        if (current && !current.contains(event.target)) {
            closeMenu(current, false);
        }
    }

    /**
     * Controls that take the focus on mousedown. Mousedown on anything else moves the focus to the nearest focusable
     * ancestor (the <main tabindex="-1"> of the bundle layout), which is outside the dropdown.
     */
    var FOCUSABLE = 'a[href], button, input, select, textarea, [tabindex], summary';

    /**
     * Mousedown on a part of the open menu that is not a control (padding, divider, label, the scrollbar of a tall menu)
     * must not move the focus out of the dropdown: onFocusIn() would close the menu before mouseup, so the scrollbar
     * could not be dragged and the click would land on the element under the menu (a row link). The default action
     * of mousedown (the focus change, text selection) is cancelled; clicks, scrolling and controls are not affected.
     */
    function onDropdownMouseDown(event) {
        var current = currentOpenDropdown();
        var menu = current ? dropdownParts(current).menu : null;
        if (!menu || !menu.contains(event.target)) {
            return;
        }
        var control = closest(event.target, FOCUSABLE);
        if (control && control !== menu && menu.contains(control)) {
            return;
        }
        event.preventDefault();
    }

    /**
     * The fixed menu does not follow its toggle: close it on resize, and on a scroll that moves the toggle (the page,
     * a table scroller). Scrolling the menu itself or an unrelated container keeps it open.
     */
    function onViewportChange(event) {
        var current = currentOpenDropdown();
        if (!current) {
            return;
        }
        var parts = dropdownParts(current);
        if (event.type === 'scroll') {
            if (parts.menu && event.target && event.target.nodeType === 1 && parts.menu.contains(event.target)) {
                return;
            }
            var rect = parts.toggle ? parts.toggle.getBoundingClientRect() : null;
            if (rect && openAnchor && Math.abs(rect.left - openAnchor.left) < 1 && Math.abs(rect.top - openAnchor.top) < 1) {
                return;
            }
        }
        // Keep keyboard users on the toggle when the focused item disappears.
        closeMenu(current, !!parts.menu && parts.menu.contains(document.activeElement));
    }

    /* ------------------------------------------------------------------ confirmations */

    function confirmText(element) {
        var text = element.getAttribute('data-pr-confirm');

        return text && text.trim() !== '' ? text : 'Are you sure?';
    }

    function onConfirmSubmit(event) {
        var form = event.target;
        if (!form || form.tagName !== 'FORM') {
            return;
        }
        // The submit event is dispatched on the form, also when the submitter is a <button form="id"> outside of it.
        var submitter = event.submitter || null;
        var source = submitter && submitter.hasAttribute('data-pr-confirm') ? submitter : (form.hasAttribute('data-pr-confirm') ? form : null);
        if (!source) {
            return;
        }
        if (!window.confirm(confirmText(source))) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }

    function onConfirmClick(event) {
        var link = closest(event.target, 'a[data-pr-confirm]');
        if (!link) {
            return;
        }
        if (!window.confirm(confirmText(link))) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }

    /**
     * Turbo 8 prefetches links on hover: a link that needs a confirmation must not be requested before the user
     * confirms (Turbo dispatches the cancelable turbo:before-prefetch on the link). The bundle templates also render
     * data-turbo-prefetch="false" on such links, this covers application markup and pages without that attribute.
     */
    function onBeforePrefetch(event) {
        if (closest(event.target, 'a[data-pr-confirm]')) {
            event.preventDefault();
        }
    }

    /* ------------------------------------------------------------------ form collections */

    function collectionItemsContainer(collection) {
        return own(collection, '[data-pr-collection-items]', '[data-pr-collection]')[0] || collection;
    }

    function collectionItems(collection) {
        return own(collection, '[data-pr-collection-item]', '[data-pr-collection]');
    }

    function updateCollectionEmpty(collection) {
        var empty = own(collection, '[data-pr-collection-empty]', '[data-pr-collection]');
        var count = collectionItems(collection).length;
        empty.forEach(function (element) {
            element.hidden = count > 0;
        });
    }

    /** The prototype of a collection: a <template data-pr-collection-prototype> that is a direct child of it. */
    function collectionPrototype(collection) {
        var children = collection.children;
        for (var i = 0; i < children.length; i++) {
            if (children[i].tagName === 'TEMPLATE' && children[i].hasAttribute('data-pr-collection-prototype')) {
                return children[i];
            }
        }

        return null;
    }

    /**
     * Replaces the prototype name in attribute values and text nodes of `root`, also inside nested <template>
     * contents (the prototypes of nested collections carry the outer name too). Symfony labels a prototype
     * "{name}label__" unless entry_options sets a label: it becomes the index, like the labels of existing items.
     * Works on nodes only: no HTML string is ever parsed.
     */
    function replacePrototypeName(root, name, index) {
        var label = name + 'label__';
        var replace = function (value) {
            return value.split(label).join(index).split(name).join(index);
        };
        var walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT);
        var templates = [];
        var node;
        while ((node = walker.nextNode())) {
            if (node.nodeType === 3) {
                if (node.nodeValue.indexOf(name) !== -1) {
                    node.nodeValue = replace(node.nodeValue);
                }
                continue;
            }
            for (var i = 0; i < node.attributes.length; i++) {
                var attribute = node.attributes[i];
                if (attribute.value.indexOf(name) !== -1) {
                    attribute.value = replace(attribute.value);
                }
            }
            if (node.tagName === 'TEMPLATE' && node.content) {
                templates.push(node.content);
            }
        }
        templates.forEach(function (content) {
            replacePrototypeName(content, name, index);
        });
    }

    /** JSON data blocks are kept; every other <script> of a prototype is dropped, it would run when inserted. */
    function removePrototypeScripts(root) {
        Array.prototype.forEach.call(root.querySelectorAll('script'), function (script) {
            if (!/json$/.test((script.getAttribute('type') || '').trim().toLowerCase())) {
                script.remove();
            }
        });
    }

    function onCollectionAdd(button) {
        var collection = closest(button, '[data-pr-collection]');
        if (!collection) {
            return;
        }
        // Only the server-rendered <template> child: HTML is never read from attributes (a data-prototype that an
        // HTML sanitizer let through would turn any data-pr-collection markup into an HTML sink).
        var prototype = collectionPrototype(collection);
        if (!prototype || !prototype.content) {
            return;
        }
        var name = collection.getAttribute('data-prototype-name') || '__name__';
        var index = parseInt(collection.getAttribute('data-index') || '', 10);
        if (isNaN(index) || index < 0) {
            index = collectionItems(collection).length;
        }
        var fragment = document.importNode(prototype.content, true);
        removePrototypeScripts(fragment);
        replacePrototypeName(fragment, name, String(index));

        var item;
        var elements = Array.prototype.filter.call(fragment.childNodes, function (node) {
            return node.nodeType === 1;
        });
        if (elements.length === 1 && elements[0].hasAttribute('data-pr-collection-item')) {
            item = elements[0];
        } else {
            item = document.createElement('div');
            item.setAttribute('data-pr-collection-item', '');
            item.appendChild(fragment);
        }

        collectionItemsContainer(collection).appendChild(item);
        collection.setAttribute('data-index', String(index + 1));
        updateCollectionEmpty(collection);
        dispatch(item, 'pr:collection-add', {collection: collection, index: index});
        focusFirstField(item);
    }

    function onCollectionRemove(button) {
        var item = closest(button, '[data-pr-collection-item]');
        if (!item) {
            return;
        }
        var collection = closest(item, '[data-pr-collection]');
        item.remove();
        if (collection) {
            updateCollectionEmpty(collection);
            dispatch(collection, 'pr:collection-remove', {collection: collection});
            var add = own(collection, '[data-pr-collection-add]', '[data-pr-collection]')[0];
            if (add) {
                add.focus();
            }
        }
    }

    /* ------------------------------------------------------------------ check all / none */

    function onCheckGroup(button, checked) {
        var group = closest(button, '[data-pr-check-group]');
        if (!group) {
            return;
        }
        own(group, 'input[type="checkbox"]', '[data-pr-check-group]').forEach(function (checkbox) {
            if (checkbox.disabled || checkbox.checked === checked) {
                return;
            }
            checkbox.checked = checked;
            checkbox.dispatchEvent(new Event('input', {bubbles: true}));
            checkbox.dispatchEvent(new Event('change', {bubbles: true}));
        });
    }

    /* ------------------------------------------------------------------ row links */

    function safeRowUrl(href) {
        if (!href) {
            return null;
        }
        try {
            var url = new URL(href, window.location.href);

            return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : null;
        } catch (e) {
            return null;
        }
    }

    function onRowLink(event) {
        var row = closest(event.target, 'tr[data-pr-href]');
        if (!row) {
            return;
        }
        var interactive = closest(event.target, INTERACTIVE);
        if (interactive && row.contains(interactive)) {
            return;
        }
        if (event.defaultPrevented) {
            return;
        }
        var selection = window.getSelection ? window.getSelection() : null;
        if (selection && !selection.isCollapsed && selection.toString().trim() !== '' && row.contains(selection.anchorNode)) {
            // The user is selecting text in the row.
            return;
        }
        var url = safeRowUrl(row.getAttribute('data-pr-href'));
        if (!url) {
            return;
        }
        var newTab = event.type === 'auxclick' ? event.button === 1 : (event.button === 0 && (event.ctrlKey || event.metaKey || event.shiftKey));
        if (event.type === 'auxclick' && !newTab) {
            return;
        }
        if (event.type === 'click' && event.button !== 0) {
            return;
        }
        event.preventDefault();
        if (newTab) {
            window.open(url, '_blank', 'noopener');

            return;
        }
        // Prefer the real link of the row (keeps Turbo frame targets and data-turbo-* behaviour).
        var links = row.querySelectorAll('a[href]');
        for (var i = 0; i < links.length; i++) {
            if (links[i].href === url) {
                links[i].click();

                return;
            }
        }
        if (window.Turbo && typeof window.Turbo.visit === 'function') {
            window.Turbo.visit(url);
        } else {
            window.location.assign(url);
        }
    }

    /* ------------------------------------------------------------------ dismiss */

    function onDismiss(button) {
        var target = closest(button, '[data-pr-dismissible]');
        if (target) {
            target.remove();
        }
    }

    /* ------------------------------------------------------------------ delegation */

    function onClick(event) {
        onDropdownClick(event);
        onTabClick(event);

        var button = closest(event.target, '[data-pr-collection-add], [data-pr-collection-remove], [data-pr-check-all], [data-pr-check-none], [data-pr-dismiss]');
        if (button && !button.disabled) {
            if (button.hasAttribute('data-pr-collection-add')) {
                event.preventDefault();
                onCollectionAdd(button);
            } else if (button.hasAttribute('data-pr-collection-remove')) {
                event.preventDefault();
                onCollectionRemove(button);
            } else if (button.hasAttribute('data-pr-check-all')) {
                event.preventDefault();
                onCheckGroup(button, true);
            } else if (button.hasAttribute('data-pr-check-none')) {
                event.preventDefault();
                onCheckGroup(button, false);
            } else if (button.hasAttribute('data-pr-dismiss')) {
                event.preventDefault();
                onDismiss(button);
            }
        }

        onRowLink(event);
    }

    function onKeydown(event) {
        onDropdownKeydown(event);
        if (!event.defaultPrevented) {
            onTabKeydown(event);
        }
    }

    function init(root) {
        syncTabsWithHash(root && root.nodeType === 1 ? root : document);
    }

    function onTurboEvent(event) {
        init(event.type === 'turbo:frame-load' ? event.target : document);
    }

    // Capture phase: confirmations and hash propagation run before other listeners (Turbo, application code).
    document.addEventListener('click', onConfirmClick, true);
    document.addEventListener('click', onPanelLinkClick, true);
    document.addEventListener('auxclick', onPanelLinkClick, true);
    document.addEventListener('submit', onConfirmSubmit, true);
    document.addEventListener('invalid', onInvalid, true);
    document.addEventListener('focusin', onFocusIn);
    document.addEventListener('mousedown', onDropdownMouseDown);
    document.addEventListener('click', onClick);
    document.addEventListener('auxclick', onRowLink);
    document.addEventListener('keydown', onKeydown);
    document.addEventListener('turbo:load', onTurboEvent);
    document.addEventListener('turbo:render', onTurboEvent);
    document.addEventListener('turbo:frame-load', onTurboEvent);
    document.addEventListener('turbo:before-prefetch', onBeforePrefetch);
    document.addEventListener('turbo:before-cache', function () {
        var current = currentOpenDropdown();
        if (current) {
            closeMenu(current, false);
        }
    });
    // Capture: scroll events do not bubble, scrolling any container (a table scroller) closes the open menu.
    window.addEventListener('scroll', onViewportChange, {capture: true, passive: true});
    window.addEventListener('resize', onViewportChange, {passive: true});
    window.addEventListener('hashchange', function () {
        init(document);
    });

    // Published before the first initialisation: if it throws (application markup), the API exists and a second
    // copy of the script still sees the guard instead of binding every listener again.
    window.PageRender = Object.freeze({
        loaded: true,
        init: init,
        activateTab: function (tab) {
            activateTab(tab, {focus: false, updateHash: true});
        },
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            init(document);
        });
    } else {
        init(document);
    }
})();
