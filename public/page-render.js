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
 * Custom events (bubbling, on the affected element):
 *   pr:tab-change         on [data-pr-tabs]         detail: {tab, panel, id}
 *   pr:collection-add     on the new item           detail: {collection, index}
 *   pr:collection-remove  on [data-pr-collection]   detail: {collection}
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

    var HASH_PREFIX = '#tab=';
    var INTERACTIVE = 'a, button, input, select, textarea, label, summary, [data-pr-no-row-link]';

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

    /** All role=tab elements of a group (buttons and link tabs), in document order. */
    function tabsOf(group) {
        return own(group, '[role="tab"]', '[data-pr-tabs]');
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

    function selectedTab(group) {
        var tabs = tabsOf(group);
        for (var i = 0; i < tabs.length; i++) {
            if (tabs[i].getAttribute('aria-selected') === 'true') {
                return tabs[i];
            }
        }

        return null;
    }

    /**
     * Shows the panel of `tab` and hides the other panels of its group.
     * options: {focus: bool, updateHash: bool}
     */
    function activateTab(tab, options) {
        options = options || {};
        var group = tabGroupOf(tab);
        if (!group || !isActivatable(tab)) {
            return;
        }
        var id = tab.getAttribute('data-pr-tab');
        var panel = panelFor(group, tab);
        var changed = tab.getAttribute('aria-selected') !== 'true' || (panel !== null && panel.hidden);

        tabsOf(group).forEach(function (other) {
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
        if (options.updateHash && group.hasAttribute('data-pr-tabs-hash') && window.history && window.history.replaceState) {
            var url = window.location.pathname + window.location.search + HASH_PREFIX + encodeURIComponent(id);
            // Keep history.state: Turbo stores its restoration data there.
            window.history.replaceState(window.history.state, '', url);
        }
        if (changed) {
            dispatch(group, 'pr:tab-change', {tab: tab, panel: panel, id: id});
        }
    }

    function hashTabId() {
        var hash = window.location.hash || '';
        if (hash.indexOf(HASH_PREFIX) !== 0) {
            return null;
        }
        try {
            return decodeURIComponent(hash.slice(HASH_PREFIX.length));
        } catch (e) {
            return null;
        }
    }

    /** Activates the tab named in location.hash in every hash-synced group (unless the group shows a tab with errors). */
    function syncTabsWithHash(root) {
        var id = hashTabId();
        if (id === null) {
            return;
        }
        var groups = Array.prototype.slice.call((root || document).querySelectorAll('[data-pr-tabs][data-pr-tabs-hash]'));
        if (root && root.nodeType === 1 && root.matches('[data-pr-tabs][data-pr-tabs-hash]')) {
            groups.unshift(root);
        }
        groups.forEach(function (group) {
            var hasError = tabsOf(group).some(function (tab) {
                return tab.hasAttribute('data-pr-tab-error');
            });
            if (hasError) {
                return;
            }
            var tab = findTab(group, id);
            if (tab) {
                activateTab(tab, {focus: false, updateHash: false});
            }
        });
    }

    function onTabClick(event) {
        var tab = closest(event.target, '[role="tab"][data-pr-tab]');
        if (!tab || !isActivatable(tab) || !tabGroupOf(tab)) {
            return;
        }
        event.preventDefault();
        activateTab(tab, {focus: true, updateHash: true});
    }

    function onTabKeydown(event) {
        var tab = closest(event.target, '[role="tab"]');
        if (!tab) {
            return;
        }
        var group = tabGroupOf(tab);
        if (!group) {
            return;
        }
        var list = closest(tab, '[role="tablist"]');
        var vertical = list && list.getAttribute('aria-orientation') === 'vertical';
        var prev = vertical ? 'ArrowUp' : 'ArrowLeft';
        var next = vertical ? 'ArrowDown' : 'ArrowRight';
        if ([prev, next, 'Home', 'End'].indexOf(event.key) === -1) {
            return;
        }
        var tabs = tabsOf(group).filter(function (item) {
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
        var panel = closest(link, '[data-pr-tab-panel]');
        while (panel) {
            var group = tabGroupOf(panel);
            if (!group) {
                return;
            }
            if (group.hasAttribute('data-pr-tabs-hash')) {
                var tab = selectedTab(group);
                if (tab && tab.hasAttribute('data-pr-tab')) {
                    link.setAttribute('data-pr-hash-base', base);
                    link.setAttribute('href', base + HASH_PREFIX + encodeURIComponent(tab.getAttribute('data-pr-tab')));
                }

                return;
            }
            panel = closest(group.parentElement, '[data-pr-tab-panel]');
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

        var panels = [];
        var panel = closest(event.target, '[data-pr-tab-panel]');
        while (panel) {
            panels.push(panel);
            var group = tabGroupOf(panel);
            panel = group ? closest(group.parentElement, '[data-pr-tab-panel]') : null;
        }
        // Outermost first, so that inner panels become visible inside visible parents.
        panels.reverse().forEach(function (item) {
            if (!item.hidden) {
                return;
            }
            var group = tabGroupOf(item);
            if (!group) {
                return;
            }
            var tabs = tabsOf(group);
            for (var i = 0; i < tabs.length; i++) {
                if (isActivatable(tabs[i]) && panelFor(group, tabs[i]) === item) {
                    activateTab(tabs[i], {focus: false, updateHash: false});
                    break;
                }
            }
        });
    }

    /* ------------------------------------------------------------------ dropdowns */

    var openDropdown = null;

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

    function openMenu(dropdown) {
        if (openDropdown && openDropdown !== dropdown) {
            closeMenu(openDropdown, false);
        }
        var parts = dropdownParts(dropdown);
        if (!parts.toggle || !parts.menu) {
            return null;
        }
        parts.menu.hidden = false;
        parts.toggle.setAttribute('aria-expanded', 'true');
        openDropdown = dropdown;

        return parts;
    }

    function closeMenu(dropdown, returnFocus) {
        var parts = dropdownParts(dropdown);
        if (parts.menu) {
            parts.menu.hidden = true;
        }
        if (parts.toggle) {
            parts.toggle.setAttribute('aria-expanded', 'false');
            if (returnFocus) {
                parts.toggle.focus();
            }
        }
        if (openDropdown === dropdown) {
            openDropdown = null;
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

    function onCollectionAdd(button) {
        var collection = closest(button, '[data-pr-collection]');
        if (!collection) {
            return;
        }
        // The prototype is server-generated, escaped HTML (data-prototype); getAttribute() returns it decoded.
        var prototype = collection.getAttribute('data-prototype');
        if (prototype === null) {
            return;
        }
        var name = collection.getAttribute('data-prototype-name') || '__name__';
        var index = parseInt(collection.getAttribute('data-index') || '', 10);
        if (isNaN(index) || index < 0) {
            index = collectionItems(collection).length;
        }
        // Parse with a <template>: scripts stay inert, nothing is executed while parsing.
        var template = document.createElement('template');
        template.innerHTML = prototype.split(name).join(String(index)).trim();
        var fragment = template.content;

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
    document.addEventListener('click', onClick);
    document.addEventListener('auxclick', onRowLink);
    document.addEventListener('keydown', onKeydown);
    document.addEventListener('turbo:load', onTurboEvent);
    document.addEventListener('turbo:render', onTurboEvent);
    document.addEventListener('turbo:frame-load', onTurboEvent);
    document.addEventListener('turbo:before-cache', function () {
        var current = currentOpenDropdown();
        if (current) {
            closeMenu(current, false);
        }
    });
    window.addEventListener('hashchange', function () {
        init(document);
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            init(document);
        });
    } else {
        init(document);
    }

    window.PageRender = Object.freeze({
        loaded: true,
        init: init,
        activateTab: function (tab) {
            activateTab(tab, {focus: false, updateHash: true});
        },
    });
})();
