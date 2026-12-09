// Custom style values (custom style values spec §6): a typed length lands on the element that
// carries it and on no other, per breakpoint, and a stage swap that replaces it with a preset clears
// it without reloading the stage. The pages are real renders (scripts/build-custom-values-fixtures):
// published, and on the canvas stage with the real preview bridge, driven with the fragments
// message the editor posts after an accepted apply.
'use strict';

const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');

const DIR = '/tools/runtime-browser/fixtures/custom-values';
const FRAGMENT = path.join(__dirname, '..', 'fixtures', 'custom-values', 'fragment.json');
const NONCE = 'custom-values-proof';

// The Containers in document order — the same on both pages (the published page carries no block
// ids, the stage wraps each block): the outer one, the one inside it, the padded one.
const OUTER = 0;
const INNER = 1;
const PADDED = 2;
const container = (page, i) => page.locator('main .thallo-block-container').nth(i);
const computed = (page, i, property) => container(page, i).evaluate((el, p) => getComputedStyle(el)[p], property);

test.describe('published', () => {
  test('a custom minimum height sits on its container and not on the one inside it', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 800 });
    await page.goto(`${DIR}/public.html`);
    expect(await computed(page, OUTER, 'minHeight')).toBe('420px');
    expect(await computed(page, INNER, 'minHeight')).not.toBe('420px');
  });

  test('a custom padding follows the breakpoint', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto(`${DIR}/public.html`);
    expect(await computed(page, PADDED, 'paddingTop')).toBe('8px');
    await page.setViewportSize({ width: 1024, height: 800 });
    await expect.poll(() => computed(page, PADDED, 'paddingTop')).toBe('40px');
  });
});

test.describe('stage', () => {
  test('a swap to a preset clears the custom value without reloading the stage', async ({ page }) => {
    const message = JSON.parse(fs.readFileSync(FRAGMENT, 'utf8'));
    await page.setViewportSize({ width: 1024, height: 800 });
    await page.goto(`${DIR}/stage.html`);
    // The bridge posts to its parent; on a top-level page that is this window.
    await page.evaluate((nonce) => {
      window.__marker = 1;
      window.__replies = [];
      window.addEventListener('message', (e) => {
        if (e.data && e.data.type === 'thallo:stage-refreshed') window.__replies.push(e.data);
      });
      window.postMessage({ type: 'thallo:canvas-hello', nonce }, window.location.origin);
    }, NONCE);
    const navigations = await page.evaluate(() => performance.getEntriesByType('navigation').length);
    expect(await computed(page, OUTER, 'minHeight')).toBe('420px');

    await page.evaluate(
      ({ nonce, message }) => {
        window.postMessage({ ...message, nonce, refresh_id: 'custom-values-1' }, window.location.origin);
      },
      { nonce: NONCE, message },
    );

    await expect.poll(() => page.evaluate(() => window.__replies.length)).toBeGreaterThan(0);
    const reply = await page.evaluate(() => window.__replies[0]);
    expect(reply.refresh_id).toBe('custom-values-1');
    expect(reply.mode).not.toBe('reload');
    expect(reply.mode).toBe('patched');

    expect(await page.evaluate(() => window.__marker)).toBe(1);
    expect(await page.evaluate(() => performance.getEntriesByType('navigation').length)).toBe(navigations);

    // The swapped-in root is the stage's wrapper for the outer Container.
    expect(await page.locator('[data-thallo-block="cvouter00001"] .thallo-block-container').first().evaluate(
      (el) => el === document.querySelector('main .thallo-block-container'),
    )).toBe(true);
    const state = await container(page, OUTER).evaluate((node) => ({
      style: node.getAttribute('style') || '',
      classes: node.className,
    }));
    expect(state.style).not.toContain('--t-custom-minh');
    expect(state.classes).not.toContain('t-minh-custom');
    const half = await page.evaluate(() => `${window.innerHeight / 2}px`);
    expect(await computed(page, OUTER, 'minHeight')).toBe(half);
  });
});
