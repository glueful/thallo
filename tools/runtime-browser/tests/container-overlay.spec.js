// A Container's overlay, as a browser draws it on a real published page (scripts/build-overlay-
// fixtures): the Overlay field alone covers the whole container at every width; the Style tab's
// overlay sets it per width — dark on a phone and gone on a wide screen — and wins over the field;
// a container inside an overlaid one does not take its parent's overlay; set to Colour, it takes the
// colour chosen from the palette.
'use strict';

const { test, expect } = require('@playwright/test');

const PAGE = '/tools/runtime-browser/fixtures/container-overlay/page.html';
const PHONE = { width: 390, height: 800 };
const WIDE = { width: 1200, height: 800 };

/** Each container by the words it holds (a public page carries no block ids). */
const WORDS = {
  ovfield: 'The Overlay field alone.',
  ovnest: 'A container inside it',
  ovstyle: 'Dark on phones',
  ovboth: 'The field dark',
  ovcolor: 'Colour, the accent',
  ovcolornest: 'Colour inside it',
};

/** The overlay layer drawn for the container `id`. */
const overlay = (p, id) => p.evaluate((words) => {
  const text = [...document.querySelectorAll('p')].find((el) => el.textContent.startsWith(words));
  const root = text.closest('.thallo-block-container');
  const el = root.querySelector(':scope > .thallo-block-container__overlay');
  const cs = getComputedStyle(el);
  const box = el.getBoundingClientRect();
  const frame = root.getBoundingClientRect();
  return {
    background: cs.backgroundColor,
    opacity: cs.opacity,
    fills: Math.abs(box.width - frame.width) < 1 && Math.abs(box.height - frame.height) < 1,
  };
}, WORDS[id]);

test.beforeEach(async ({ page: p }) => {
  await p.goto(PAGE);
});

test('the Overlay field alone covers the whole container at every width', async ({ page: p }) => {
  for (const size of [PHONE, WIDE]) {
    await p.setViewportSize(size);
    const o = await overlay(p, 'ovfield');
    expect(o.background).toBe('rgb(0, 0, 0)');
    expect(o.opacity).toBe('0.75');
    expect(o.fills).toBe(true);
  }
});

test("the Style tab's overlay is dark on a phone and gone from lg", async ({ page: p }) => {
  await p.setViewportSize(PHONE);
  const phone = await overlay(p, 'ovstyle');
  expect(phone.background).toBe('rgb(0, 0, 0)');
  expect(phone.opacity).toBe('0.5');
  expect(phone.fills).toBe(true);

  await p.setViewportSize(WIDE);
  expect((await overlay(p, 'ovstyle')).background).toBe('rgba(0, 0, 0, 0)');
});

test("the Style tab's overlay at a width wins over the Overlay field", async ({ page: p }) => {
  await p.setViewportSize(PHONE);
  expect((await overlay(p, 'ovboth')).background).toBe('rgb(0, 0, 0)');
  await p.setViewportSize(WIDE);
  expect((await overlay(p, 'ovboth')).background).toBe('rgba(0, 0, 0, 0)');
});

test("a container inside an overlaid one does not take its parent's overlay", async ({ page: p }) => {
  await p.setViewportSize(PHONE);
  expect((await overlay(p, 'ovnest')).background).toBe('rgba(0, 0, 0, 0)');
  await p.setViewportSize(WIDE);
  expect((await overlay(p, 'ovnest')).background).toBe('rgb(255, 255, 255)');
});

test('an overlay set to Colour takes the colour chosen from the palette', async ({ page: p }) => {
  await p.setViewportSize(PHONE);
  const accent = await p.evaluate(() => {
    const probe = document.createElement('div');
    probe.style.color = 'var(--t-color-accent)';
    document.body.append(probe);
    return getComputedStyle(probe).color;
  });
  expect(accent).not.toBe('rgba(0, 0, 0, 0)');
  const o = await overlay(p, 'ovcolor');
  expect(o.background).toBe(accent);
  expect(o.fills).toBe(true);
  // A container inside it set to Colour, with no colour of its own, takes none of its parent's.
  expect((await overlay(p, 'ovcolornest')).background).toBe('rgba(0, 0, 0, 0)');
});

// Overlay fade (overlay fade spec, "Proof"): each `.f…` container is 240px of Accent standing for the
// photo, under a dark overlay that fades to clear. A pixel at a point is the Accent darkened by the
// overlay's alpha there, α = opacity × (1 − t / end), t the point's place along the CSS gradient line
// from the solid end — checked against the bare Accent, not against another case.

/** CSS linear-gradient geometry: where (x, y), fractions of a w×h box, falls along an angle's line. */
function along(angle, w, h, x, y) {
  const rad = (angle * Math.PI) / 180;
  const sin = Math.sin(rad);
  const cos = Math.cos(rad);
  const length = Math.abs(w * sin) + Math.abs(h * cos);
  return ((x - 0.5) * w * sin - (y - 0.5) * h * cos) / length + 0.5;
}
const alphaAt = ({ angle, opacity = 0.75, end = 1, flat = false }, w, h, x, y) =>
  flat ? opacity : opacity * Math.max(0, Math.min(1, 1 - along(angle, w, h, x, y) / end));

const near = (a, b, tolerance = 10) => a.every((c, i) => Math.abs(c - b[i]) <= tolerance);
const show = (rgb) => `rgb(${rgb.join(', ')})`;

/** The element's screenshot, its size and the colours at the given points (fractions of its box). */
async function shot(p, selector, points) {
  const loc = p.locator(selector).first();
  await loc.scrollIntoViewIfNeeded();
  const png = await loc.screenshot({ animations: 'disabled' });
  return p.evaluate(
    async ({ b64, points }) => {
      const img = new Image();
      img.src = `data:image/png;base64,${b64}`;
      await img.decode();
      const canvas = document.createElement('canvas');
      canvas.width = img.width;
      canvas.height = img.height;
      const ctx = canvas.getContext('2d');
      ctx.drawImage(img, 0, 0);
      const colours = points.map(([x, y]) => {
        const px = Math.min(img.width - 1, Math.floor(x * img.width));
        const py = Math.min(img.height - 1, Math.floor(y * img.height));
        return Array.from(ctx.getImageData(px, py, 1, 1).data.slice(0, 3));
      });
      return { w: img.width, h: img.height, colours };
    },
    { b64: png.toString('base64'), points },
  );
}

const colourOf = (p, value) => p.evaluate((v) => {
  const probe = document.createElement('div');
  probe.style.color = v;
  document.body.append(probe);
  const rgb = getComputedStyle(probe).color.match(/[\d.]+/g).slice(0, 3).map(Number);
  probe.remove();
  return rgb;
}, value);

const GRID = [
  [0.1, 0.1], [0.5, 0.1], [0.9, 0.1],
  [0.1, 0.5], [0.5, 0.5], [0.9, 0.5],
  [0.1, 0.9], [0.5, 0.9], [0.9, 0.9],
];

/** Every grid point of `.marker` is the Accent under the fade `fade` describes. */
async function expectFade(p, marker, fade) {
  const accent = await colourOf(p, 'var(--t-color-accent)');
  const { w, h, colours } = await shot(p, `.${marker}`, GRID);
  GRID.forEach(([x, y], i) => {
    const alpha = alphaAt(fade, w, h, x, y);
    const expected = accent.map((c) => Math.round(c * (1 - alpha)));
    expect(
      near(colours[i], expected),
      `${marker} at (${x}, ${y}): ${show(colours[i])}, expected ${show(expected)} (α ${alpha.toFixed(3)})`,
    ).toBe(true);
  });
}

test('1. each preset direction is solid at its named end and clear at the far one', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  await expectFade(p, 'f1a', { angle: 0 }); // Up: solid at the bottom
  await expectFade(p, 'f1b', { angle: 180 });
  await expectFade(p, 'f1c', { angle: 90 });
  await expectFade(p, 'f1d', { angle: 135 });
});

test('1a. Up is solid at the bottom and clear at the top', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  const accent = await colourOf(p, 'var(--t-color-accent)');
  const { colours } = await shot(p, '.f1a', [[0.5, 0.995], [0.5, 0.005]]);
  expect(near(colours[0], accent.map((c) => Math.round(c * 0.25)), 12), show(colours[0])).toBe(true);
  expect(near(colours[1], accent, 12), show(colours[1])).toBe(true);
});

test('2. a custom 45° is solid at the bottom left and clear at the top right', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  await expectFade(p, 'f2', { angle: 45 });
});

test('3. a width can fade another way, or fade where narrower widths are flat', async ({ page: p }) => {
  await p.setViewportSize(PHONE);
  await expectFade(p, 'f3a', { angle: 0 });
  await expectFade(p, 'f3b', { flat: true }); // flat at 75: no fade below md
  await p.setViewportSize(WIDE);
  await expectFade(p, 'f3a', { angle: 90 });
  await expectFade(p, 'f3b', { angle: 0 });
});

test('4. the fade ends where Fade ends at says', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  await expectFade(p, 'f4a', { angle: 0, end: 0.3 });
  await expectFade(p, 'f4b', { angle: 0, end: 0.5 });
});

test('5. opacity 50 sets the solid end at half strength', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  await expectFade(p, 'f5', { angle: 0, opacity: 0.5 });
});

test("6. a container inside a fading one does not take its parent's fade", async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  const inner = await p.evaluate(() => {
    const el = document.querySelector('.f6in > .thallo-block-container__overlay');
    const cs = getComputedStyle(el);
    return { image: cs.backgroundImage, colour: cs.backgroundColor, opacity: cs.opacity };
  });
  expect(inner).toEqual({ image: 'none', colour: 'rgb(0, 0, 0)', opacity: '0.5' });
});

test('7. an older template draws Up and drops the custom angle it cannot draw', async ({ page: p }) => {
  expect(await p.locator('.f7').getAttribute('style')).toBeNull();
  for (const size of [PHONE, WIDE]) {
    await p.setViewportSize(size);
    await expectFade(p, 'f7', { angle: 0 });
  }
});

test('P1. a custom opacity draws at exactly its percentage', async ({ page: p }) => {
  // Overlay control spec, Part 1: Custom 33% is a 0.33 layer; the beta.118 fades (1–5) are unchanged.
  for (const size of [PHONE, WIDE]) {
    await p.setViewportSize(size);
    await expectFade(p, 'p1', { flat: true, opacity: 0.33 });
  }
  expect(await p.locator('.p1').getAttribute('style')).toContain('--t-custom-ovopacity:33%');
});

test("8. with no fade, the overlay is today's flat one", async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  await expectFade(p, 'f8', { flat: true, opacity: 0.5 });
  const image = await p.evaluate(
    () => getComputedStyle(document.querySelector('.f8 > .thallo-block-container__overlay')).backgroundImage,
  );
  expect(image).toBe('none');
});

test('9. a background gradient set to Up has its Fade to at the top', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  const accent = await colourOf(p, 'var(--t-color-accent)');
  const text = await colourOf(p, 'var(--t-color-text)');
  const { colours } = await shot(p, '.f9', [[0.5, 0.995], [0.5, 0.005]]);
  expect(near(colours[0], accent, 12), `bottom ${show(colours[0])}`).toBe(true);
  expect(near(colours[1], text, 12), `top ${show(colours[1])}`).toBe(true);
});
