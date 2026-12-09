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

// Custom type values (custom type values design, "Browser acceptance"): computed styles on the type
// page (scripts/build-custom-values-fixtures). Each case is its own block, found by its block id on
// the stage and by its place on the published page; the 20px parents and 30px paragraphs come from
// the page's proof-context style, never from the element under test.
const TYPE_FRAGMENT = path.join(__dirname, '..', 'fixtures', 'custom-values', 'type-fragment.json');
const px = (value) => parseFloat(value);

/**
 * The type page's cases, each found by its own custom value rather than its place on the page; no
 * first() or nth(), so a selector that matched two elements would fail (Playwright's strict mode).
 */
const TYPE_CASES = {
  size: '.thallo-block-rich_text[style*="--t-custom-size:2em"]',
  marker: '.thallo-block-feature__marker[style*="--t-custom-msize:2em"]',
  unitless: '.thallo-block-rich_text[style*="--t-custom-leading:1.4"]',
  fixed: '.thallo-block-rich_text[style*="--t-custom-leading:24px"]',
  'tracking-em': '.thallo-block-rich_text[style*="--t-custom-tracking:-0.02em"]',
  'tracking-px': '.thallo-block-rich_text[style*="--t-custom-tracking:-1px"]',
};
const typeCase = (page, name) => {
  if (!TYPE_CASES[name]) throw new Error(`no type case ${name}`);
  return page.locator('main').locator(TYPE_CASES[name]);
};
const style = (locator, property) => locator.evaluate((el, p) => getComputedStyle(el)[p], property);
const parentStyle = (locator, property) =>
  locator.evaluate((el, p) => getComputedStyle(el.parentElement)[p], property);

test.describe('type, published', () => {
  test.beforeEach(async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 800 });
    await page.goto(`${DIR}/type-public.html`);
  });

  test('a 2em size under a 20px parent is 40px', async ({ page }) => {
    const size = typeCase(page, 'size');
    expect(await parentStyle(size, 'fontSize')).toBe('20px');
    expect(await style(size, 'fontSize')).toBe('40px');
  });

  test('a 2em marker under a 20px parent is 40px', async ({ page }) => {
    const marker = typeCase(page, 'marker');
    expect(await parentStyle(marker, 'fontSize')).toBe('20px');
    expect(await style(marker, 'fontSize')).toBe('40px');
  });

  test('a number badge grows with its custom size and holds its number', async ({ page }) => {
    const box = await typeCase(page, 'marker').evaluate((el) => ({
      height: el.getBoundingClientRect().height,
      width: el.getBoundingClientRect().width,
      clientHeight: el.clientHeight,
      scrollHeight: el.scrollHeight,
      font: parseFloat(getComputedStyle(el).fontSize),
    }));
    // The default badge's proportion: a 2.5rem box for 0.875rem text.
    expect(box.height).toBeCloseTo(2.85 * box.font, 0);
    expect(box.width).toBeGreaterThanOrEqual(box.height - 0.5);
    expect(box.scrollHeight).toBeLessThanOrEqual(box.clientHeight);
  });

  test('a unitless line height follows a larger descendant', async ({ page }) => {
    const paragraph = typeCase(page, 'unitless').locator('p');
    expect(await style(paragraph, 'fontSize')).toBe('30px');
    expect(await style(paragraph, 'lineHeight')).toBe('42px');
  });

  test('a px line height stays fixed on a larger descendant', async ({ page }) => {
    const paragraph = typeCase(page, 'fixed').locator('p');
    expect(await style(paragraph, 'fontSize')).toBe('30px');
    expect(await style(paragraph, 'lineHeight')).toBe('24px');
  });

  test('a negative letter spacing applies, in em and in px', async ({ page }) => {
    const em = typeCase(page, 'tracking-em');
    expect(await style(em, 'fontSize')).toBe('20px');
    expect(px(await style(em, 'letterSpacing'))).toBeCloseTo(-0.4, 3);
    expect(await style(typeCase(page, 'tracking-px'), 'letterSpacing')).toBe('-1px');
  });
});

test.describe('type, stage', () => {
  test('a swap to a preset clears the custom letter spacing', async ({ page }) => {
    const message = JSON.parse(fs.readFileSync(TYPE_FRAGMENT, 'utf8'));
    await page.setViewportSize({ width: 1024, height: 800 });
    await page.goto(`${DIR}/type-stage.html`);
    await page.evaluate((nonce) => {
      window.__replies = [];
      window.addEventListener('message', (e) => {
        if (e.data && e.data.type === 'thallo:stage-refreshed') window.__replies.push(e.data);
      });
      window.postMessage({ type: 'thallo:canvas-hello', nonce }, window.location.origin);
    }, NONCE);
    const target = () => page.locator('[data-thallo-block="cvtrackpx001"] .thallo-block-rich_text').first();
    expect(await style(target(), 'letterSpacing')).toBe('-1px');

    await page.evaluate(
      ({ nonce, message }) => {
        window.postMessage({ ...message, nonce, refresh_id: 'custom-type-1' }, window.location.origin);
      },
      { nonce: NONCE, message },
    );
    await expect.poll(() => page.evaluate(() => window.__replies.length)).toBeGreaterThan(0);
    expect((await page.evaluate(() => window.__replies[0])).mode).toBe('patched');

    const state = await target().evaluate((node) => ({
      style: node.getAttribute('style') || '',
      classes: node.className,
      size: parseFloat(getComputedStyle(node).fontSize),
      spacing: parseFloat(getComputedStyle(node).letterSpacing),
    }));
    expect(state.style).not.toContain('--t-custom-tracking');
    expect(state.classes).not.toContain('t-tracking-custom');
    expect(state.classes).toContain('t-tracking-wide');
    expect(state.spacing).toBeCloseTo(0.05 * state.size, 3);
  });
});
