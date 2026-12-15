/**
 * Builds public/serenitycaresmi-dark.css.
 *
 * Most component CSS (theme file, <style> blocks in views, inline style="") is written
 * with light colours only. This mirrors every colour declaration under `html.dark`,
 * translating light surfaces/borders to dark ones and dark text to light. Every
 * mirrored rule gets the same specificity bump, so the original cascade is preserved.
 *
 * Run after changing styles:  npm run build && node tools/build-dark-css.mjs
 * Hand-written dark fixes live in tools/dark-overrides.css (appended at the end).
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import postcss from 'postcss';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (p) => fs.readFileSync(path.join(root, p), 'utf8');
const walk = (dir) => fs.readdirSync(path.join(root, dir), { withFileTypes: true })
    .flatMap((e) => (e.isDirectory() ? walk(`${dir}/${e.name}`) : [`${dir}/${e.name}`]))
    .sort();

// Printed documents and emails stay light.
const views = walk('resources/views').filter((f) => f.endsWith('.blade.php')
    && !/(^|\/)(emails?|exports?|mail|vendor|pdf|print)(\/|\.blade)|pdf\.blade|-pdf\.|letter\.blade|-document\.blade|theme-boot/.test(f))
    // Standalone documents that never load this stylesheet must not leak their rules into the app.
    .filter((f) => !/<!DOCTYPE|<html[\s>]/i.test(read(f)) || read(f).includes('serenitycaresmi-dark') || f.includes('/layouts/') && !f.includes('marketing'));

/* ---------------- colour handling ---------------- */
const NAMED = { white: '#ffffff', black: '#000000' };
const palette = {}; // Tailwind --color-* variables from the build

function oklchToRgb(L, C, H) {
    const a = C * Math.cos((H * Math.PI) / 180);
    const b = C * Math.sin((H * Math.PI) / 180);
    const l = (L + 0.3963377774 * a + 0.2158037573 * b) ** 3;
    const m = (L - 0.1055613458 * a - 0.0638541728 * b) ** 3;
    const s = (L - 0.0894841775 * a - 1.291485548 * b) ** 3;
    return [4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
        -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
        -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s]
        .map((v) => Math.round(255 * Math.min(1, Math.max(0, v <= 0.0031308 ? 12.92 * v : 1.055 * v ** (1 / 2.4) - 0.055))));
}

function parse(token) {
    let t = token.toLowerCase();
    if (NAMED[t]) t = NAMED[t];
    let m = t.match(/^#([0-9a-f]{3,8})$/);
    if (m) {
        let h = m[1];
        if (h.length < 6) h = [...h].map((c) => c + c).join('');
        return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16)).concat(h.length === 8 ? parseInt(h.slice(6), 16) / 255 : 1);
    }
    const nums = (t.match(/-?[\d.]+%?/g) || []).map((n, i) => ({ v: parseFloat(n), pct: n.endsWith('%'), i }));
    if (t.startsWith('rgb') && nums.length >= 3) return [nums[0].v, nums[1].v, nums[2].v, nums[3] ? (nums[3].pct ? nums[3].v / 100 : nums[3].v) : 1];
    if (t.startsWith('oklch') && nums.length >= 3) return oklchToRgb(nums[0].pct ? nums[0].v / 100 : nums[0].v, nums[1].v, nums[2].v).concat(nums[3] ? (nums[3].pct ? nums[3].v / 100 : nums[3].v) : 1);
    return null;
}

const lum = ([r, g, b]) => {
    const f = (v) => { v /= 255; return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; };
    return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
};

function hsl([r, g, b]) {
    r /= 255; g /= 255; b /= 255;
    const max = Math.max(r, g, b); const min = Math.min(r, g, b); const d = max - min;
    const l = (max + min) / 2;
    if (!d) return [0, 0, l];
    const s = d / (1 - Math.abs(2 * l - 1));
    const h = max === r ? ((g - b) / d + 6) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
    return [h * 60, Math.min(1, s), l];
}

const out = (h, s, l, a) => `hsl(${Math.round(h)} ${Math.round(s * 100)}% ${Math.round(l * 100)}%${a < 1 ? ` / ${+a.toFixed(2)}` : ''})`;
// "Neutral" = white/grey/blue-grey (including the pale greens left over from the old palette).
const isNeutral = (c) => Math.max(c[0], c[1], c[2]) - Math.min(c[0], c[1], c[2]) < (lum(c) > 0.7 ? 16 : 64);

const surface = (c) => {
    const a = c[3] ?? 1;
    const [h, s, l] = hsl(c);
    if (l > 0.8 && (a < 0.3 || (a < 0.55 && l > 0.99))) return null; // translucent white used on dark gradients
    if (lum(c) <= 0.45) return null;
    if (isNeutral(c)) {
        // card, subtle panel, chip / track, strong grey
        const hex = l > 0.99 ? '#121a2b' : l > 0.955 ? '#172136' : l > 0.85 ? '#202b42' : '#2c3852';
        return a < 1 ? hex + Math.round(a * 255).toString(16).padStart(2, '0') : hex;
    }
    if (l > 0.8) return out(h, Math.min(s, 0.45), l > 0.93 ? 0.17 : 0.22, a);
    return null; // saturated brand colour: keep
};

const ink = (c) => {
    const y = lum(c);
    if (y > 0.3) return null;
    const [h, s] = hsl(c);
    const a = c[3] ?? 1;
    if (isNeutral(c)) {
        const v = y < 0.03 ? '#e8ecf5' : y < 0.08 ? '#cbd3e3' : y < 0.2 ? '#a3aec4' : '#8f9ab2';
        return a < 1 ? v + Math.round(a * 255).toString(16).padStart(2, '0') : v;
    }
    return out(h, Math.min(s, 0.75), 0.72, a);
};

const line = (c) => {
    const a = c[3] ?? 1;
    if (lum(c) <= 0.45 || a < 0.3) return null;
    if (isNeutral(c)) return '#28344d';
    const [h, s, l] = hsl(c);
    return l > 0.7 ? out(h, Math.min(s, 0.4), 0.3, a) : null;
};

const COLOR = /#[0-9a-fA-F]{3,8}\b|rgba?\([^()]*\)|oklch\([^()]*\)|\b(?:white|black)\b/g;
const GROUP = (prop) => {
    if (/^background(-color|-image)?$/.test(prop) || /^--tw-gradient-(from|to|via)$/.test(prop)) return 'bg';
    if (prop === 'color' || prop === '-webkit-text-fill-color') return 'text';
    if (/^(border|outline)(-(top|right|bottom|left|block|inline))?(-(start|end))?(-color)?$/.test(prop)) return 'border';
    if (/^(box-shadow|fill|stroke)$/.test(prop)) return 'other';
    if (prop.startsWith('--') && !prop.startsWith('--tw-') && !prop.startsWith('--font')) return 'var';
    return null;
};

const KEEP_VAR = /brand|va-|sidebar|navy/;
const DARK_VAR = 0.3; // custom properties darker than this are text colours and get lightened

/** A dark custom property used as a fill (or as text on a bright fill) keeps its original colour. */
function pinVars(value, vars) {
    return value.replace(/var\((--[\w-]+)(?:,[^()]*)?\)/g, (m, name) => {
        const c = vars[name] && !KEEP_VAR.test(name) && parse(vars[name]);
        if (!c || lum(c) >= DARK_VAR) return m;
        return lum(c) < 0.03 && isNeutral(c) ? '#2c3852' : vars[name];
    });
}

/** Translate one declaration value; returns the (possibly unchanged) value. */
function translate(prop, value, group, keepInk, vars = {}) {
    const pinned = group === 'bg' || (group === 'text' && keepInk) ? pinVars(value, vars) : value;
    const resolved = pinned.replace(/var\((--color-[\w-]+)\)/g, (m, n) => (group !== 'var' && palette[n]) || m);
    let changed = false;
    const result = resolved.replace(COLOR, (token) => {
        const c = parse(token);
        if (!c) return token;
        let next = null;
        if (group === 'bg') next = surface(c);
        else if (group === 'text') next = keepInk ? null : ink(c);
        else if (group === 'border') next = line(c);
        else if (group === 'var') next = lum(c) > 0.7 ? surface(c) : lum(c) < DARK_VAR && !KEEP_VAR.test(prop) ? ink(c) : null;
        else if (prop !== 'box-shadow') next = ink(c);
        if (next === null) return token;
        changed = true;
        return next;
    });
    return changed || pinned !== value ? result : value;
}

/* ---------------- selectors ---------------- */
function darken(selector, guard) {
    return postcss.list.comma(selector).map((raw) => {
        let s = raw.trim();
        if (/(^|[^\\])\.dark\b|dark\\:|::-webkit-scrollbar|^(from|to|\d)/.test(s) || !s) return null;
        // Guard goes on the subject, before any pseudo-element.
        const pe = s.search(/(?<!\\)::|(?<!\\):(before|after)\b/);
        s = pe >= 0 ? s.slice(0, pe) + guard + s.slice(pe) : s + guard;
        if (/^(:root|:host)/.test(s)) return s.replace(/^(:root|:host)/, 'html.dark');
        if (/^html\b/.test(s)) return s.replace(/^html/, 'html.dark');
        return `html.dark ${s}`;
    }).filter(Boolean).join(',');
}

const guardFor = (selector, group) => {
    if (group === 'var' || group === 'other') return '';
    const hover = /(?<!\\):hover/.test(selector) ? 'hover:' : /(?<!\\):focus/.test(selector) ? 'focus:' : '';
    return `:not([class*="dark:${hover}${group}-"])`;
};

/* ---------------- sources ---------------- */
const emitted = [];
const sharedVars = {}; // colour custom properties from the global stylesheets

/**
 * @param css     stylesheet text
 * @param mirror  true: re-emit every colour (keeps cascade); false: only changed ones
 */
function addSource(label, css, mirror, scoped = false) {
    let tree;
    try { tree = postcss.parse(css); } catch (e) { console.warn('skip (parse)', label, e.reason); return; }
    const rules = [];
    const collect = (node, selector, wrappers) => {
        const own = (node.nodes || []).filter((n) => n.type === 'decl');
        if (selector && own.length) rules.push({ selector, wrappers, decls: own });
        for (const child of node.nodes || []) {
            if (child.type === 'rule') {
                const sel = !selector ? child.selector
                    : postcss.list.comma(child.selector).map((c) => (c.includes('&') ? c.replaceAll('&', selector) : `${selector} ${c}`)).join(',');
                collect(child, sel, wrappers);
            } else if (child.type === 'atrule') {
                if (/keyframes|font-face|property|supports/.test(child.name) || (child.name === 'media' && /print/.test(child.params))) continue;
                const wrap = child.name === 'media' ? [...wrappers, `@media ${child.params}`] : wrappers;
                collect(child, selector, wrap);
            }
        }
    };
    collect(tree, '', []);

    // Selectors that already ship their own dark variant keep it.
    const hasDark = new Set();
    for (const r of rules) {
        if (!/(^|[^\\])\.dark\b/.test(r.selector)) continue;
        const base = r.selector.replace(/:where\(\.dark[^)]*\)/g, '').replace(/(^|\s|,)(html)?\.dark\s+/g, '$1').trim();
        r.decls.forEach((d) => hasDark.add(`${base}|${GROUP(d.prop)}`));
    }

    const vars = { ...sharedVars };
    for (const r of rules) {
        for (const d of r.decls) if (GROUP(d.prop) === 'var' && parse(d.value.trim())) vars[d.prop] = d.value.trim();
    }
    if (!scoped) Object.assign(sharedVars, vars);
    const resolveAll = (v) => v.replace(/var\((--[\w-]+)(?:,[^()]*)?\)/g, (m, n) => vars[n] || palette[n] || m);

    const lines = [];
    for (const r of rules) {
        // Bare element selectors in a page <style> block would restyle the whole app.
        if (scoped) {
            r.selector = postcss.list.comma(r.selector).filter((s) => !/^(html|body|\*|[a-z][a-z0-9]*)(::?[\w-]+)?$/.test(s.trim())).join(',');
            if (!r.selector) continue;
        }
        const bg = r.decls.filter((d) => GROUP(d.prop) === 'bg').map((d) => d.value).join(' ');
        // Dark text on a bright brand fill (e.g. cyan button) must stay dark.
        const keepInk = (resolveAll(bg).match(COLOR) || []).map(parse).some((c) => c && lum(c) > 0.25 && surface(c) === null && c[3] > 0.6);
        const groups = new Map();
        for (const d of r.decls) {
            let group = GROUP(d.prop);
            let { prop, value } = d;
            if (group === 'bg' && /url\(/.test(value)) {
                // Shorthand with an image (e.g. select chevron): translate only its colour.
                const colour = prop === 'background' && value.replace(/url\([^)]*\)/g, '').match(COLOR);
                if (!colour) continue;
                [prop, value] = ['background-color', colour[0]];
            }
            if (!group || /url\(/.test(value) || hasDark.has(`${r.selector.trim()}|${group}`)) continue;
            if (/^\.(dark|print)\\:/.test(r.selector)) continue;
            const next = translate(prop, value, group, keepInk, vars);
            if (!mirror && next === value) continue;
            if (group === 'var' && next === value) continue;
            // `!important` rules already beat `dark:` utilities, so they must be translated unguarded.
            const forced = d.important;
            const key = `${group}|${forced ? 1 : 0}`;
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push(`${prop}:${next.replace(/\s*!important/, '')}${d.important ? '!important' : ''}`);
        }
        for (const [key, decls] of groups) {
            const [group, forced] = key.split('|');
            const sel = darken(r.selector, forced === '1' ? '' : guardFor(r.selector, group));
            if (!sel) continue;
            let text = `${sel}{${decls.join(';')}}`;
            for (const w of [...r.wrappers].reverse()) text = `${w}{${text}}`;
            lines.push(text);
        }
    }
    if (lines.length) emitted.push(`/* --- ${label} --- */`, ...lines);
}

// 1. Compiled Tailwind utilities: only the ones that need a different colour.
const assets = path.join(root, 'public/build/assets');
if (!fs.existsSync(assets)) throw new Error('Run "npm run build" first.');
const built = fs.readdirSync(assets).filter((f) => f.endsWith('.css')).sort().map((f) => fs.readFileSync(path.join(assets, f), 'utf8'));
built.forEach((css) => postcss.parse(css).walkDecls(/^--color-/, (d) => { if (parse(d.value)) palette[d.prop] ??= d.value; }));
built.forEach((css, i) => addSource(`utilities ${i + 1}`, css.replace(/--color-[\w-]+:[^;}]+;?/g, ''), false));

// 2. Brand palette, theme file, page <style> blocks: mirror, in the order they load.
const styleBlocks = (file) => [...read(file).matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)]
    .map((m) => m[1].replace(/\{\{--[\s\S]*?--\}\}/g, '').replace(/\{\{[\s\S]*?\}\}|\{!![\s\S]*?!!\}/g, 'inherit').replace(/^\s*@(if|else|elseif|endif|foreach|endforeach|php|endphp)\b.*$/gm, ''))
    .join('\n');
addSource('brand palette', styleBlocks('resources/views/partials/brand-palette.blade.php'), true);
for (const f of ['public/serenitycaresmi-theme.css', 'public/serenitycaresmi-chart.css']) addSource(f, read(f).replace(/@import[^;]+;/g, ''), true);
for (const f of views.filter((v) => !v.endsWith('brand-palette.blade.php'))) {
    const css = styleBlocks(f);
    if (css.trim()) addSource(f, css, true, true);
}

// 3. style="…" attributes with light surfaces or dark text. Besides static attributes, every
//    hex literal in the views and app code is covered, because PHP/JS often build the style.
const decls = new Set();
for (const f of views) {
    for (const [, attr] of read(f).matchAll(/(?<![\w:-])style="([^"]*)"/g)) {
        attr.split(';').filter((d) => d.includes(':') && !/[{}$]/.test(d)).forEach((d) => decls.add(d.trim()));
    }
}
for (const f of [...views, ...walk('app').filter((v) => v.endsWith('.php') && !/Mail|Pdf|Export/.test(v))]) {
    for (const [hex] of read(f).matchAll(/['"]#(?:[0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/g)) {
        ['background', 'background-color', 'color', 'border-color'].forEach((prop) => decls.add(`${prop}:${hex.slice(1).toLowerCase()}`));
    }
}
// Browsers rewrite the whole attribute as "prop: rgb(r, g, b)" once a script touches element.style.
const serialised = (value) => value.replace(COLOR, (t) => {
    const c = parse(t);
    return c ? (c[3] < 1 ? `rgba(${c.slice(0, 3).join(', ')}, ${+c[3].toFixed(2)})` : `rgb(${c.slice(0, 3).join(', ')})`) : t;
});
const inline = new Map();
for (const decl of [...decls].sort((x, y) => x.length - y.length || x.localeCompare(y))) { // longer (more exact) wins
    const [rawProp, ...rest] = decl.split(':');
    const prop = rawProp.trim().toLowerCase();
    const value = rest.join(':').trim();
    const group = value && GROUP(prop);
    if (!group || group === 'var' || group === 'other' || /url\(|!important|["'?{}]/.test(value) || value.includes('\\')) continue; // Blade/JS fragments
    const next = translate(prop, value, group, false);
    if (next === value) continue;
    const forms = [...new Set([`${prop}:${value}`, `${prop}: ${value}`, `${prop}: ${serialised(value)}`])];
    // `color:` must not match `background-color:` / `border-color:`.
    const sel = forms.flatMap((f) => (prop === 'color'
        ? [`[style^="${f}" i]`, `[style*=";${f}" i]`, `[style*="; ${f}" i]`]
        : [`[style*="${f}" i]`])).map((x) => `html.dark ${x}`).join(',');
    inline.set(`${prop}:${value.toLowerCase()}`, `${sel}{${prop}:${next}!important}`);
}
emitted.push('/* --- inline style attributes --- */', ...inline.values());

emitted.push('/* --- hand-written overrides (tools/dark-overrides.css) --- */', read('tools/dark-overrides.css'));
const header = '/* GENERATED by tools/build-dark-css.mjs — do not edit by hand. */\n';
fs.writeFileSync(path.join(root, 'public/serenitycaresmi-dark.css'), header + emitted.join('\n') + '\n');
console.log('rules', emitted.length, 'bytes', fs.statSync(path.join(root, 'public/serenitycaresmi-dark.css')).size);
