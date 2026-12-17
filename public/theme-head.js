/*!
 * PageRender theme head script: load it synchronously in <head>, before the stylesheets (no defer, no async).
 * Applies the stored colour scheme ("rose:theme" in localStorage: light|dark) or the system preference to
 * <html data-theme>, and the stored Rose UI style ("rose:style": petal|rail) and sidebar state ("rose:sidebar").
 * The storage keys are those of the Rose UI theme/style/sidebar switchers, so their choice survives reloads.
 * Logic of Rose UI headScript (https://github.com/Ivan08/rose-ui, MIT, (c) 2026 Ivan08 and Rose UI contributors),
 * shipped as a file so pages work under a Content Security Policy without 'unsafe-inline'.
 */
(function () {
    try {
        var d = document.documentElement, s = localStorage, t = s.getItem('rose:theme');
        if (t !== 'light' && t !== 'dark') t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        d.dataset.theme = t;
        var y = s.getItem('rose:style');
        if (d.dataset.style) d.setAttribute('data-style-config', d.dataset.style);
        var b = s.getItem('rose:sidebar');
        if (d.dataset.style && (y === 'petal' || y === 'rail') && y !== d.dataset.style) {
            d.dataset.style = y;
            if (!b) b = y === 'rail' ? 'collapsed' : 'expanded';
        }
        if (b === 'collapsed') d.dataset.sidebar = 'collapsed';
        else if (b === 'expanded') delete d.dataset.sidebar;
    } catch (e) {}
})();
