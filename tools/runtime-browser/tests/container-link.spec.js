// A linked Container, as a browser hit-tests it on a real published page (scripts/build-overlay-
// fixtures): a click on its text, its padding or its overlay follows the Container's link; a click
// on a link or a button it holds follows that one; inside another linked Container, a linked
// Container's area is its own link. The cover is reached by the keyboard first, then the content's.
'use strict';

const { test, expect } = require('@playwright/test');

const PAGE = '/tools/runtime-browser/fixtures/container-overlay/page.html';

/** The href of the link a pointer at (fx, fy) of the element `selector`'s box would follow. */
const linkAt = (p, selector, fx, fy) => p.evaluate(({ selector, fx, fy }) => {
  const el = document.querySelector(selector);
  el.scrollIntoView({ block: 'center', behavior: 'instant' });
  const box = el.getBoundingClientRect();
  const hit = document.elementFromPoint(box.left + box.width * fx, box.top + box.height * fy);
  const link = hit && hit.closest('a');
  return link ? link.getAttribute('href') : null;
}, { selector, fx, fy });

test.beforeEach(async ({ page: p }) => {
  await p.setViewportSize({ width: 1200, height: 800 });
  await p.goto(PAGE);
});

test('a click anywhere on a linked Container follows its link', async ({ page: p }) => {
  // Its padding and overlay, below the content.
  expect(await linkAt(p, '.lnkband', 0.5, 0.95)).toBe('/menu');
  expect(await linkAt(p, '.lnkband', 0.02, 0.5)).toBe('/menu');
  // Its text, where the text is not a link.
  const text = await p.evaluate(() => {
    const para = [...document.querySelectorAll('.lnkband p')][0];
    const range = document.createRange();
    range.setStart(para.firstChild, 0);
    range.setEnd(para.firstChild, 4);
    const r = range.getBoundingClientRect();
    const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
    return hit.closest('a')?.getAttribute('href') ?? null;
  });
  expect(text).toBe('/menu');
});

test('its own link and button stay clickable above the cover', async ({ page: p }) => {
  expect(await linkAt(p, '.lnkband p a', 0.5, 0.5)).toBe('/inner');
  expect(await linkAt(p, '.lnkband .thallo-block-button a, .lnkband a.thallo-block-button', 0.5, 0.5)).toBe('/book');
});

test('a linked Container inside a linked one is its own link', async ({ page: p }) => {
  expect(await linkAt(p, '.lnkinner', 0.5, 0.5)).toBe('/nested');
  expect(await linkAt(p, '.lnkouter', 0.5, 0.97)).toBe('/outer');
});

test('the cover is named and reached by the keyboard before the content', async ({ page: p }) => {
  const order = await p.evaluate(() => [...document.querySelectorAll('.lnkband a')]
    .map((a) => [a.getAttribute('href'), a.getAttribute('aria-label')]));
  expect(order[0]).toEqual(['/menu', 'See the menu']);
  expect(order.slice(1).map(([href]) => href)).toEqual(['/inner', '/book']);
});

test('on the stage, the content keeps the pointer so its blocks can be picked', async ({ page: p }) => {
  await p.evaluate(() => document.documentElement.setAttribute('data-thallo-canvas', 'page'));
  const hit = await p.evaluate(() => {
    const para = document.querySelector('.lnkband p');
    para.scrollIntoView({ block: 'center', behavior: 'instant' });
    const r = para.getBoundingClientRect();
    const el = document.elementFromPoint(r.left + 4, r.top + r.height / 2);
    return el && el.closest('p') === para;
  });
  expect(hit).toBe(true);
});
