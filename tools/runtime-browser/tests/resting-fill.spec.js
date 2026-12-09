// Resting fills (gradient backgrounds spec, "No From"): a gradient — and Background Opacity —
// starts from the element's own resting fill, which the theme names in --t-surface-default. It is
// always a colour (color-mix() takes no image), and a transparent variant clears it, so the base
// card's opaque fill never survives onto a ghost card. The page is a real render
// (scripts/build-custom-values-fixtures, fill-public.html). A probe rule reads the variable through
// a colour property, which the browser computes to rgb(): the fallback shows where none is declared.
'use strict';

const { test, expect } = require('@playwright/test');

const PAGE = '/tools/runtime-browser/fixtures/custom-values/fill-public.html';
const UNSET = 'rgb(1, 2, 3)';
const PROBE = `.thallo-block-card, .thallo-block-hero { outline-color: var(--t-surface-default, ${UNSET}); }`;

async function probe(page, selector) {
  return page.locator(selector).first().evaluate((el) => {
    const style = getComputedStyle(el);
    return { named: style.outlineColor, fill: style.backgroundColor, image: style.backgroundImage };
  });
}

test.beforeEach(async ({ page }) => {
  await page.goto(PAGE);
  await page.addStyleTag({ content: PROBE });
});

test('a soft card names its own fill', async ({ page }) => {
  const card = await probe(page, '.thallo-block-card--variant-soft');
  expect(card.fill).not.toBe('rgba(0, 0, 0, 0)');
  expect(card.named).toBe(card.fill);
});

test('a ghost card names transparent, not the base card fill', async ({ page }) => {
  const card = await probe(page, '.thallo-block-card--variant-ghost');
  expect(card.fill).toBe('rgba(0, 0, 0, 0)');
  expect(card.named).toBe('rgba(0, 0, 0, 0)');
});

test('a hero drawing its gradient band names a colour', async ({ page }) => {
  const hero = await probe(page, '.thallo-block-hero--bg-gradient');
  expect(hero.image).toContain('linear-gradient');
  expect(hero.named).not.toBe(UNSET);
  expect(hero.named).not.toBe('rgba(0, 0, 0, 0)');
  expect(hero.named).toMatch(/^(rgb|color)\(/);
});
