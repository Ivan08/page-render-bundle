// Tests of public/page-render.js with node --test + jsdom: `npm install && npm test`.
import {test, describe} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {JSDOM} from 'jsdom';

const SCRIPT = readFileSync(new URL('../../public/page-render.js', import.meta.url), 'utf8');

function setup(body, options = {}) {
    const dom = new JSDOM(`<!DOCTYPE html><html><head></head><body>${body}</body></html>`, {
        url: options.url ?? 'http://localhost/items?page=2',
        runScripts: options.runScripts ?? 'outside-only',
        pretendToBeVisual: true,
    });
    const {window} = dom;
    const confirms = [];
    window.confirm = (text) => {
        confirms.push(text);

        return options.confirm ?? true;
    };
    const opened = [];
    window.open = (...args) => {
        opened.push(args);

        return null;
    };
    // jsdom does not implement navigation: stop it at the window level (after the bundle listeners on document).
    const navigations = [];
    window.addEventListener('click', (event) => {
        const link = event.target.closest && event.target.closest('a[href]');
        if (!link) {
            return;
        }
        if (!event.defaultPrevented) {
            navigations.push(link.getAttribute('href'));
        }
        event.preventDefault();
    });
    const submissions = [];
    window.addEventListener('submit', (event) => {
        submissions.push(event.target.id);
        event.preventDefault();
    });
    // beforeScript(window) prepares a broken environment: the error of the script is then returned, not thrown.
    let scriptError = null;
    options.beforeScript?.(window);
    try {
        window.eval(SCRIPT);
    } catch (error) {
        if (!options.beforeScript) {
            throw error;
        }
        scriptError = error;
    }
    const document = window.document;

    return {
        window,
        document,
        scriptError,
        confirms,
        opened,
        navigations,
        submissions,
        $: (selector) => document.querySelector(selector),
        $$: (selector) => Array.from(document.querySelectorAll(selector)),
        key: (element, key, init = {}) => element.dispatchEvent(new window.KeyboardEvent('keydown', {key, bubbles: true, cancelable: true, ...init})),
        mouse: (element, type, init = {}) => element.dispatchEvent(new window.MouseEvent(type, {bubbles: true, cancelable: true, button: 0, ...init})),
    };
}

const tabs = (id, {hash = false, error = null, orientation = 'horizontal', selected = 'a', inner = '', ids = ['a', 'b', 'c']} = {}) => `
<div data-pr-tabs id="${id}"${hash ? ' data-pr-tabs-hash' : ''}>
  <div role="tablist" aria-label="Tabs" aria-orientation="${orientation}">
    ${ids.map((tab) => `<button type="button" role="tab" id="${id}-tab-${tab}" aria-controls="${id}-panel-${tab}" aria-selected="${tab === selected}" tabindex="${tab === selected ? 0 : -1}" data-pr-tab="${tab}"${tab === error ? ' data-pr-tab-error' : ''}>${tab}</button>`).join('')}
    <a role="tab" href="/elsewhere" id="${id}-link">Link tab</a>
  </div>
  ${ids.map((tab, position) => `<div role="tabpanel" id="${id}-panel-${tab}" aria-labelledby="${id}-tab-${tab}" data-pr-tab-panel="${tab}" tabindex="0"${tab === selected ? '' : ' hidden'}>
    <a class="page-link" href="/items?page=3">next</a><a class="anchor-link" href="#top">top</a><a class="external-link" href="https://example.com/x">ext</a>
    ${position === 1 ? inner : ''}<input class="field" name="${id}-${tab}" required>
  </div>`).join('')}
</div>`;

function state(env, id) {
    return {
        selected: env.$$(`#${id} > [role=tablist] [data-pr-tab]`).filter((tab) => tab.getAttribute('aria-selected') === 'true').map((tab) => tab.dataset.prTab),
        tabindex: env.$$(`#${id} > [role=tablist] [data-pr-tab]`).map((tab) => tab.getAttribute('tabindex')),
        visible: env.$$(`#${id} > [data-pr-tab-panel]`).filter((panel) => !panel.hidden).map((panel) => panel.dataset.prTabPanel),
    };
}

/** Neither the element nor one of its ancestors is hidden. */
const shown = (element) => element.closest('[hidden]') === null;

describe('tabs', () => {
    test('click selects the tab and shows its panel', () => {
        const env = setup(tabs('t'));
        env.$('#t-tab-b').click();

        assert.deepEqual(state(env, 't'), {selected: ['b'], tabindex: ['-1', '0', '-1'], visible: ['b']});
        assert.equal(env.document.activeElement.id, 't-tab-b');
        assert.equal(env.window.location.hash, '', 'no hash sync without data-pr-tabs-hash');
    });

    test('nested groups are independent', () => {
        const env = setup(tabs('outer', {selected: 'b', inner: tabs('inner')}));
        env.$('#inner-tab-c').click();

        assert.deepEqual(state(env, 'outer'), {selected: ['b'], tabindex: ['-1', '0', '-1'], visible: ['b']});
        assert.deepEqual(state(env, 'inner'), {selected: ['c'], tabindex: ['-1', '-1', '0'], visible: ['c']});
        env.$('#outer-tab-a').click();
        assert.deepEqual(state(env, 'inner').selected, ['c']);
    });

    test('arrow keys, Home and End (horizontal)', () => {
        const env = setup(tabs('t'));
        env.key(env.$('#t-tab-a'), 'ArrowRight');
        assert.deepEqual(state(env, 't').selected, ['b']);
        assert.equal(env.document.activeElement.id, 't-tab-b');
        env.key(env.$('#t-tab-b'), 'ArrowLeft');
        assert.deepEqual(state(env, 't').selected, ['a']);
        env.key(env.$('#t-tab-a'), 'End');
        // The last tab is a link tab: it is focused, not activated.
        assert.equal(env.document.activeElement.id, 't-link');
        assert.deepEqual(state(env, 't').selected, ['a']);
        env.key(env.$('#t-tab-a'), 'ArrowLeft');
        assert.equal(env.document.activeElement.id, 't-link', 'wraps around');
        env.key(env.$('#t-link'), 'Home');
        assert.deepEqual(state(env, 't').selected, ['a']);
        env.key(env.$('#t-tab-a'), 'ArrowDown');
        assert.deepEqual(state(env, 't').selected, ['a'], 'ArrowDown does nothing in a horizontal tablist');
    });

    test('arrow keys (vertical)', () => {
        const env = setup(tabs('t', {orientation: 'vertical'}));
        env.key(env.$('#t-tab-a'), 'ArrowDown');
        assert.deepEqual(state(env, 't').selected, ['b']);
        env.key(env.$('#t-tab-b'), 'ArrowUp');
        assert.deepEqual(state(env, 't').selected, ['a']);
        env.key(env.$('#t-tab-a'), 'ArrowRight');
        assert.deepEqual(state(env, 't').selected, ['a']);
    });

    describe('tablists that are not the group\'s own', () => {
        /** Rose UI tabs: [data-rose-tabs], no data-pr hooks (switched by Rose JS, if the application loads it). */
        const roseTabs = `<div class="tabs" data-rose-tabs id="rose"><div class="tab-list" role="tablist" aria-label="Rose">
            <button type="button" class="tab" role="tab" id="r1" aria-controls="rp1" aria-selected="true" tabindex="0">R1</button>
            <button type="button" class="tab" role="tab" id="r2" aria-controls="rp2" aria-selected="false" tabindex="-1">R2</button></div>
            <div role="tabpanel" id="rp1">1</div><div role="tabpanel" id="rp2" hidden>2</div></div>`;
        /** A tablist of another library: no data-pr-tab, no data-rose-tabs. */
        const foreign = (id) => `<div role="tablist" id="${id}"><button type="button" role="tab" id="${id}-1">1</button><button type="button" role="tab" id="${id}-2">2</button></div>`;
        const aria = (env, selector) => env.$$(`${selector} [role=tab]`).map((tab) => [tab.getAttribute('aria-selected'), tab.getAttribute('tabindex')]);

        test('a Rose tab group in a panel is neither handled nor reached by the keys, nor switched with the outer group', () => {
            const env = setup(tabs('t', {selected: 'b', inner: roseTabs}));
            const rose = aria(env, '#rose');
            env.$('#r2').focus();
            assert.equal(env.key(env.$('#r2'), 'ArrowRight'), true, 'not prevented: left to Rose JS');
            assert.equal(env.key(env.$('#r1'), 'Home'), true);
            assert.equal(env.key(env.$('#r1'), 'End'), true);
            assert.equal(env.document.activeElement.id, 'r2');
            assert.deepEqual(state(env, 't'), {selected: ['b'], tabindex: ['-1', '0', '-1'], visible: ['b']}, 'the outer panel stays open');

            env.key(env.$('#t-tab-b'), 'End');
            assert.equal(env.document.activeElement.id, 't-link', 'End stops at the last tab of the own tablist');
            env.key(env.$('#t-link'), 'ArrowRight');
            assert.equal(env.document.activeElement.id, 't-tab-a', 'and wraps within it');
            env.$('#t-tab-c').click();
            env.$('#t-tab-b').click();
            assert.deepEqual(aria(env, '#rose'), rose, 'aria-selected and tabindex of the Rose tabs are kept');
        });

        test('tablists of other libraries, in a panel or next to the own tablist, are left alone', () => {
            const markup = tabs('t', {selected: 'b', inner: foreign('in-panel')}).replace('<div role="tablist" aria-label="Tabs"', `${foreign('in-group')}<div role="tablist" aria-label="Tabs"`);
            const env = setup(markup, {url: 'http://localhost/items'});
            for (const id of ['in-group-1', 'in-panel-1']) {
                env.$(`#${id}`).focus();
                for (const key of ['ArrowRight', 'ArrowLeft', 'Home', 'End']) {
                    assert.equal(env.key(env.$(`#${id}`), key), true, `${id} ${key}`);
                }
                assert.equal(env.document.activeElement.id, id);
            }
            env.$('#in-group-2').click();
            assert.deepEqual(state(env, 't'), {selected: ['b'], tabindex: ['-1', '0', '-1'], visible: ['b']});

            env.key(env.$('#t-tab-a'), 'ArrowLeft');
            assert.equal(env.document.activeElement.id, 't-link', 'wraps within the own tablist');
            env.key(env.$('#t-link'), 'Home');
            env.$('#t-tab-b').click();
            assert.deepEqual([...aria(env, '#in-group'), ...aria(env, '#in-panel')], Array(4).fill([null, null]), 'never written');
        });

        test('nested groups: the keys move only within the tablist of the focused tab', () => {
            const env = setup(tabs('outer', {selected: 'b', inner: tabs('inner')}));
            env.key(env.$('#inner-tab-a'), 'End');
            assert.equal(env.document.activeElement.id, 'inner-link');
            env.key(env.$('#inner-link'), 'ArrowRight');
            assert.equal(env.document.activeElement.id, 'inner-tab-a');
            env.key(env.$('#outer-tab-b'), 'End');
            env.key(env.$('#outer-link'), 'ArrowRight');
            assert.equal(env.document.activeElement.id, 'outer-tab-a');

            assert.deepEqual(state(env, 'outer').selected, ['a']);
            assert.deepEqual(state(env, 'inner'), {selected: ['a'], tabindex: ['0', '-1', '-1'], visible: ['a']});
        });
    });

    test('a malformed tab hash is ignored on load, on hashchange and on Turbo events', () => {
        for (const hash of ['#tab=%', '#tab=%E0%A4%A', '#tab=b/%E0%A4%A', '#%']) {
            const env = setup(tabs('t', {hash: true, selected: 'c'}), {url: `http://localhost/items${hash}`});
            assert.deepEqual(state(env, 't').selected, ['c'], hash);
        }

        const env = setup(tabs('t', {hash: true}));
        const errors = [];
        env.window.addEventListener('error', (event) => errors.push(event.error));
        env.window.history.replaceState(null, '', '/items#tab=%');
        env.window.dispatchEvent(new env.window.HashChangeEvent('hashchange'));
        env.document.dispatchEvent(new env.window.Event('turbo:load'));
        assert.deepEqual(errors, []);
        assert.deepEqual(state(env, 't').selected, ['a']);
        env.$('#t-tab-b').click();
        assert.equal(env.window.location.hash, '#tab=b', 'a tab change writes a valid hash');
    });

    test('link tabs are not intercepted', () => {
        const env = setup(tabs('t'));
        env.$('#t-link').click();

        assert.deepEqual(env.navigations, ['/elsewhere']);
        assert.deepEqual(state(env, 't').selected, ['a']);
    });

    test('hash sync keeps history.state', () => {
        const env = setup(tabs('t', {hash: true}));
        env.window.history.replaceState({turbo: {restorationIdentifier: 'x'}}, '');
        env.$('#t-tab-c').click();

        assert.equal(env.window.location.hash, '#tab=c');
        assert.equal(env.window.location.search, '?page=2');
        assert.deepEqual(env.window.history.state, {turbo: {restorationIdentifier: 'x'}});
    });

    test('the tab from the hash is activated on load', () => {
        const env = setup(tabs('t', {hash: true}) + tabs('plain'), {url: 'http://localhost/items#tab=b'});

        assert.deepEqual(state(env, 't'), {selected: ['b'], tabindex: ['-1', '0', '-1'], visible: ['b']});
        assert.deepEqual(state(env, 'plain').selected, ['a'], 'groups without data-pr-tabs-hash ignore the hash');
    });

    test('the hash is ignored when a tab has errors', () => {
        const env = setup(tabs('t', {hash: true, error: 'c', selected: 'c'}), {url: 'http://localhost/items#tab=b'});

        assert.deepEqual(state(env, 't').selected, ['c']);
    });

    test('init is idempotent and runs on Turbo events and hashchange', () => {
        const env = setup(tabs('t', {hash: true}));
        env.window.history.replaceState(null, '', '/items#tab=c');
        env.document.dispatchEvent(new env.window.Event('turbo:load'));
        env.document.dispatchEvent(new env.window.Event('turbo:load'));
        assert.deepEqual(state(env, 't'), {selected: ['c'], tabindex: ['-1', '-1', '0'], visible: ['c']});

        env.window.history.replaceState(null, '', '/items#tab=b');
        env.$('#t').dispatchEvent(new env.window.Event('turbo:frame-load', {bubbles: true}));
        assert.deepEqual(state(env, 't').selected, ['b']);

        env.window.PageRender.init();
        assert.deepEqual(state(env, 't').selected, ['b']);
    });

    test('links in panels of a hash group get the selected tab', () => {
        const env = setup(tabs('t', {hash: true}) + tabs('plain'));
        env.$('#t-tab-b').click();
        const link = env.$('#t-panel-b .page-link');
        link.click();
        assert.equal(link.getAttribute('href'), '/items?page=3#tab=b');
        assert.deepEqual(env.navigations, ['/items?page=3#tab=b']);

        // The original href is kept: a later tab change is followed.
        env.$('#t-tab-c').click();
        env.$('#t-panel-c .page-link').click();
        assert.equal(env.$('#t-panel-c .page-link').getAttribute('href'), '/items?page=3#tab=c');

        env.$('#t-panel-b .anchor-link').click();
        assert.equal(env.$('#t-panel-b .anchor-link').getAttribute('href'), '#top', 'links with their own hash are not changed');
        env.$('#t-panel-b .external-link').click();
        assert.equal(env.$('#t-panel-b .external-link').getAttribute('href'), 'https://example.com/x', 'other origins are not changed');
        env.$('#plain-panel-a .page-link').click();
        assert.equal(env.$('#plain-panel-a .page-link').getAttribute('href'), '/items?page=3', 'groups without hash sync are not changed');
    });

    test('links in a nested group inherit the hash of the outer hash group', () => {
        const env = setup(tabs('outer', {hash: true, selected: 'b', inner: tabs('inner')}));
        const link = env.$('#inner-panel-a .page-link');
        link.click();

        assert.equal(link.getAttribute('href'), '/items?page=3#tab=b');
    });

    describe('nested hash groups', () => {
        const nested = (options = {}, innerOptions = {}) => tabs('outer', {hash: true, ...options, inner: tabs('inner', {hash: true, ...innerOptions})});
        const visibleInner = (env) => env.$$('#inner > [data-pr-tab-panel]').filter(shown).map((panel) => panel.dataset.prTabPanel);

        test('the hash holds the path through every hash group', () => {
            const env = setup(nested());
            env.$('#outer-tab-b').click();
            assert.equal(env.window.location.hash, '#tab=b');
            env.$('#inner-tab-c').click();
            assert.equal(env.window.location.hash, '#tab=b/c');

            const innerLink = env.$('#inner-panel-c > .page-link');
            innerLink.click();
            assert.equal(innerLink.getAttribute('href'), '/items?page=3#tab=b/c', 'links in the inner panel keep both levels');
            const outerLink = env.$('#outer-panel-b > .page-link');
            outerLink.click();
            assert.equal(outerLink.getAttribute('href'), '/items?page=3#tab=b');
        });

        test('a reload with the path restores every level', () => {
            const env = setup(nested(), {url: 'http://localhost/items#tab=b/c'});

            assert.deepEqual(state(env, 'outer').visible, ['b']);
            assert.deepEqual(state(env, 'inner').selected, ['c']);
            assert.deepEqual(visibleInner(env), ['c'], 'the inner tab is visible inside a visible outer panel');
        });

        test('each group reads the segment of its depth: equal ids do not clash', () => {
            const env = setup(nested({}, {selected: 'b'}), {url: 'http://localhost/items#tab=c'});
            assert.deepEqual(state(env, 'outer').selected, ['c']);
            assert.deepEqual(state(env, 'inner').selected, ['b'], 'the inner group ignores the outer segment');

            const both = setup(nested(), {url: 'http://localhost/items#tab=b/b'});
            assert.deepEqual(state(both, 'outer').selected, ['b']);
            assert.deepEqual(state(both, 'inner').selected, ['b']);
        });

        test('a plain #tab=id of a nested tab still works and activates its parent panels', () => {
            const env = setup(nested({}, {ids: ['x', 'y', 'z'], selected: 'x'}), {url: 'http://localhost/items#tab=z'});

            assert.deepEqual(state(env, 'outer').visible, ['b']);
            assert.deepEqual(state(env, 'inner').selected, ['z']);
            assert.deepEqual(visibleInner(env), ['z']);
        });

        test('a plain #tab=id of a nested tab keeps a parent group that shows errors', () => {
            const env = setup(nested({error: 'c', selected: 'c'}, {ids: ['x', 'y', 'z'], selected: 'x'}), {url: 'http://localhost/items#tab=z'});

            assert.deepEqual(state(env, 'outer').visible, ['c']);
        });

        test('ids are encoded per segment', () => {
            const env = setup(tabs('outer', {hash: true, ids: ['a', 'b/1', 'c'], inner: tabs('inner', {hash: true, ids: ['x', 'y?', 'z']})}));
            env.$('[id="outer-tab-b/1"]').click();
            env.$('[id="inner-tab-y?"]').click();
            assert.equal(env.window.location.hash, '#tab=b%2F1/y%3F');

            const reloaded = setup(tabs('outer', {hash: true, ids: ['a', 'b/1', 'c'], inner: tabs('inner', {hash: true, ids: ['x', 'y?', 'z']})}), {url: 'http://localhost/items#tab=b%2F1/y%3F'});
            assert.deepEqual(state(reloaded, 'outer').selected, ['b/1']);
            assert.deepEqual(state(reloaded, 'inner').selected, ['y?']);
        });
    });

    describe('several independent hash groups', () => {
        const shopIds = ['orders', 'stock', 'prices'];
        const pageIds = ['main', 'seo', 'access'];
        /** Two top-level hash groups; the second one holds a nested hash group in its tab "seo". */
        const two = (first = {}, second = {}) => tabs('shop', {hash: true, ids: shopIds, selected: 'orders', ...first})
            + tabs('page', {hash: true, ids: pageIds, selected: 'main', inner: tabs('meta', {hash: true, ids: ['title', 'desc', 'og']}), ...second});
        const hashOf = (env) => env.window.location.hash;

        test('each group writes its own entry and keeps the others, in the order of the groups in the document', () => {
            const env = setup(two());
            env.$('#page-tab-access').click();
            assert.equal(hashOf(env), '#tab=access');

            env.$('#shop-tab-stock').click();
            assert.equal(hashOf(env), '#tab=stock,access', 'document order, not the order of the clicks');

            env.$('#page-tab-seo').click();
            assert.equal(hashOf(env), '#tab=stock,seo', 'only the entry of the second group is replaced');

            env.$('#shop-tab-prices').click();
            assert.equal(hashOf(env), '#tab=prices,seo', 'only the entry of the first group is replaced');
            assert.equal(env.window.location.search, '?page=2');
        });

        test('arrow keys write the entry of their group too', () => {
            const env = setup(two(), {url: 'http://localhost/items#tab=stock'});
            env.key(env.$('#page-tab-main'), 'ArrowRight');

            assert.equal(hashOf(env), '#tab=stock,seo');
        });

        test('PageRender.activateTab writes the entry of its group', () => {
            const env = setup(two(), {url: 'http://localhost/items#tab=stock'});
            env.window.PageRender.activateTab(env.$('#page-tab-access'));

            assert.equal(hashOf(env), '#tab=stock,access');
        });

        test('a reload with both entries restores both groups', () => {
            const env = setup(two(), {url: 'http://localhost/items#tab=prices,access'});

            assert.deepEqual(state(env, 'shop'), {selected: ['prices'], tabindex: ['-1', '-1', '0'], visible: ['prices']});
            assert.deepEqual(state(env, 'page'), {selected: ['access'], tabindex: ['-1', '-1', '0'], visible: ['access']});
        });

        test('hashchange, Turbo events and PageRender.init read every entry', () => {
            const env = setup(two());
            env.window.history.replaceState(null, '', '/items#tab=stock,seo');
            env.window.dispatchEvent(new env.window.HashChangeEvent('hashchange'));
            assert.deepEqual([state(env, 'shop').selected, state(env, 'page').selected], [['stock'], ['seo']]);

            env.window.history.replaceState(null, '', '/items#tab=prices,access');
            env.document.dispatchEvent(new env.window.Event('turbo:render'));
            assert.deepEqual([state(env, 'shop').selected, state(env, 'page').selected], [['prices'], ['access']]);

            env.window.history.replaceState(null, '', '/items#tab=orders,main');
            env.window.PageRender.init();
            assert.deepEqual([state(env, 'shop').selected, state(env, 'page').selected], [['orders'], ['main']]);
        });

        test('a nested path of the second group is written and read', () => {
            const env = setup(two());
            env.$('#shop-tab-stock').click();
            env.$('#page-tab-seo').click();
            env.$('#meta-tab-desc').click();
            assert.equal(hashOf(env), '#tab=stock,seo/desc');

            const link = env.$('#meta-panel-desc > .page-link');
            link.click();
            assert.equal(link.getAttribute('href'), '/items?page=3#tab=stock,seo/desc', 'a link in the nested panel keeps both groups');
            const shopLink = env.$('#shop-panel-stock > .page-link');
            shopLink.click();
            assert.equal(shopLink.getAttribute('href'), '/items?page=3#tab=stock,seo/desc', 'a link of the first group keeps the entry of the second');

            const reloaded = setup(two(), {url: 'http://localhost/items#tab=stock,seo/desc'});
            assert.deepEqual(state(reloaded, 'shop').selected, ['stock']);
            assert.deepEqual(state(reloaded, 'page').selected, ['seo']);
            assert.deepEqual(state(reloaded, 'meta').selected, ['desc']);
            assert.deepEqual(reloaded.$$('#meta > [data-pr-tab-panel]').filter(shown).map((panel) => panel.dataset.prTabPanel), ['desc']);
        });

        test('a nested path is read only by the groups of the top-level group that has its first segment', () => {
            const markup = tabs('left', {hash: true, ids: ['l1', 'l2'], selected: 'l1', inner: tabs('leftin', {hash: true, ids: ['x', 'y', 'z']})})
                + tabs('right', {hash: true, ids: ['r1', 'r2'], selected: 'r1', inner: tabs('rightin', {hash: true, ids: ['x', 'y', 'z']})});
            const env = setup(markup, {url: 'http://localhost/items#tab=l2/y,r2/z'});

            assert.deepEqual([state(env, 'left').selected, state(env, 'leftin').selected], [['l2'], ['y']]);
            assert.deepEqual([state(env, 'right').selected, state(env, 'rightin').selected], [['r2'], ['z']], 'equal inner ids do not clash');

            env.$('#rightin-tab-x').click();
            assert.equal(hashOf(env), '#tab=l2/y,r2/x');
        });

        test('an unknown entry is ignored on reading and dropped on writing', () => {
            const env = setup(two(), {url: 'http://localhost/items#tab=ghost,stock,nowhere/deeper'});
            assert.deepEqual([state(env, 'shop').selected, state(env, 'page').selected], [['stock'], ['main']]);
            assert.equal(hashOf(env), '#tab=ghost,stock,nowhere/deeper', 'reading does not rewrite the hash');

            env.$('#page-tab-seo').click();
            assert.equal(hashOf(env), '#tab=stock,seo', 'the entries of no group are gone');
        });

        test('an entry of a tab that no longer exists is dropped when another group is switched', () => {
            const env = setup(two(), {url: 'http://localhost/items#tab=removed-tab,seo'});
            env.$('#shop-tab-prices').click();

            assert.equal(hashOf(env), '#tab=prices,seo');
        });

        test('a malformed entry is skipped, the other entries still work', () => {
            const env = setup(two(), {url: 'http://localhost/items#tab=%E0%A4%A,stock,%,access'});
            assert.deepEqual([state(env, 'shop').selected, state(env, 'page').selected], [['stock'], ['access']]);

            env.$('#page-tab-seo').click();
            assert.equal(hashOf(env), '#tab=stock,seo');
        });

        test('empty entries are ignored', () => {
            const env = setup(two(), {url: 'http://localhost/items#tab=,stock,,'});

            assert.deepEqual([state(env, 'shop').selected, state(env, 'page').selected], [['stock'], ['main']]);
        });

        test('a tab with errors wins over the hash in its group only', () => {
            const env = setup(two({}, {error: 'access', selected: 'access'}), {url: 'http://localhost/items#tab=stock,seo'});

            assert.deepEqual(state(env, 'shop').selected, ['stock']);
            assert.deepEqual(state(env, 'page').selected, ['access'], 'the first tab with errors is shown');

            const first = setup(two({error: 'prices', selected: 'prices'}), {url: 'http://localhost/items#tab=stock,seo'});
            assert.deepEqual(state(first, 'shop').selected, ['prices']);
            assert.deepEqual(state(first, 'page').selected, ['seo'], 'the other group still follows the hash');
        });

        test('groups without data-pr-tabs-hash neither read nor write entries', () => {
            const env = setup(two() + tabs('plain', {ids: ['p1', 'p2'], selected: 'p1'}), {url: 'http://localhost/items#tab=stock,p2'});
            assert.deepEqual(state(env, 'plain').selected, ['p1']);

            env.$('#plain-tab-p2').click();
            assert.equal(hashOf(env), '#tab=stock,p2', 'the hash is not touched by a group without sync');
            env.$('#page-tab-seo').click();
            assert.equal(hashOf(env), '#tab=stock,seo', 'a foreign entry is dropped by the next write');
        });

        test('commas and slashes of tab ids are encoded', () => {
            const markup = tabs('left', {hash: true, ids: ['a,b', 'c/d'], selected: 'a,b'}) + tabs('right', {hash: true, ids: ['x,y', 'z'], selected: 'z'});
            const env = setup(markup);
            env.$('[id="left-tab-c/d"]').click();
            env.$('[id="right-tab-x,y"]').click();
            assert.equal(hashOf(env), '#tab=c%2Fd,x%2Cy');

            const reloaded = setup(markup, {url: 'http://localhost/items#tab=c%2Fd,x%2Cy'});
            assert.deepEqual([state(reloaded, 'left').selected, state(reloaded, 'right').selected], [['c/d'], ['x,y']]);
        });

        test('only history.replaceState is used: no history entries are added', () => {
            const env = setup(two());
            const calls = [];
            env.window.history.pushState = () => calls.push('pushState');
            const lengthBefore = env.window.history.length;
            env.$('#shop-tab-stock').click();
            env.$('#page-tab-seo').click();
            env.$('#meta-tab-og').click();

            assert.deepEqual(calls, []);
            assert.equal(env.window.history.length, lengthBefore);
        });

        test('a single entry keeps working exactly as before', () => {
            const one = setup(tabs('t', {hash: true}), {url: 'http://localhost/items#tab=b'});
            assert.deepEqual(state(one, 't').selected, ['b']);
            one.$('#t-tab-c').click();
            assert.equal(hashOf(one), '#tab=c');
            one.$('#t-tab-a').click();
            assert.equal(hashOf(one), '#tab=a');

            // A single entry in a page with two groups only touches the group that has the tab.
            const env = setup(two(), {url: 'http://localhost/items#tab=seo'});
            assert.deepEqual([state(env, 'shop').selected, state(env, 'page').selected], [['orders'], ['seo']]);
            env.$('#shop-tab-stock').click();
            assert.equal(hashOf(env), '#tab=stock,seo');
        });

        test('a single nested #tab=id still finds the nested tab and reveals its parent panels', () => {
            const env = setup(two(), {url: 'http://localhost/items#tab=og'});

            assert.deepEqual(state(env, 'page').visible, ['seo']);
            assert.deepEqual(state(env, 'meta').selected, ['og']);
            assert.deepEqual(state(env, 'shop').selected, ['orders'], 'the other group is not touched');

            env.$('#shop-tab-stock').click();
            assert.equal(hashOf(env), '#tab=stock,og', 'the entry of the nested tab belongs to its top-level group');
            env.$('#page-tab-access').click();
            assert.equal(hashOf(env), '#tab=stock,access');
        });
    });

    test('an invalid field in a hidden panel activates its panel and parent panels', () => {
        const env = setup(`<form>${tabs('outer', {inner: tabs('inner')})}</form>`);
        const field = env.$('#inner-panel-c .field');
        field.dispatchEvent(new env.window.Event('invalid', {cancelable: true}));

        assert.deepEqual(state(env, 'outer').visible, ['b']);
        assert.deepEqual(state(env, 'inner').visible, ['c']);
        assert.deepEqual(state(env, 'inner').selected, ['c']);
    });

    test('only the first invalid field of a validation pass switches panels', () => {
        const env = setup(`<form>${tabs('t')}</form>`);
        env.$('#t-panel-b .field').dispatchEvent(new env.window.Event('invalid', {cancelable: true}));
        env.$('#t-panel-c .field').dispatchEvent(new env.window.Event('invalid', {cancelable: true}));

        assert.deepEqual(state(env, 't').visible, ['b']);
    });

    test('checkValidity() fires invalid events handled by the bundle', () => {
        const env = setup(`<form id="f">${tabs('t')}</form>`);
        env.$('#t-panel-a .field').value = 'filled';
        env.$('#f').checkValidity();

        assert.deepEqual(state(env, 't').visible, ['b']);
    });
});

const dropdown = (id) => `
<div data-pr-dropdown class="dd" id="${id}">
  <button type="button" id="${id}-toggle" data-pr-dropdown-toggle aria-haspopup="menu" aria-expanded="false" aria-controls="${id}-menu">Menu</button>
  <div id="${id}-menu" role="menu" data-pr-dropdown-menu hidden>
    <a role="menuitem" href="/one" id="${id}-one">One</a>
    <form id="${id}-form" method="post" action="/two"><button type="submit" role="menuitem" id="${id}-two">Two</button></form>
    <a role="menuitem" href="/three" id="${id}-three">Three</a>
  </div>
</div>`;

describe('dropdowns', () => {
    const isOpen = (env, id) => !env.$(`#${id}-menu`).hidden && env.$(`#${id}-toggle`).getAttribute('aria-expanded') === 'true';

    test('click toggles the menu', () => {
        const env = setup(dropdown('d'));
        env.$('#d-toggle').click();
        assert.ok(isOpen(env, 'd'));
        env.$('#d-toggle').click();
        assert.ok(!isOpen(env, 'd'));
        assert.equal(env.$('#d-toggle').getAttribute('aria-expanded'), 'false');
    });

    test('only one menu is open at a time', () => {
        const env = setup(dropdown('d1') + dropdown('d2'));
        env.$('#d1-toggle').click();
        env.$('#d2-toggle').click();

        assert.ok(!isOpen(env, 'd1'));
        assert.ok(isOpen(env, 'd2'));
    });

    test('click outside closes without moving the focus', () => {
        const env = setup(dropdown('d') + '<input id="outside">');
        env.$('#d-toggle').click();
        env.$('#outside').focus();
        env.$('#d-toggle').click();
        env.$('#outside').click();

        assert.ok(!isOpen(env, 'd'));
        assert.notEqual(env.document.activeElement.id, 'd-toggle');
    });

    test('Escape closes and returns the focus to the toggle', () => {
        const env = setup(dropdown('d'));
        env.$('#d-toggle').click();
        env.$('#d-one').focus();
        env.key(env.$('#d-one'), 'Escape');

        assert.ok(!isOpen(env, 'd'));
        assert.equal(env.document.activeElement.id, 'd-toggle');
    });

    test('ArrowDown opens and focuses the first item; arrows move between items', () => {
        const env = setup(dropdown('d'));
        env.$('#d-toggle').focus();
        env.key(env.$('#d-toggle'), 'ArrowDown');
        assert.ok(isOpen(env, 'd'));
        assert.equal(env.document.activeElement.id, 'd-one');
        env.key(env.document.activeElement, 'ArrowDown');
        assert.equal(env.document.activeElement.id, 'd-two');
        env.key(env.document.activeElement, 'ArrowDown');
        assert.equal(env.document.activeElement.id, 'd-three');
        env.key(env.document.activeElement, 'ArrowDown');
        assert.equal(env.document.activeElement.id, 'd-one', 'wraps');
        env.key(env.document.activeElement, 'ArrowUp');
        assert.equal(env.document.activeElement.id, 'd-three');
        env.key(env.document.activeElement, 'Home');
        assert.equal(env.document.activeElement.id, 'd-one');
        env.key(env.document.activeElement, 'End');
        assert.equal(env.document.activeElement.id, 'd-three');
    });

    test('focus leaving the dropdown closes it', () => {
        const env = setup(dropdown('d') + '<button id="next">next</button>');
        env.$('#d-toggle').click();
        env.$('#next').focus();

        assert.ok(!isOpen(env, 'd'));
    });

    // Chrome moves the focus to the nearest focusable ancestor (main[tabindex=-1]) on mousedown on a non-focusable part
    // of the menu, focusin then closes the menu before mouseup. jsdom does not move the focus, so the fix is checked as
    // the cancelled default action of mousedown.
    test('mousedown on a non-focusable part of the open menu (padding, divider, scrollbar) is cancelled', () => {
        const env = setup('<main id="main" tabindex="-1">' + dropdown('d') + '</main>');
        env.$('#d-menu').insertAdjacentHTML('beforeend', '<hr id="d-divider"><p id="d-label"><span id="d-label-text">Label</span></p>');
        env.$('#d-toggle').click();
        assert.ok(isOpen(env, 'd'));

        for (const id of ['d-menu', 'd-divider', 'd-label', 'd-label-text']) {
            const event = new env.window.MouseEvent('mousedown', {bubbles: true, cancelable: true, button: 0});
            env.$(`#${id}`).dispatchEvent(event);
            assert.ok(event.defaultPrevented, `#${id}`);
        }
        assert.ok(isOpen(env, 'd'));
    });

    test('mousedown on menu items and other controls of the menu keeps its default action', () => {
        const env = setup('<main id="main" tabindex="-1">' + dropdown('d') + '</main>');
        env.$('#d-menu').insertAdjacentHTML('beforeend',
            '<span role="menuitem" tabindex="-1" id="d-roving"><i id="d-roving-icon"></i></span><input id="d-input"><select id="d-select"></select>' +
            '<textarea id="d-area"></textarea><details><summary id="d-summary">More</summary></details><a id="d-anchor">no href</a>');
        env.$('#d-toggle').click();

        for (const id of ['d-one', 'd-two', 'd-roving', 'd-roving-icon', 'd-input', 'd-select', 'd-area', 'd-summary']) {
            const event = new env.window.MouseEvent('mousedown', {bubbles: true, cancelable: true, button: 0});
            env.$(`#${id}`).dispatchEvent(event);
            assert.ok(!event.defaultPrevented, `#${id}`);
        }
        // An anchor without href is not focusable: it is a dead area of the menu like the others.
        const dead = new env.window.MouseEvent('mousedown', {bubbles: true, cancelable: true, button: 0});
        env.$('#d-anchor').dispatchEvent(dead);
        assert.ok(dead.defaultPrevented);
        assert.ok(isOpen(env, 'd'));
    });

    test('mousedown outside the menu, or with the menu closed, keeps its default action', () => {
        const env = setup('<main id="main" tabindex="-1"><p id="elsewhere">text</p>' + dropdown('d') + '</main>');
        const mousedown = (id) => {
            const event = new env.window.MouseEvent('mousedown', {bubbles: true, cancelable: true, button: 0});
            env.$(`#${id}`).dispatchEvent(event);

            return event.defaultPrevented;
        };
        assert.ok(!mousedown('d-menu'), 'closed menu');
        env.$('#d-toggle').click();
        assert.ok(!mousedown('elsewhere'), 'outside the dropdown');
        assert.ok(!mousedown('d'), 'the dropdown wrapper outside the menu');
        assert.ok(!mousedown('main'));
        env.$('#d-toggle').click();
        assert.ok(!mousedown('d-menu'), 'closed again');
    });

    test('the click on the padding of the open menu inside a row keeps the menu and does not open the row link', () => {
        const env = setup(`<main id="main" tabindex="-1"><table><tbody><tr data-pr-href="/items/1"><td id="cell">Item 1</td><td>${dropdown('d')}</td></tr></tbody></table></main>`);
        const visits = [];
        env.window.Turbo = {visit: (url) => visits.push(url)};
        env.$('#d-toggle').click();

        const down = new env.window.MouseEvent('mousedown', {bubbles: true, cancelable: true, button: 0});
        env.$('#d-menu').dispatchEvent(down);
        assert.ok(down.defaultPrevented);
        env.mouse(env.$('#d-menu'), 'click');

        assert.ok(isOpen(env, 'd'));
        assert.deepEqual(visits, []);
    });

    test('Turbo snapshot closes the open menu', () => {
        const env = setup(dropdown('d'));
        env.$('#d-toggle').click();
        env.document.dispatchEvent(new env.window.Event('turbo:before-cache'));

        assert.ok(!isOpen(env, 'd'));
        assert.equal(env.$('#d').dataset.state, 'closed', 'the snapshot has no open state');
    });

    test('data-state="open|closed" on [data-pr-dropdown] follows the menu (theme CSS, Rose UI)', () => {
        const env = setup(dropdown('d1') + dropdown('d2') + '<button id="outside">x</button>');
        const states = () => [env.$('#d1').dataset.state, env.$('#d2').dataset.state];
        assert.deepEqual(states(), [undefined, undefined], 'the server markup needs no state');

        env.$('#d1-toggle').click();
        assert.deepEqual(states(), ['open', undefined]);
        env.$('#d2-toggle').click();
        assert.deepEqual(states(), ['closed', 'open'], 'opening another menu closes the first one');
        env.$('#d2-toggle').click();
        assert.deepEqual(states(), ['closed', 'closed']);

        env.$('#d1-toggle').focus();
        env.key(env.$('#d1-toggle'), 'ArrowDown');
        assert.equal(env.$('#d1').dataset.state, 'open', 'opened with the keyboard');
        env.key(env.document.activeElement, 'Escape');
        assert.equal(env.$('#d1').dataset.state, 'closed');

        env.$('#d1-toggle').click();
        env.$('#outside').click();
        assert.equal(env.$('#d1').dataset.state, 'closed', 'a click outside');
        env.$('#d1-toggle').click();
        env.$('#outside').focus();
        assert.equal(env.$('#d1').dataset.state, 'closed', 'the focus leaves');
        env.$('#d1-toggle').click();
        env.window.dispatchEvent(new env.window.Event('resize'));
        assert.equal(env.$('#d1').dataset.state, 'closed', 'a resize');
    });

    describe('position', () => {
        // jsdom has no layout: the viewport is 1024 x 768 (pretendToBeVisual), element boxes are stubbed.
        const box = (left, top, width, height) => ({left, top, width, height, right: left + width, bottom: top + height, x: left, y: top});
        const place = (element, left, top, width, height) => {
            element.getBoundingClientRect = () => box(left, top, width, height);
        };
        /**
         * Fixed elements (the menu, and the empty probe the script measures the origin with) are placed at `origin`,
         * where (0, 0) of their containing block is, plus their inline left/top. The menu has the layout size
         * width x height (offsetWidth/offsetHeight). `animation` ({y, scale}) is a running transform with
         * transform-origin top left, like the opening animation of Rose UI: it moves and scales only the visible box
         * (getBoundingClientRect()).
         */
        const sizeMenu = (menu, width, height, origin = {x: 0, y: 0}, animation = {y: 0, scale: 1}) => {
            const at = (element) => [origin.x + (parseFloat(element.style.left) || 0), origin.y + (parseFloat(element.style.top) || 0)];
            menu.ownerDocument.defaultView.HTMLElement.prototype.getBoundingClientRect = function () {
                return this.style.position === 'fixed' ? box(...at(this), this.offsetWidth, this.offsetHeight) : box(0, 0, 0, 0);
            };
            Object.defineProperty(menu, 'offsetWidth', {configurable: true, get: () => width});
            Object.defineProperty(menu, 'offsetHeight', {configurable: true, get: () => height});
            menu.getBoundingClientRect = () => {
                const [x, y] = at(menu);

                return box(x, y + animation.y, width * animation.scale, height * animation.scale);
            };
        };
        const open = (env, toggle, menu = {}) => {
            place(env.$('#d-toggle'), ...toggle);
            sizeMenu(env.$('#d-menu'), menu.width ?? 200, menu.height ?? 120, menu.origin, menu.animation);
            env.$('#d-toggle').click();
            const style = env.$('#d-menu').style;

            return {position: style.position, left: style.left, top: style.top, right: style.right, bottom: style.bottom, maxHeight: style.maxHeight, overflowY: style.overflowY};
        };
        // The menu sits in a table scroller and a card with overflow-hidden, like row actions.
        const markup = `<div class="card" style="overflow: hidden"><div class="scroller" id="scroller" style="overflow-x: auto">${dropdown('d')}</div></div><button id="elsewhere">x</button>`;

        test('an open menu is fixed below its toggle, right-aligned, out of the overflow containers', () => {
            const env = setup(markup);
            const style = open(env, [800, 100, 100, 32]);

            assert.deepEqual(style, {position: 'fixed', left: '700px', top: '140px', right: 'auto', bottom: 'auto', maxHeight: '', overflowY: ''});
            assert.equal(env.$('#d-menu').style.margin, '0px', 'the theme margin is replaced by the computed gap');
            assert.ok(isOpen(env, 'd'));
        });

        test('near the left edge the menu is aligned with the left edge of its toggle', () => {
            const env = setup(markup);
            assert.equal(open(env, [20, 100, 80, 32]).left, '20px');
        });

        test('the menu is clamped into the viewport', () => {
            const left = setup(markup);
            assert.equal(open(left, [2, 100, 30, 32]).left, '8px');

            const right = setup(markup);
            assert.equal(open(right, [1000, 100, 60, 32], {width: 300}).left, '716px');
        });

        test('RTL prefers the left edge of the toggle', () => {
            const env = setup(markup.replace('<div class="card"', '<div class="card" dir="rtl" style="direction: rtl"'));
            const toggle = env.$('#d-toggle');
            const computed = env.window.getComputedStyle;
            env.window.getComputedStyle = (element, ...rest) => (element === toggle ? {direction: 'rtl'} : computed.call(env.window, element, ...rest));

            assert.equal(open(env, [300, 100, 100, 32]).left, '300px');
        });

        test('the menu opens upwards when there is no room below', () => {
            const env = setup(markup);
            const style = open(env, [800, 700, 100, 32]);

            assert.equal(style.top, '572px');
            assert.equal(style.maxHeight, '');
        });

        test('a menu taller than the room scrolls', () => {
            const env = setup(markup);
            const style = open(env, [800, 300, 100, 32], {height: 1000});

            assert.equal(style.top, '340px');
            assert.equal(style.maxHeight, '420px');
            assert.equal(style.overflowY, 'auto');
        });

        test('a containing block other than the viewport (transformed ancestor) is compensated', () => {
            const env = setup(markup);
            const style = open(env, [800, 100, 100, 32], {origin: {x: 50, y: 30}});

            assert.equal(style.left, '650px');
            assert.equal(style.top, '110px');
        });

        test('an opening animation of the theme (Rose UI: translateY(-4px) scale(.98)) does not shift the menu', () => {
            const animation = {y: -4, scale: 0.98};
            const below = setup(markup);
            const style = open(below, [800, 100, 100, 32], {animation});
            assert.equal(style.left, '700px', 'the layout width, not the scaled one');
            assert.equal(style.top, '140px', 'the origin is not taken from the moved menu box');

            const above = setup(markup);
            assert.equal(open(above, [800, 700, 100, 32], {animation}).top, '572px', 'the layout height when it opens upwards');

            const transformed = setup(markup);
            const shifted = open(transformed, [800, 100, 100, 32], {animation, origin: {x: 50, y: 30}});
            assert.deepEqual([shifted.left, shifted.top], ['650px', '110px'], 'with a transformed ancestor too');
        });

        test('the menu is measured open: theme CSS may display it only under [data-state="open"] (Rose UI)', () => {
            const env = setup(markup);
            const menu = env.$('#d-menu');
            place(env.$('#d-toggle'), 800, 100, 100, 32);
            sizeMenu(menu, 200, 120);
            // .dropdown-menu {display: none} / .dropdown[data-state='open'] > .dropdown-menu {display: block}
            const displayed = () => env.$('#d').dataset.state === 'open' && !menu.hidden;
            Object.defineProperty(menu, 'offsetWidth', {configurable: true, get: () => (displayed() ? 200 : 0)});
            Object.defineProperty(menu, 'offsetHeight', {configurable: true, get: () => (displayed() ? 120 : 0)});
            env.$('#d-toggle').click();

            assert.equal(menu.style.left, '700px');
            assert.equal(menu.style.top, '140px');
        });

        test('the origin probe is removed at once and sets no style attribute in the markup', () => {
            const env = setup(markup);
            const observer = new env.window.MutationObserver(() => {});
            observer.observe(env.document.body, {childList: true, subtree: true});
            open(env, [800, 100, 100, 32], {origin: {x: 50, y: 30}});
            const inserted = observer.takeRecords().flatMap((record) => Array.from(record.addedNodes));

            assert.deepEqual(Array.from(env.$('#d').children).map((child) => child.id), ['d-toggle', 'd-menu']);
            assert.equal(env.$$('span[aria-hidden]').length, 0);
            assert.equal(inserted.length, 1, 'one probe');
            assert.equal(inserted[0].isConnected, false);
            assert.equal(inserted[0].getAttribute('aria-hidden'), 'true');
            assert.equal(inserted[0].style.getPropertyPriority('position'), 'important', 'theme CSS cannot move it');
        });

        test('closing removes the inline position', () => {
            const env = setup(markup);
            open(env, [800, 100, 100, 32]);
            env.$('#d-toggle').click();

            assert.ok(!isOpen(env, 'd'));
            assert.equal(env.$('#d-menu').style.cssText, '');
        });

        test('a scroll that moves the toggle closes the menu', () => {
            const env = setup(markup);
            open(env, [800, 100, 100, 32]);
            env.$('#d-menu').dispatchEvent(new env.window.Event('scroll'));
            assert.ok(isOpen(env, 'd'), 'the menu itself scrolls');
            env.$('#elsewhere').dispatchEvent(new env.window.Event('scroll'));
            assert.ok(isOpen(env, 'd'), 'a scroll that leaves the toggle in place (another container) is ignored');

            place(env.$('#d-toggle'), 760, 100, 100, 32);
            env.$('#scroller').dispatchEvent(new env.window.Event('scroll'));
            assert.ok(!isOpen(env, 'd'), 'the table scroller scrolls');
            assert.equal(env.$('#d-menu').style.cssText, '');

            open(env, [800, 100, 100, 32]);
            place(env.$('#d-toggle'), 800, 60, 100, 32);
            env.document.dispatchEvent(new env.window.Event('scroll', {bubbles: true}));
            assert.ok(!isOpen(env, 'd'), 'the page scrolls');
        });

        test('a scroll returns the focus to the toggle when it was in the menu', () => {
            const env = setup(markup);
            place(env.$('#d-toggle'), 800, 100, 100, 32);
            env.$('#d-toggle').focus();
            env.key(env.$('#d-toggle'), 'ArrowDown');
            assert.equal(env.document.activeElement.id, 'd-one');
            place(env.$('#d-toggle'), 800, 40, 100, 32);
            env.window.dispatchEvent(new env.window.Event('scroll'));

            assert.ok(!isOpen(env, 'd'));
            assert.equal(env.document.activeElement.id, 'd-toggle');
        });

        test('a resize closes the menu', () => {
            const env = setup(markup);
            open(env, [800, 100, 100, 32]);
            env.window.dispatchEvent(new env.window.Event('resize'));

            assert.ok(!isOpen(env, 'd'));
        });
    });
});

describe('confirmations', () => {
    const markup = `
<form id="f" method="post" action="/delete" data-pr-confirm="Delete &quot;it&quot;?"><button type="submit" id="inside">Delete</button></form>
<button type="submit" form="f" id="outside">Delete from outside</button>
<form id="plain" method="post" action="/save"><button type="submit" id="save">Save</button></form>
<a href="/danger" id="link" data-pr-confirm="Leave?">Go</a>`;

    test('a cancelled confirmation stops the form submission', () => {
        const env = setup(markup, {confirm: false});
        env.$('#inside').click();

        assert.deepEqual(env.confirms, ['Delete "it"?']);
        assert.deepEqual(env.submissions, []);
    });

    test('an accepted confirmation lets the form submit', () => {
        const env = setup(markup, {confirm: true});
        env.$('#inside').click();

        assert.deepEqual(env.confirms, ['Delete "it"?']);
        assert.deepEqual(env.submissions, ['f']);
    });

    test('a <button form="id"> outside the form is confirmed too', () => {
        const env = setup(markup, {confirm: false});
        env.$('#outside').click();
        assert.deepEqual(env.confirms, ['Delete "it"?']);
        assert.deepEqual(env.submissions, []);

        const accepted = setup(markup, {confirm: true});
        accepted.$('#outside').click();
        assert.deepEqual(accepted.submissions, ['f']);
    });

    test('forms without data-pr-confirm are not confirmed', () => {
        const env = setup(markup, {confirm: false});
        env.$('#save').click();

        assert.deepEqual(env.confirms, []);
        assert.deepEqual(env.submissions, ['plain']);
    });

    test('links with data-pr-confirm', () => {
        const cancelled = setup(markup, {confirm: false});
        cancelled.$('#link').click();
        assert.deepEqual(cancelled.confirms, ['Leave?']);
        assert.deepEqual(cancelled.navigations, []);

        const accepted = setup(markup, {confirm: true});
        accepted.$('#link').click();
        assert.deepEqual(accepted.navigations, ['/danger']);
    });

    test('Turbo does not prefetch links that need a confirmation', () => {
        const env = setup(`${markup}<a href="/plain" id="plain-link">Plain</a>`);
        // Turbo 8 dispatches a cancelable, bubbling turbo:before-prefetch on the hovered link before prefetching it.
        const prefetch = (element) => element.dispatchEvent(new env.window.CustomEvent('turbo:before-prefetch', {bubbles: true, cancelable: true}));

        assert.equal(prefetch(env.$('#link')), false, 'the prefetch of a[data-pr-confirm] is cancelled');
        assert.equal(prefetch(env.$('#plain-link')), true, 'other links are prefetched');
        assert.deepEqual(env.confirms, [], 'hovering does not ask for the confirmation');
    });
});

describe('collections', () => {
    const item = (name) => `<div data-pr-collection-item><input name="tags[${name}][label]" id="tags_${name}_label"><button type="button" data-pr-collection-remove>Remove</button></div>`;
    /** The theme markup: the prototype is a <template data-pr-collection-prototype> child of the collection. */
    const collection = (prototype, {index = 2, extra = '', name = '__name__', id = 'c', add = 'add'} = {}) => `
<div data-pr-collection id="${id}" data-prototype-name="${name}" data-index="${index}">
  <div data-pr-collection-items><p data-pr-collection-empty hidden>No items</p>${item(0)}${item(1)}</div>
  ${extra}
  <template data-pr-collection-prototype>${prototype}</template>
  <button type="button" data-pr-collection-add id="${add}">Add</button>
</div>`;
    const onAttributes = (env) => env.$$('*').flatMap((element) => element.getAttributeNames().filter((attribute) => attribute.startsWith('on')));

    test('add replaces every prototype name, increments the index and focuses the new item', () => {
        const env = setup(collection(item('__name__')));
        const added = [];
        env.document.addEventListener('pr:collection-add', (event) => added.push(event.detail.index));
        env.$('#add').click();

        const inputs = env.$$('#c [data-pr-collection-item] input');
        assert.deepEqual(inputs.map((input) => input.name), ['tags[0][label]', 'tags[1][label]', 'tags[2][label]']);
        assert.equal(env.$('#c').dataset.index, '3');
        assert.equal(env.document.activeElement.id, 'tags_2_label');
        assert.deepEqual(added, [2]);
        env.$('#add').click();
        assert.equal(env.$$('#c [data-pr-collection-item]').at(-1).querySelector('input').name, 'tags[3][label]');
        assert.ok(env.$('#c > template[data-pr-collection-prototype]').innerHTML.includes('tags[__name__][label]'), 'the prototype itself is not changed');
    });

    test('the "__name__label__" label placeholder becomes the index, like the labels of existing items', () => {
        const prototype = '<div data-pr-collection-item><fieldset><legend>__name__label__<span>*</span></legend>'
            + '<label for="tags___name__">__name__label__</label><input id="tags___name__" name="tags[__name__]" aria-label="Tag __name__label__" title="__name__"></fieldset></div>';
        const env = setup(collection(prototype));
        env.$('#add').click();

        const added = env.$$('#c [data-pr-collection-item]').at(-1);
        assert.equal(added.querySelector('legend').textContent, '2*');
        assert.equal(added.querySelector('label').textContent, '2');
        assert.equal(added.querySelector('label').getAttribute('for'), 'tags_2');
        assert.equal(added.querySelector('input').getAttribute('aria-label'), 'Tag 2');
        assert.equal(added.querySelector('input').title, '2');
        assert.ok(!added.outerHTML.includes('label__'));
    });

    test('a prototype without an item wrapper is wrapped', () => {
        const env = setup(collection('<input name="tags[__name__]">'));
        env.$('#add').click();

        const last = env.$$('#c [data-pr-collection-items] > *').at(-1);
        assert.ok(last.hasAttribute('data-pr-collection-item'));
        assert.equal(last.querySelector('input').name, 'tags[2]');
    });

    test('prototype scripts are not executed, JSON data blocks are kept', () => {
        const prototype = '<div data-pr-collection-item><script>window.pwned = true;</script><script type="module">window.pwned = true;</script>'
            + '<script type="application/json" id="config-__name__">{"index": "__name__"}</script><img src="x" alt=""></div>';
        const env = setup(collection(prototype), {runScripts: 'dangerously'});
        env.$('#add').click();

        assert.equal(env.window.pwned, undefined);
        assert.equal(env.$$('#c [data-pr-collection-item]').length, 3);
        assert.equal(env.$$('#c [data-pr-collection-items] script').length, 1);
        assert.equal(env.$('#config-2').textContent, '{"index": "2"}');
    });

    test('HTML is never taken from data-prototype (script gadget in sanitized markup)', () => {
        // What an HTML sanitizer that keeps data-* attributes (DOMPurify by default) lets through.
        const gadget = '&lt;input id=&quot;evil&quot; onfocus=&quot;window.pwned = 1&quot;&gt;';
        const env = setup(`<div data-pr-collection id="g" data-prototype="${gadget}" data-prototype-name="__name__"><div data-pr-collection-items></div><span data-pr-collection-add id="more">Show more</span></div>`);
        env.$('#more').click();

        assert.deepEqual(onAttributes(env), []);
        assert.equal(env.$('#evil'), null);
        assert.equal(env.$('#g').hasAttribute('data-index'), false);
        assert.equal(env.$$('#g [data-pr-collection-item]').length, 0);
    });

    test('only a <template> that is a direct child of the collection is a prototype', () => {
        const env = setup(`<div data-pr-collection id="g" data-index="0"><div data-pr-collection-items><template data-pr-collection-prototype><input id="evil-__name__"></template></div>
            <div><template data-pr-collection-prototype><input id="evil2-__name__"></template></div><button type="button" data-pr-collection-add id="more">Add</button></div>`);
        env.$('#more').click();

        assert.equal(env.$$('#g [data-pr-collection-item]').length, 0);
        assert.equal(env.$('#g').dataset.index, '0');
    });

    test('remove deletes the closest item and moves the focus to the add button', () => {
        const env = setup(collection(item('__name__')));
        env.$$('#c [data-pr-collection-remove]')[0].click();

        assert.deepEqual(env.$$('#c [data-pr-collection-items] input').map((input) => input.name), ['tags[1][label]']);
        assert.equal(env.document.activeElement.id, 'add');
        env.$$('#c [data-pr-collection-remove]')[0].click();
        assert.equal(env.$('#c [data-pr-collection-empty]').hidden, false, 'the empty message is shown');
        env.$('#add').click();
        assert.equal(env.$('#c [data-pr-collection-empty]').hidden, true);
        assert.equal(env.$('#c [data-pr-collection-items] input').name, 'tags[2][label]', 'indexes are never reused');
    });

    test('nested collections use their own prototype and index', () => {
        const inner = collection('<div data-pr-collection-item><input name="tags[__name__][x][__inner__]"></div>', {id: 'inner', add: 'inner-add', index: 0, name: '__inner__'});
        const env = setup(collection(item('__name__'), {extra: inner}));
        env.$('#inner-add').click();
        env.$('#inner-add').click();

        assert.deepEqual(env.$$('#inner [data-pr-collection-item] input').slice(2).map((input) => input.name), ['tags[__name__][x][0]', 'tags[__name__][x][1]']);
        assert.equal(env.$('#c').dataset.index, '2', 'the outer collection is untouched');
        assert.equal(env.$$('#c > [data-pr-collection-items] > [data-pr-collection-item]').length, 2);
    });

    test('a new outer item gets a nested prototype with the outer index', () => {
        // Nested prototype inside the outer prototype, as the theme renders TeamType "members" with "phones".
        const phones = '<div data-pr-collection data-prototype-name="__phone__" data-index="0"><div data-pr-collection-items></div>'
            + '<template data-pr-collection-prototype><div data-pr-collection-item><label for="m___member___phones___phone__">__phone__label__</label>'
            + '<input id="m___member___phones___phone__" name="m[__member__][phones][__phone__]"></div></template>'
            + '<button type="button" data-pr-collection-add class="phone-add">Add phone</button></div>';
        const member = `<div data-pr-collection-item><fieldset><legend>__member__label__</legend><input name="m[__member__][name]">${phones}</fieldset></div>`;
        const env = setup(`<div data-pr-collection id="members" data-prototype-name="__member__" data-index="1"><div data-pr-collection-items></div>
            <template data-pr-collection-prototype>${member}</template><button type="button" data-pr-collection-add id="member-add">Add member</button></div>`);
        env.$('#member-add').click();

        const added = env.$$('#members > [data-pr-collection-items] > [data-pr-collection-item]').at(-1);
        assert.equal(added.querySelector('legend').textContent, '1');
        assert.equal(added.querySelector('input').name, 'm[1][name]');
        const nested = added.querySelector('[data-pr-collection] > template[data-pr-collection-prototype]');
        assert.ok(nested.innerHTML.includes('m[1][phones][__phone__]'), 'the outer name is replaced inside the nested prototype');
        assert.ok(nested.innerHTML.includes('__phone__label__'), 'the nested name is kept for the nested collection');

        added.querySelector('.phone-add').click();
        added.querySelector('.phone-add').click();
        const phoneItems = added.querySelector('[data-pr-collection]').querySelector('[data-pr-collection-items]');
        assert.deepEqual(Array.from(phoneItems.querySelectorAll('input')).map((input) => input.name), ['m[1][phones][0]', 'm[1][phones][1]']);
        assert.deepEqual(Array.from(phoneItems.querySelectorAll('label')).map((label) => label.textContent), ['0', '1']);
        assert.equal(env.$('#members').dataset.index, '2');
    });
});

describe('check all / none', () => {
    const markup = `
<div data-pr-check-group id="g">
  <input type="checkbox" id="c1"><input type="checkbox" id="c2" checked><input type="checkbox" id="c3" disabled>
  <button type="button" data-pr-check-all id="all">All</button><button type="button" data-pr-check-none id="none">None</button>
  <div data-pr-check-group id="nested"><input type="checkbox" id="n1"></div>
</div>`;

    test('checks and unchecks the enabled checkboxes of the group and dispatches change', () => {
        const env = setup(markup);
        const changes = [];
        env.document.addEventListener('change', (event) => changes.push(event.target.id));

        env.$('#all').click();
        assert.deepEqual(['c1', 'c2', 'c3', 'n1'].map((id) => env.$(`#${id}`).checked), [true, true, false, false]);
        assert.deepEqual(changes, ['c1']);

        env.$('#none').click();
        assert.deepEqual(['c1', 'c2', 'c3'].map((id) => env.$(`#${id}`).checked), [false, false, false]);
        assert.deepEqual(changes, ['c1', 'c1', 'c2']);
    });
});

describe('row links', () => {
    const markup = (href = '/items/7') => `
<table><tbody>
  <tr data-pr-href="${href}" id="row">
    <td id="cell">Item 7</td>
    <td><a href="/items/7" id="real">Open</a></td>
    <td><button type="button" id="btn">Action</button><input id="check" type="checkbox"><span data-pr-no-row-link id="nolink">x</span></td>
  </tr>
  <tr data-pr-href="/items/8" id="row8"><td id="cell8">Item 8</td></tr>
</tbody></table>`;

    test('a click on the row activates the real link of the row', () => {
        const env = setup(markup());
        env.mouse(env.$('#cell'), 'click');

        assert.deepEqual(env.navigations, ['/items/7']);
        assert.deepEqual(env.opened, []);
    });

    test('without a real link Turbo.visit or location is used', () => {
        const env = setup(markup());
        const visits = [];
        env.window.Turbo = {visit: (url) => visits.push(url)};
        env.mouse(env.$('#cell8'), 'click');

        assert.deepEqual(visits, ['http://localhost/items/8']);
    });

    test('interactive elements inside the row keep their behaviour', () => {
        const env = setup(markup());
        const visits = [];
        env.window.Turbo = {visit: (url) => visits.push(url)};
        for (const id of ['btn', 'check', 'nolink']) {
            env.mouse(env.$(`#${id}`), 'click');
        }

        assert.deepEqual(visits, []);
        assert.deepEqual(env.navigations, []);
    });

    test('Ctrl/Meta click and middle click open a new tab', () => {
        const env = setup(markup());
        env.mouse(env.$('#cell'), 'click', {ctrlKey: true});
        env.mouse(env.$('#cell'), 'click', {metaKey: true});
        env.mouse(env.$('#cell'), 'auxclick', {button: 1});
        env.mouse(env.$('#cell'), 'auxclick', {button: 2});

        assert.deepEqual(env.opened, [
            ['http://localhost/items/7', '_blank', 'noopener'],
            ['http://localhost/items/7', '_blank', 'noopener'],
            ['http://localhost/items/7', '_blank', 'noopener'],
        ]);
        assert.deepEqual(env.navigations, []);
    });

    test('clicks in dropdowns and in ARIA widgets of other libraries inside the row keep their behaviour', () => {
        const env = setup(`<table><tbody><tr data-pr-href="/items/7"><td id="cell">Item 7</td><td>
            <div data-pr-dropdown><div role="menu" id="pr-menu"><p id="pr-menu-label">Label</p></div></div>
            <div class="dropdown" data-rose-dropdown><div class="dropdown-menu"><div class="dropdown-divider" id="rose-divider"></div></div></div>
            <div role="combobox" id="combo"><span id="combo-text">Pick</span></div><div role="listbox"><div role="option" id="option">One</div></div>
            <span contenteditable="true" id="editable">text</span><div role="switch" id="switch"></div>
        </td></tr></tbody></table>`);
        const visits = [];
        env.window.Turbo = {visit: (url) => visits.push(url)};
        for (const id of ['pr-menu-label', 'rose-divider', 'combo-text', 'option', 'editable', 'switch']) {
            env.mouse(env.$(`#${id}`), 'click');
        }
        assert.deepEqual(visits, []);

        env.mouse(env.$('#cell'), 'click');
        assert.deepEqual(visits, ['http://localhost/items/7']);
    });

    test('unsafe URLs are ignored', () => {
        const env = setup(markup('javascript:alert(1)'));
        const visits = [];
        env.window.Turbo = {visit: (url) => visits.push(url)};
        env.mouse(env.$('#cell'), 'click');
        env.mouse(env.$('#cell'), 'click', {ctrlKey: true});

        assert.deepEqual(visits, []);
        assert.deepEqual(env.opened, []);
    });
});

describe('dismiss', () => {
    test('removes the closest dismissible element', () => {
        const env = setup('<div data-pr-dismissible id="flash"><p>Saved</p><button type="button" data-pr-dismiss id="close"><svg></svg></button></div><div data-pr-dismissible id="other"></div>');
        env.$('#close svg').dispatchEvent(new env.window.MouseEvent('click', {bubbles: true, cancelable: true}));

        assert.equal(env.$('#flash'), null);
        assert.notEqual(env.$('#other'), null);
    });
});

describe('loading', () => {
    test('including the script twice binds the listeners once', () => {
        const env = setup('<a href="/x" id="link" data-pr-confirm="Sure?">x</a>');
        env.window.eval(SCRIPT);
        env.$('#link').click();

        assert.deepEqual(env.confirms, ['Sure?']);
        assert.equal(typeof env.window.PageRender.init, 'function');
    });

    test('the API and the double-load guard exist even when the first initialisation throws', () => {
        const env = setup('<a href="/x" id="link" data-pr-confirm="Sure?">x</a>', {
            url: 'http://localhost/items#tab=a',
            beforeScript: (window) => {
                window.document.querySelectorAll = () => {
                    throw new Error('broken DOM');
                };
            },
        });
        assert.match(String(env.scriptError), /broken DOM/, 'the error is not swallowed');
        delete env.document.querySelectorAll;

        assert.equal(env.window.PageRender.loaded, true);
        env.window.eval(SCRIPT);
        env.$('#link').click();
        assert.deepEqual(env.confirms, ['Sure?'], 'a second copy binds nothing');
    });

    test('the script has no HTML sinks', () => {
        const sinks = SCRIPT.match(/\.(innerHTML|outerHTML)\s*=|insertAdjacentHTML|createContextualFragment|parseFromString|setHTML|document\.write|\beval\(|new Function/g) ?? [];

        assert.deepEqual(sinks, []);
    });

    test('inline styles are set through CSSOM only (no style attribute text)', () => {
        const writes = SCRIPT.match(/setAttribute\(\s*['"]style['"]|\.cssText\s*=|\.style\s*=[^=]|setAttributeNS\([^)]*style/g) ?? [];

        assert.deepEqual(writes, []);
    });
});
