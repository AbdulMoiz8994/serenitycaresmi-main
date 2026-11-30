import { Buffer } from 'node:buffer';
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const svgPath = resolve(root, 'public/images/serenity-cares-logo.svg');
const svg = readFileSync(svgPath);

function pngSize(png) {
    return {
        width: png.readUInt32BE(16),
        height: png.readUInt32BE(20),
    };
}

function pngsToIco(pngs) {
    const count = pngs.length;
    const headerSize = 6 + 16 * count;
    let offset = headerSize;
    const entries = pngs.map((png) => {
        const { width, height } = pngSize(png);
        const entry = {
            width: width >= 256 ? 0 : width,
            height: height >= 256 ? 0 : height,
            size: png.length,
            offset,
            png,
        };
        offset += png.length;
        return entry;
    });

    const buf = Buffer.alloc(offset);
    buf.writeUInt16LE(0, 0);
    buf.writeUInt16LE(1, 2);
    buf.writeUInt16LE(count, 4);

    let cursor = 6;
    for (const entry of entries) {
        buf.writeUInt8(entry.width, cursor);
        buf.writeUInt8(entry.height, cursor + 1);
        buf.writeUInt8(0, cursor + 2);
        buf.writeUInt8(0, cursor + 3);
        buf.writeUInt16LE(1, cursor + 4);
        buf.writeUInt16LE(32, cursor + 6);
        buf.writeUInt32LE(entry.size, cursor + 8);
        buf.writeUInt32LE(entry.offset, cursor + 12);
        entry.png.copy(buf, entry.offset);
        cursor += 16;
    }

    return buf;
}

async function renderWithResvg() {
    const require = createRequire(import.meta.url);
    const { Resvg } = require('@resvg/resvg-js');

    return (size) => {
        const resvg = new Resvg(svg, {
            fitTo: { mode: 'width', value: size },
            background: '#ffffff',
        });
        return Buffer.from(resvg.render().asPng());
    };
}

async function renderWithPlaywright() {
    const { chromium } = await import('playwright');
    const browser = await chromium.launch();
    const svgMarkup = svg.toString('utf8');

    const render = async (size) => {
        const page = await browser.newPage({
            viewport: { width: size, height: size },
            deviceScaleFactor: 1,
        });
        await page.setContent(`<!DOCTYPE html>
<html>
<head>
<style>
  html, body { margin: 0; padding: 0; width: ${size}px; height: ${size}px; overflow: hidden; background: #ffffff; }
  svg { width: ${size}px; height: ${size}px; display: block; }
</style>
</head>
<body>${svgMarkup}</body>
</html>`);
        const png = await page.screenshot({ type: 'png', omitBackground: false });
        await page.close();
        return Buffer.from(png);
    };

    render.close = () => browser.close();
    return render;
}

const render = await (async () => {
    try {
        return await renderWithResvg();
    } catch {
        console.log('resvg not available, falling back to Playwright');
        return await renderWithPlaywright();
    }
})();

const png16 = await render(16);
const png32 = await render(32);
const png48 = await render(48);
const png180 = await render(180);

writeFileSync(resolve(root, 'public/apple-touch-icon.png'), png180);
writeFileSync(resolve(root, 'public/favicon.ico'), pngsToIco([png16, png32, png48]));
writeFileSync(resolve(root, 'public/favicon.svg'), svg);

if (typeof render.close === 'function') {
    await render.close();
}

console.log('Wrote public/favicon.svg, public/favicon.ico, and public/apple-touch-icon.png');
