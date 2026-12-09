// Gradient backgrounds (gradient backgrounds spec, "Acceptance (browser)"): what a browser paints
// for each case, read from the element's own screenshot and its computed background. The pages are
// real renders (scripts/build-gradient-fixtures) under brand colours Bronze (#735b3d) and Noir
// (#11100f); each block carries a marker class (`.g01`…), and the parents some cases paint through
// are magenta. The stage case swaps a Fade to with the fragments message the editor posts.
'use strict';

const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');

const DIR = '/tools/runtime-browser/fixtures/gradient';
const FRAGMENT = path.join(__dirname, '..', 'fixtures', 'gradient', 'fragment.json');
const NONCE = 'gradient-proof';

const BRONZE = [0x73, 0x5b, 0x3d];
const NOIR = [0x11, 0x10, 0x0f];
const MAGENTA = [255, 0, 255];

/** `a` over magenta at `alpha`. */
const over = (a, alpha) => a.map((c, i) => Math.round(c * alpha + MAGENTA[i] * (1 - alpha)));
const near = (a, b, tolerance = 10) => a.every((c, i) => Math.abs(c - b[i]) <= tolerance);
const show = (rgb) => `rgb(${rgb.join(', ')})`;

function expectNear(actual, expected, what, tolerance = 10) {
  expect(near(actual, expected, tolerance), `${what}: ${show(actual)} is not near ${show(expected)}`).toBe(true);
}

/** `rgb(1, 2, 3)` (or rgba), or `color(srgb 0.1 0.2 0.3)` as color-mix() computes, as 0–255 [r, g, b]. */
function parse(css) {
  const srgb = /^color\(srgb\s/.test(css);
  const channels = (css.replace(/^color\(srgb/, '').match(/[\d.]+/g) || []).slice(0, 3).map(Number);
  return srgb ? channels.map((c) => Math.round(c * 255)) : channels;
}

/**
 * The colours the element paints at the given points: `x` and `y` as fractions of its box, `dy`
 * pixels added to `y`. Read from the element's screenshot, drawn onto a canvas in the page.
 */
async function sample(page, loc, points) {
  await loc.scrollIntoViewIfNeeded();
  const png = await loc.screenshot({ animations: 'disabled' });
  return page.evaluate(
    async ({ b64, points }) => {
      const img = new Image();
      img.src = `data:image/png;base64,${b64}`;
      await img.decode();
      const canvas = document.createElement('canvas');
      canvas.width = img.width;
      canvas.height = img.height;
      const ctx = canvas.getContext('2d');
      ctx.drawImage(img, 0, 0);
      return points.map(({ x = 0.02, y, dy = 0 }) => {
        const px = Math.min(img.width - 1, Math.max(0, Math.floor(x * img.width)));
        const py = Math.min(img.height - 1, Math.max(0, Math.floor(y * img.height) + dy));
        return Array.from(ctx.getImageData(px, py, 1, 1).data.slice(0, 3));
      });
    },
    { b64: png.toString('base64'), points },
  );
}
const topAndBottom = (page, loc) => sample(page, loc, [{ y: 0.01 }, { y: 0.99 }]);

const block = (page, marker) => page.locator(`.${marker}`).first();
const control = (page, marker) => page.locator(`.${marker} .thallo-block-button__link`).first();
const style = (loc, property) => loc.evaluate((el, p) => getComputedStyle(el)[p], property);

/** The colour a custom property resolves to on the element, read through its outline colour. */
async function resolved(loc, variable) {
  return parse(
    await loc.evaluate((el, v) => {
      const before = el.style.outlineColor;
      el.style.outlineColor = `var(${v}, rgb(1, 2, 3))`;
      const out = getComputedStyle(el).outlineColor;
      el.style.outlineColor = before;
      return out;
    }, variable),
  );
}

/** The colour a palette token paints, from a probe element on the page. */
async function token(page, name) {
  return parse(
    await page.evaluate((n) => {
      const probe = document.createElement('div');
      probe.style.backgroundColor = `var(--t-color-${n})`;
      document.body.append(probe);
      const out = getComputedStyle(probe).backgroundColor;
      probe.remove();
      return out;
    }, name),
  );
}

test.beforeEach(async ({ page }) => {
  await page.setViewportSize({ width: 1024, height: 900 });
  await page.goto(`${DIR}/public.html`);
  // End states only: no transition caught mid-flight.
  await page.addStyleTag({ content: '*, *::before, *::after { transition: none !important; animation: none !important; }' });
});

test('1. Bronze to Noir, down: Bronze at the top, Noir at the bottom', async ({ page }) => {
  const [top, bottom] = await topAndBottom(page, block(page, 'g01'));
  expectNear(top, BRONZE, 'top');
  expectNear(bottom, NOIR, 'bottom');
  expect(await style(block(page, 'g01'), 'backgroundImage')).toMatch(/^linear-gradient\(/);
});

test('2. a fade to transparent from 30% shows the parent through the whole height', async ({ page }) => {
  const [top, bottom] = await topAndBottom(page, block(page, 'g02'));
  expectNear(top, over(BRONZE, 0.3), 'top');
  expectNear(bottom, MAGENTA, 'bottom');
});

test('3. stops at 40/40 change colour within 2px at 40% of the height', async ({ page }) => {
  const [above, below] = await sample(page, block(page, 'g03'), [
    { y: 0.4, dy: -2 },
    { y: 0.4, dy: 2 },
  ]);
  expectNear(above, BRONZE, 'above');
  expectNear(below, NOIR, 'below');
});

test('4. a custom angle and radial draw what they say', async ({ page }) => {
  expect(await style(block(page, 'g04a'), 'backgroundImage')).toMatch(/^linear-gradient\(45deg/);
  expect(await style(block(page, 'g04r'), 'backgroundImage')).toMatch(/^radial-gradient\(circle/);
});

test('5. a block inside a gradient block draws no gradient of its own', async ({ page }) => {
  expect(await style(block(page, 'g05o'), 'backgroundImage')).not.toBe('none');
  expect(await style(block(page, 'g05i'), 'backgroundImage')).toBe('none');
});

test('6. in dark mode the Surface stop changes and the Bronze stop does not', async ({ page }) => {
  const el = block(page, 'g06');
  await page.evaluate(() => {
    document.documentElement.dataset.theme = 'light';
  });
  const [lightTop, lightBottom] = await topAndBottom(page, el);
  await page.evaluate(() => {
    document.documentElement.dataset.theme = 'dark';
  });
  const [darkTop, darkBottom] = await topAndBottom(page, el);
  expect(near(lightTop, darkTop, 4), `surface ${show(lightTop)} → ${show(darkTop)}`).toBe(false);
  expectNear(lightBottom, BRONZE, 'light bottom');
  expectNear(darkBottom, BRONZE, 'dark bottom');
});

test("7. a class's gradient draws on two blocks; the second's own Fade to wins on it alone", async ({ page }) => {
  const accent = await token(page, 'accent');
  const [, first] = await topAndBottom(page, block(page, 'g07a'));
  const [secondTop, second] = await topAndBottom(page, block(page, 'g07b'));
  expectNear(first, NOIR, 'first bottom');
  expectNear(secondTop, BRONZE, 'second top');
  expectNear(second, accent, 'second bottom');
});

test('9. a hover Background replaces the gradient on pointer hover, keyboard focus and the forced hover', async ({ page }) => {
  const accent = await token(page, 'accent');
  const link = control(page, 'g09');
  const flat = async (how) => {
    expect(await style(link, 'backgroundImage'), how).toBe('none');
    expectNear(parse(await style(link, 'backgroundColor')), accent, how, 2);
  };
  expect(await style(link, 'backgroundImage')).not.toBe('none');

  await link.hover();
  await flat('pointer hover');
  await page.mouse.move(1, 1);

  await page.keyboard.press('Tab');
  await link.focus();
  expect(await link.evaluate((el) => el.matches(':focus-visible'))).toBe(true);
  await flat('keyboard focus');
  await link.evaluate((el) => el.blur());

  await link.evaluate((el) => el.setAttribute('data-thallo-hover', ''));
  await flat('forced hover');
});

test('10. with no From, each starts from its resting fill', async ({ page }) => {
  const card = block(page, 'g10c');
  const [cardTop] = await topAndBottom(page, card);
  expectNear(cardTop, await resolved(card, '--t-surface-default'), 'soft card top');

  const button = control(page, 'g10b');
  const [buttonTop] = await sample(page, button, [{ x: 0.5, y: 0.04 }]);
  expectNear(buttonTop, await resolved(button, '--t-surface-default'), 'solid button top');

  const [plainTop, plainBottom] = await topAndBottom(page, block(page, 'g10p'));
  expectNear(plainTop, MAGENTA, 'plain section top');
  expectNear(plainBottom, NOIR, 'plain section bottom');
});

test("12. over a class's gradient: nothing of its own shows it, None and the group Reset do not", async ({ page }) => {
  const [, cleared] = await topAndBottom(page, block(page, 'g12c'));
  expectNear(cleared, NOIR, 'cleared bottom');
  for (const marker of ['g12n', 'g12g']) {
    expect(await style(block(page, marker), 'backgroundImage'), marker).toBe('none');
    const [top, bottom] = await topAndBottom(page, block(page, marker));
    expectNear(top, BRONZE, `${marker} top`);
    expectNear(bottom, BRONZE, `${marker} bottom`);
  }
});

test("13. a class's start at 80% and the block's end at 20% draw a hard edge at 80%", async ({ page }) => {
  const [above, below] = await sample(page, block(page, 'g13'), [
    { y: 0.8, dy: -2 },
    { y: 0.8, dy: 2 },
  ]);
  expectNear(above, BRONZE, 'above');
  expectNear(below, NOIR, 'below');
});

test("14. a removed brand Fade to falls through to the class's", async ({ page }) => {
  const [, bottom] = await topAndBottom(page, block(page, 'g14'));
  expectNear(bottom, NOIR, 'bottom');
});

test('15. a saved Background Opacity leaves the gradient alone, and returns with it off', async ({ page }) => {
  const [top, bottom] = await topAndBottom(page, block(page, 'g15a'));
  expectNear(top, BRONZE, 'gradient top');
  expectNear(bottom, NOIR, 'gradient bottom');
  const [offTop] = await topAndBottom(page, block(page, 'g15b'));
  expectNear(offTop, over(BRONZE, 0.5), 'gradient off');
});

test('16. a ghost card with a Fade to and no From starts transparent', async ({ page }) => {
  const [top, bottom] = await topAndBottom(page, block(page, 'g16'));
  expectNear(top, MAGENTA, 'top');
  expectNear(bottom, NOIR, 'bottom');
});

test("16b, 17. a Hero's band with a Fade to draws ours, from the band's top colour", async ({ page }) => {
  const hero = block(page, 'g17');
  const [top, bottom] = await topAndBottom(page, hero);
  expectNear(top, await resolved(hero, '--t-surface-default'), 'top');
  expectNear(bottom, NOIR, 'bottom');
});

test.describe('stage', () => {
  test("a target's resting fill comes back resolved, and none where the theme paints nothing", async ({ page }) => {
    await page.goto(`${DIR}/stage.html`);
    await page.evaluate((nonce) => {
      window.__fills = [];
      window.addEventListener('message', (e) => {
        if (e.data && e.data.type === 'thallo:fill-state') window.__fills.push(e.data);
      });
      window.postMessage({ type: 'thallo:canvas-hello', nonce }, window.location.origin);
      for (const [id, seq] of [['gr18card0000', 1], ['gr18stage000', 2]]) {
        window.postMessage({ type: 'thallo:fill-request', nonce, id, target: 'root', seq }, window.location.origin);
      }
    }, NONCE);
    await expect.poll(() => page.evaluate(() => window.__fills.length)).toBe(2);
    const fills = await page.evaluate(() => window.__fills);
    const card = fills.find((f) => f.id === 'gr18card0000');
    const plain = fills.find((f) => f.id === 'gr18stage000');
    expect(card).toMatchObject({ target: 'root', seq: 1, nonce: NONCE });
    const painted = await resolved(page.locator('[data-thallo-block="gr18card0000"] .thallo-stage-target--root').first(), '--t-surface-default');
    expectNear(parse(card.fill), painted, 'card fill');
    expect(plain.fill).toBeNull();
  });

  test('a swapped Fade to patches without reloading the stage', async ({ page }) => {
    const message = JSON.parse(fs.readFileSync(FRAGMENT, 'utf8'));
    await page.goto(`${DIR}/stage.html`);
    await page.evaluate((nonce) => {
      window.__marker = 1;
      window.__replies = [];
      window.addEventListener('message', (e) => {
        if (e.data && e.data.type === 'thallo:stage-refreshed') window.__replies.push(e.data);
      });
      window.postMessage({ type: 'thallo:canvas-hello', nonce }, window.location.origin);
    }, NONCE);
    const navigations = await page.evaluate(() => performance.getEntriesByType('navigation').length);
    const el = () => page.locator('[data-thallo-block="gr18stage000"] .thallo-block-container').first();
    const [, before] = await topAndBottom(page, el());
    expectNear(before, NOIR, 'before');

    await page.evaluate(
      ({ nonce, message }) => {
        window.postMessage({ ...message, nonce, refresh_id: 'gradient-1' }, window.location.origin);
      },
      { nonce: NONCE, message },
    );
    await expect.poll(() => page.evaluate(() => window.__replies.length)).toBeGreaterThan(0);
    const reply = await page.evaluate(() => window.__replies[0]);
    expect(reply.refresh_id).toBe('gradient-1');
    expect(reply.mode).toBe('patched');
    expect(await page.evaluate(() => window.__marker)).toBe(1);
    expect(await page.evaluate(() => performance.getEntriesByType('navigation').length)).toBe(navigations);

    const [, after] = await topAndBottom(page, el());
    expectNear(after, await token(page, 'accent'), 'after');
  });
});
