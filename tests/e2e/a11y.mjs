// Accessibility check (axe-core, WCAG 2.1 A and AA) of the public pages, in both languages, at phone and desktop
// width. Fails on any violation; prints each rule with the elements it found.
//
//   npm run test:a11y                       against http://127.0.0.1:8000
//   BASE_URL=http://127.0.0.1:8001 npm run test:a11y
//   CHROME_PATH=/path/to/chrome             use an installed Chrome instead of Playwright's Chromium
import { chromium } from 'playwright-core';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const AXE = require.resolve('axe-core/axe.min.js');
const BASE = (process.env.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');

const PATHS = [
    '/', '/products', '/products/lobster', '/products/lobsters-crabs', '/company', '/news', '/photo-credits', '/this-page-does-not-exist',
    '/id', '/id/produk', '/id/produk/lobster', '/id/perusahaan', '/id/berita', '/id/kredit-foto',
];
// a species page and a news article: the first one linked from these pages (the content differs per site)
const FOUND = [['/products/lobsters-crabs', '.spec-card a'], ['/news', 'main a[href*="/news/"]']];
const VIEWPORTS = [{ width: 390, height: 844 }, { width: 1366, height: 900 }];

const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || undefined, headless: true });
let failures = 0;

for (const viewport of VIEWPORTS) {
    // reduced motion: every reveal is shown at once, so contrast is measured on the final colours
    const context = await browser.newContext({ viewport, reducedMotion: 'reduce' });
    const page = await context.newPage();

    const paths = [...PATHS];
    for (const [from, selector] of FOUND) {
        await page.goto(BASE + from, { waitUntil: 'domcontentloaded' });
        const found = await page.$eval(selector, (a) => new URL(a.href).pathname).catch(() => null);
        if (found) paths.push(found);
    }

    for (const path of paths) {
        const url = BASE + path;
        await page.goto(url, { waitUntil: 'load' });
        await page.addScriptTag({ path: AXE });
        const violations = await page.evaluate(async () => {
            const result = await window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] } });
            const found = result.violations.map((v) => ({ id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.slice(0, 5).map((n) => n.target.join(' ') + (n.any[0]?.message ? ' — ' + n.any[0].message : '')) }));
            // reflow (WCAG 1.4.10): nothing may push the page sideways
            const wide = document.documentElement.scrollWidth - window.innerWidth;
            if (wide > 1) {
                const culprits = [...document.querySelectorAll('body *')].filter((e) => e.getBoundingClientRect().right > window.innerWidth + 1 && getComputedStyle(e).position !== 'fixed').slice(0, 5);
                found.push({ id: 'reflow', impact: 'serious', help: `The page scrolls sideways by ${wide}px`, nodes: culprits.map((e) => e.tagName.toLowerCase() + (e.className && typeof e.className === 'string' ? '.' + e.className.trim().split(/\s+/).join('.') : '')) });
            }
            return found;
        });

        const label = `${viewport.width}px ${path}`;
        if (violations.length === 0) {
            console.log(`ok    ${label}`);
            continue;
        }
        failures += violations.length;
        console.log(`FAIL  ${label}`);
        for (const v of violations) {
            console.log(`      [${v.impact}] ${v.id}: ${v.help}`);
            v.nodes.forEach((n) => console.log(`        ${n}`));
        }
    }
    await context.close();
}

await browser.close();
if (failures > 0) {
    console.error(`\n${failures} accessibility rule(s) failed`);
    process.exit(1);
}
console.log('\nno accessibility violations');
