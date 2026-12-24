// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * What audit.mjs and stress.mjs share: waiting for the theme's stylesheet, checking that a visit measured what it was
 * meant to measure, and telling the findings already known to come from core from the new ones.
 *
 * @copyright  2026 Ayoze de Paz
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {request} from 'playwright';
import fs from 'node:fs';

/**
 * Right after a cache purge Moodle serves Boost's precompiled CSS while it compiles the theme: measuring then would
 * audit the wrong stylesheet. Wait until the served stylesheet is the theme's own.
 *
 * @param {string} base
 */
export async function waitForThemeCss(base) {
    const api = await request.newContext();
    try {
        for (let i = 0; i < 60; i++) {
            try {
                const html = await (await api.get(base + '/login/index.php')).text();
                const href = (html.match(/href="([^"]*\/theme\/styles\.php\/[^"]+)"/) || [])[1];
                if (href && (await (await api.get(href.replace(/&amp;/g, '&'))).text()).includes('.ct-login-grid')) {
                    return;
                }
            } catch (e) {
                // The built-in PHP server drops connections under load: try again.
            }
            await new Promise((r) => setTimeout(r, 5000));
        }
        throw new Error('The theme stylesheet was not served after 5 minutes');
    } finally {
        await api.dispose();
    }
}

/**
 * Wait until a change of text size or spacing has reached every element. With reduced motion the transitions last next to
 * nothing, but each level of the page starts its own when its parent changes: it takes about a second, more under load,
 * and measuring earlier sees text that is only half enlarged.
 *
 * @param {import('playwright').Page} page
 */
export async function settle(page) {
    let previous = '';
    for (let i = 0, still = 0; i < 100 && (still < 5 || i < 10); i++) {
        await page.waitForTimeout(100);
        const state = await page.evaluate(() => [document.getAnimations().filter((a) => a.playState === 'running' &&
            a.effect?.getComputedTiming().iterations !== Infinity).length, document.documentElement.scrollHeight,
        document.documentElement.scrollWidth].join());
        still = state === previous && state.startsWith('0,') ? still + 1 : 0;
        previous = state;
    }
}

/**
 * Why a visit did not measure the page or the colour mode it was meant to, or null when it did. A redirect used to
 * pass unnoticed: the site home was measured as a second personal area.
 *
 * @param {import('playwright').Page} page Just loaded, before any action.
 * @param {string} url The path asked for.
 * @param {string} mode The value of --mode; checked when it names light or dark.
 * @returns {Promise<string|null>}
 */
export async function wrongPage(page, url, mode) {
    const strip = (path) => path.replace(/index\.php$/, '');
    const landed = strip(new URL(page.url()).pathname);
    const base = new URL(page.url()).origin;
    const asked = strip(new URL(url, base).pathname);
    if (!landed.endsWith(asked)) {
        return `asked for ${asked} and landed on ${landed}`;
    }
    const expected = (mode.match(/dark|light/) || [])[0];
    const actual = await page.evaluate(() => document.documentElement.getAttribute('data-bs-theme') || 'light');
    return expected && expected !== actual ? `--mode=${mode} but the page is ${actual}` : null;
}

const known = JSON.parse(fs.readFileSync(new URL('known-core.json', import.meta.url), 'utf8'));

/**
 * The id of the known core defect that explains a finding, or null when the finding is new.
 *
 * @param {object} finding
 * @param {string} finding.page Page id.
 * @param {string} finding.check overflow, axe:<rule>, target-24, error, clipped...
 * @param {number} [finding.width] Viewport width.
 * @param {number} [finding.size] Pixels of overflow.
 * @param {string} [finding.text] Description of the finding.
 * @returns {string|null}
 */
export function knownDefect({page, check, width = 0, size = 0, text = ''}) {
    const match = known.find((k) => k.check === check && (!k.pages || k.pages.includes(page)) &&
        (!k.maxWidth || width <= k.maxWidth) && (!k.maxSize || size <= k.maxSize) && (!k.text || text.includes(k.text)));
    return match ? match.id : null;
}
