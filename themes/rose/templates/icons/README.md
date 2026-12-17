Icons of the Rose UI theme: generated, do not edit. `bin/build-rose-icons.mjs` (run by `npm run build:css`, checked by
`npm run check:css`) writes one `<name>.svg.twig` per Rose UI icon (`themes/rose/vendor/rose-ui/icons/svg`, MIT) and one per
built-in bundle icon (`templates/icons/`), drawn with the Rose UI icon of the same name or of `ALIASES` in the script
(`edit` → `pencil`, `close` → `x`, `warning` → `alert-triangle`, `dots` → `ellipsis`, `sort` → `arrow-up-down`,
`sort-asc` → `arrow-up`, `sort-desc` → `arrow-down`).

So `->icon('pencil')`, `->icon('history')` and the other Rose UI names work in this theme (in the other themes they do not
exist: add `templates/bundles/PageRenderBundle/icons/<name>.svg.twig` in the application to use them everywhere).
An application replaces one icon with `templates/bundles/PageRenderBundle/icons/<name>.svg.twig` (contract:
`templates/components/icons.html.twig`).
