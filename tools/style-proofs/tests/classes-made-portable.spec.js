// A theme's zip holds no style class (theme blocks spec, Part 2): each class is written into the block, one after
// the other in their order (PagePortability::withoutClasses). The twin made so computes the same as the block with
// its classes at every width, on each of its styled elements, and the classes did change something from the
// theme's own look.
'use strict';

const { test, expect } = require('@playwright/test');
const { at } = require('./helpers');

const CASES = {
  'classes-made-portable': { root: ['padding-top', 'padding-bottom', 'color'] },
  'classes-made-portable-button': {
    root: ['padding-top'],
    control: ['border-top-left-radius', 'background-color']
  }
};

async function styles(page, caseName, attribute, targets) {
  return page.evaluate(([caseName, attribute, targets]) => {
    const out = {};
    for (const [target, properties] of Object.entries(targets)) {
      const element = document.querySelector(`[data-case="${caseName}"] [${attribute}="${target}"]`);
      const computed = getComputedStyle(element);
      for (const p of properties) {
        out[`${target} ${p}`] = computed.getPropertyValue(p);
      }
    }
    return out;
  }, [caseName, attribute, targets]);
}

test.beforeEach(async ({ page }) => {
  await page.goto('/tools/style-proofs/fixtures/index.html');
});

for (const [caseName, targets] of Object.entries(CASES)) {
  for (const breakpoint of ['base', 'md', 'lg']) {
    test(`${caseName}: made portable, it looks as it did with its classes at ${breakpoint}`, async ({ page }) => {
      await at(page, breakpoint);
      const styled = await styles(page, caseName, 'data-target', targets);
      expect(await styles(page, caseName, 'data-portable', targets)).toEqual(styled);
      expect(await styles(page, caseName, 'data-control', targets)).not.toEqual(styled);
    });
  }
}
