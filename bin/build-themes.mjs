#!/usr/bin/env node
/*
 * Builds the prebuilt theme assets shipped in public/ (served as bundles/pagerender/... after assets:install):
 *
 *     public/themes/<theme>.css    Tailwind CSS v4 build of themes/<theme>/build.css (minified)
 *     public/themes/rose-fonts.css @font-face rules of the Rose UI fonts (Manrope, Lora, Onest; SIL OFL 1.1)
 *     public/themes/fonts/*        the woff2 files (latin, latin-ext, cyrillic, cyrillic-ext) and their licenses
 *
 *     npm run build:css            # build everything
 *     npm run build:css -- --check # build into a temporary directory and fail when public/ is out of date
 *
 * Needs the dev dependencies of package.json (npm install): @tailwindcss/cli, tailwindcss, @fontsource-variable/*.
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const THEMES = ['rose', 'tailadmin', 'tailwind'];
const FONTS = [
    { pkg: 'manrope', family: 'Manrope Variable', css: ['index.css'] },
    { pkg: 'lora', family: 'Lora Variable', css: ['index.css'] },
    { pkg: 'onest', family: 'Onest Variable', css: ['index.css'] },
];
const SUBSETS = ['latin', 'latin-ext', 'cyrillic', 'cyrillic-ext'];

const check = process.argv.includes('--check');
const out = check ? fs.mkdtempSync(path.join(os.tmpdir(), 'page-render-themes-')) : path.join(ROOT, 'public');
const pkg = (name) => JSON.parse(fs.readFileSync(path.join(ROOT, 'node_modules', name, 'package.json'), 'utf8'));
const rose = Object.fromEntries(
    fs.readFileSync(path.join(ROOT, 'themes/rose/vendor/rose-ui/UPSTREAM'), 'utf8')
        .split('\n').filter(Boolean).map((line) => line.split(/:\s(.*)/s).slice(0, 2)),
);
const tailwind = pkg('tailwindcss').version;

const banners = {
    rose: `/*! PageRender theme "rose" | Rose UI ${rose.version} (${rose.commit.slice(0, 7)}) MIT License (c) 2026 Ivan08 and Rose UI contributors | Tailwind CSS v${tailwind} MIT License (c) Tailwind Labs, Inc. */`,
    tailadmin: `/*! PageRender theme "tailadmin" | TailAdmin design tokens MIT License (c) TailAdmin | Tailwind CSS v${tailwind} MIT License (c) Tailwind Labs, Inc. */`,
    tailwind: `/*! PageRender theme "tailwind" | Tailwind CSS v${tailwind} MIT License (c) Tailwind Labs, Inc. */`,
};

fs.mkdirSync(path.join(out, 'themes/fonts'), { recursive: true });

for (const theme of THEMES) {
    const target = path.join(out, 'themes', `${theme}.css`);
    execFileSync(path.join(ROOT, 'node_modules/.bin/tailwindcss'), ['-i', path.join(ROOT, 'themes', theme, 'build.css'), '-o', target, '--minify'], {
        cwd: ROOT,
        stdio: ['ignore', 'ignore', 'inherit'],
    });
    const css = fs.readFileSync(target, 'utf8').replace(/^\/\*![^*]*\*+(?:[^/*][^*]*\*+)*\/\s*/, '');
    fs.writeFileSync(target, `${banners[theme]}\n${css.trimEnd()}\n`);
}

// Rose UI fonts: only the latin and cyrillic subsets, upright (Rose UI uses no italics).
let fontCss = '/*! PageRender: web fonts of the Rose UI theme (@fontsource-variable). Manrope, Lora, Onest: SIL Open Font License 1.1, see fonts/LICENSE-*.txt */\n';
for (const font of FONTS) {
    const dir = path.join(ROOT, 'node_modules/@fontsource-variable', font.pkg);
    const version = pkg(`@fontsource-variable/${font.pkg}`).version;
    for (const file of font.css) {
        const source = fs.readFileSync(path.join(dir, file), 'utf8');
        for (const block of source.split(/(?=\/\* [a-z0-9-]+ \*\/)/)) {
            const name = /\/\* ([a-z0-9-]+) \*\//.exec(block)?.[1];
            const subset = name && SUBSETS.find((s) => name === `${font.pkg}-${s}-wght-normal`);
            if (!subset) {
                continue;
            }
            const woff = `${font.pkg}-${subset}-wght-normal.woff2`;
            fs.copyFileSync(path.join(dir, 'files', woff), path.join(out, 'themes/fonts', woff));
            fontCss += block.replace(`./files/${woff}`, `./fonts/${woff}`).trim() + '\n';
        }
    }
    fs.writeFileSync(
        path.join(out, `themes/fonts/LICENSE-${font.pkg}.txt`),
        `${font.family} (@fontsource-variable/${font.pkg} ${version})\n\n` + fs.readFileSync(path.join(dir, 'LICENSE'), 'utf8'),
    );
}
fs.writeFileSync(path.join(out, 'themes/rose-fonts.css'), fontCss);

if (check) {
    const list = (dir) => fs.readdirSync(dir, { recursive: true }).filter((f) => fs.statSync(path.join(dir, f)).isFile()).sort();
    const built = list(path.join(out, 'themes'));
    const shipped = fs.existsSync(path.join(ROOT, 'public/themes')) ? list(path.join(ROOT, 'public/themes')) : [];
    const stale = built.filter((f) => !shipped.includes(f) || !fs.readFileSync(path.join(out, 'themes', f)).equals(fs.readFileSync(path.join(ROOT, 'public/themes', f))));
    const extra = shipped.filter((f) => !built.includes(f));
    fs.rmSync(out, { recursive: true, force: true });
    if (stale.length || extra.length) {
        console.error(`public/themes is out of date (run npm run build:css): ${[...stale, ...extra].join(', ')}`);
        process.exit(1);
    }
    console.log('public/themes is up to date');
} else {
    for (const theme of THEMES) {
        const size = fs.statSync(path.join(out, 'themes', `${theme}.css`)).size;
        console.log(`public/themes/${theme}.css ${(size / 1024).toFixed(1)} KiB`);
    }
}
