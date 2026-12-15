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
    window.eval(SCRIPT);
    const document = window.document;

    return {
        window,
        document,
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

const tabs = (id, {hash = false, error = null, orientation = 'horizontal', selected = 'a', inner = ''} = {}) => `
<div data-pr-tabs id="${id}"${hash ? ' data-pr-tabs-hash' : ''}>
  <div role="tablist" aria-label="Tabs" aria-orientation="${orientation}">
    ${['a', 'b', 'c'].map((tab) => `<button type="button" role="tab" id="${id}-tab-${tab}" aria-controls="${id}-panel-${tab}" aria-selected="${tab === selected}" tabindex="${tab === selected ? 0 : -1}" data-pr-tab="${tab}"${tab === error ? ' data-pr-tab-error' : ''}>${tab}</button>`).join('')}
    <a role="tab" href="/elsewhere" id="${id}-link">Link tab</a>
  </div>
  ${['a', 'b', 'c'].map((tab) => `<div role="tabpanel" id="${id}-panel-${tab}" aria-labelledby="${id}-tab-${tab}" data-pr-tab-panel="${tab}" tabindex="0"${tab === selected ? '' : ' hidden'}>
    <a class="page-link" href="/items?page=3">next</a><a class="anchor-link" href="#top">top</a><a class="external-link" href="https://example.com/x">ext</a>
    ${tab === 'b' ? inner : ''}<input class="field" name="${id}-${tab}" required>
  </div>`).join('')}
</div>`;

function state(env, id) {
    return {
        selected: env.$$(`#${id} > [role=tablist] [data-pr-tab]`).filter((tab) => tab.getAttribute('aria-selected') === 'true').map((tab) => tab.dataset.prTab),
        tabindex: env.$$(`#${id} > [role=tablist] [data-pr-tab]`).map((tab) => tab.getAttribute('tabindex')),
        visible: env.$$(`#${id} > [data-pr-tab-panel]`).filter((panel) => !panel.hidden).map((panel) => panel.dataset.prTabPanel),
    };
}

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

    test('Turbo snapshot closes the open menu', () => {
        const env = setup(dropdown('d'));
        env.$('#d-toggle').click();
        env.document.dispatchEvent(new env.window.Event('turbo:before-cache'));

        assert.ok(!isOpen(env, 'd'));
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
});

describe('collections', () => {
    const escape = (html) => html.replaceAll('&', '&amp;').replaceAll('"', '&quot;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
    const item = (name) => `<div data-pr-collection-item><input name="tags[${name}][label]" id="tags_${name}_label"><button type="button" data-pr-collection-remove>Remove</button></div>`;
    const collection = (prototype, {index = 2, extra = '', name = '__name__'} = {}) => `
<div data-pr-collection id="c" data-prototype="${escape(prototype)}" data-prototype-name="${name}" data-index="${index}">
  <p data-pr-collection-empty hidden>No items</p>
  <div data-pr-collection-items>${item(0)}${item(1)}</div>
  ${extra}
  <button type="button" data-pr-collection-add id="add">Add</button>
</div>`;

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
    });

    test('a prototype without an item wrapper is wrapped', () => {
        const env = setup(collection('<input name="tags[__name__]">'));
        env.$('#add').click();

        const last = env.$$('#c [data-pr-collection-items] > *').at(-1);
        assert.ok(last.hasAttribute('data-pr-collection-item'));
        assert.equal(last.querySelector('input').name, 'tags[2]');
    });

    test('prototype scripts are not executed', () => {
        const env = setup(collection('<div data-pr-collection-item><script>window.pwned = true;</script><img src="x" alt=""></div>'), {runScripts: 'dangerously'});
        env.$('#add').click();

        assert.equal(env.window.pwned, undefined);
        assert.equal(env.$$('#c [data-pr-collection-item]').length, 3);
    });

    test('remove deletes the closest item and moves the focus to the add button', () => {
        const env = setup(collection(item('__name__')));
        env.$$('#c [data-pr-collection-remove]')[0].click();

        assert.deepEqual(env.$$('#c input').map((input) => input.name), ['tags[1][label]']);
        assert.equal(env.document.activeElement.id, 'add');
        env.$$('#c [data-pr-collection-remove]')[0].click();
        assert.equal(env.$('#c [data-pr-collection-empty]').hidden, false, 'the empty message is shown');
        env.$('#add').click();
        assert.equal(env.$('#c [data-pr-collection-empty]').hidden, true);
        assert.equal(env.$('#c input').name, 'tags[2][label]', 'indexes are never reused');
    });

    test('nested collections use their own prototype and index', () => {
        const innerItem = '<div data-pr-collection-item><input name="tags[__name__][x][__inner__]"></div>';
        const inner = `<div data-pr-collection id="inner" data-prototype="${escape(innerItem)}" data-prototype-name="__inner__" data-index="0"><div data-pr-collection-items></div><button type="button" data-pr-collection-add id="inner-add">Add inner</button></div>`;
        const env = setup(collection(item('__name__'), {extra: inner}));
        env.$('#inner-add').click();
        env.$('#inner-add').click();

        assert.deepEqual(env.$$('#inner input').map((input) => input.name), ['tags[__name__][x][0]', 'tags[__name__][x][1]']);
        assert.equal(env.$('#c').dataset.index, '2', 'the outer collection is untouched');
        assert.equal(env.$$('#c > [data-pr-collection-items] > [data-pr-collection-item]').length, 2);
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

    test('the script has no inline HTML sinks other than the collection prototype', () => {
        const sinks = SCRIPT.match(/\.(innerHTML|outerHTML)\s*=|insertAdjacentHTML|document\.write|\beval\(|new Function/g) ?? [];

        assert.deepEqual(sinks, ['.innerHTML =']);
    });
});
