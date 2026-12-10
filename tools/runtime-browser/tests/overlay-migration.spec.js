// The overlay migration proof (overlay control spec, Part 3), on real published pages built by
// scripts/build-overlay-migration-fixtures: each scenario rendered before the settings conversion,
// with Containers carrying the Content tab's Overlay, and after it. Pixel identity beats
// completeness: at every width, every Container's overlay layer — whether there is one, its
// colour, its gradient and its opacity — is the same afterwards, whether the conversion moved its
// fields into its style or kept them.
'use strict';

const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');

const DIR = '/tools/runtime-browser/fixtures/overlay-migration';
const CASES = JSON.parse(
  fs.readFileSync(path.join(__dirname, '..', 'fixtures', 'overlay-migration', 'cases.json'), 'utf8'),
);
const WIDTHS = [375, 800, 1100];

/** Each marked Container's overlay layer, as drawn. */
const layers = (p, markers) => p.evaluate((list) => Object.fromEntries(list.map((marker) => {
  const root = document.querySelector(`.thallo-block-container.${marker}`);
  if (!root) return [marker, 'missing container'];
  const el = root.querySelector(':scope > .thallo-block-container__overlay');
  if (!el) return [marker, null];
  const cs = getComputedStyle(el);
  return [marker, {
    image: cs.backgroundImage,
    color: cs.backgroundColor,
    opacity: cs.opacity,
  }];
})), markers);

async function drawn(p, page, width) {
  await p.setViewportSize({ width, height: 900 });
  await p.goto(`${DIR}/${page}.html`);
  return layers(p, CASES[page.split('-')[0]]);
}

for (const scenario of Object.keys(CASES)) {
  test(`scenario ${scenario}: every Container draws the same overlay after the conversion`, async ({ page: p }) => {
    for (const width of WIDTHS) {
      const before = await drawn(p, `${scenario}-before`, width);
      const after = await drawn(p, `${scenario}-after`, width);
      for (const marker of CASES[scenario]) {
        expect(before[marker], `${marker} at ${width}px is on the page`).not.toBe('missing container');
        expect(after[marker], `${marker} at ${width}px`).toEqual(before[marker]);
      }
    }
  });
}

test('the proof compares overlays that are drawn', async ({ page: p }) => {
  // Dark/75 from the Content field alone: a visible black layer, before and after.
  for (const page of ['a-before', 'a-after']) {
    const o = (await drawn(p, page, 375)).om1a;
    expect(o.color).toBe('rgb(0, 0, 0)');
    expect(o.opacity).toBe('0.75');
  }
  // A reset that falls back to the Content field: 75% before, and still after (kept).
  expect((await drawn(p, 'a-after', 375)).om5.opacity).toBe('0.75');
});
