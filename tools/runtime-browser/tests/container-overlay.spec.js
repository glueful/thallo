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
const clamp01 = (v) => Math.max(0, Math.min(1, v));

// Oklab (Björn Ottosson's matrices): a gradient whose stops use the modern colour syntax —
// color-mix() returns `color(srgb …)` — interpolates in Oklab, premultiplied, by CSS Color 4's default.
const toLinear = (c) => {
  const v = c / 255;
  return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
};
const fromLinear = (v) => 255 * (v <= 0.0031308 ? 12.92 * v : 1.055 * v ** (1 / 2.4) - 0.055);
function oklab([r, g, b]) {
  const [R, G, B] = [r, g, b].map(toLinear);
  const l = Math.cbrt(0.4122214708 * R + 0.5363325363 * G + 0.0514459929 * B);
  const m = Math.cbrt(0.2119034982 * R + 0.6806995451 * G + 0.1073969566 * B);
  const s2 = Math.cbrt(0.0883024619 * R + 0.2817188376 * G + 0.6299787005 * B);
  return [
    0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s2,
    1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s2,
    0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s2,
  ];
}
function srgb([L, a, b]) {
  const l = (L + 0.3963377774 * a + 0.2158037573 * b) ** 3;
  const m = (L - 0.1055613458 * a - 0.0638541728 * b) ** 3;
  const s2 = (L - 0.0894841775 * a - 1.291485548 * b) ** 3;
  return [
    4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s2,
    -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s2,
    -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s2,
  ].map((v) => Math.max(0, Math.min(255, fromLinear(Math.max(0, v)))));
}

/**
 * Overlay control spec, Part 2: the pixel a fade draws over `accent` at (x, y). From (`from`, black
 * by default) at `opacity` from `start`, Fade to (`to`, clear when null) at `toOpacity` at `end`, an
 * end before the start moved to it (a hard edge); the two blend in Oklab, premultiplied, and the
 * result is composited over the accent. Flat: From at `opacity` everywhere. Off: the bare accent.
 */
function pixelAt(fade, accent, w, h, x, y) {
  const { angle = 180, opacity = 0.75, end = 1, start = 0, flat = false, off = false } = fade;
  const from = fade.from ?? [0, 0, 0];
  if (off) return accent;
  if (flat) return accent.map((c, i) => opacity * from[i] + (1 - opacity) * c);
  const toA = fade.to ? (fade.toOpacity ?? 1) : 0;
  const stop = Math.max(start, end);
  const t = along(angle, w, h, x, y);
  const u = stop === start ? (t < start ? 0 : 1) : clamp01((t - start) / (stop - start));
  const a = (1 - u) * opacity + u * toA;
  if (a === 0) return accent;
  const F = oklab(from);
  const T = fade.to ? oklab(fade.to) : [0, 0, 0];
  const mixed = srgb(F.map((f, i) => ((1 - u) * opacity * f + u * toA * T[i]) / a));
  return accent.map((c, i) => a * mixed[i] + (1 - a) * c);
}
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
    const expected = pixelAt(fade, accent, w, h, x, y).map(Math.round);
    expect(
      near(colours[i], expected),
      `${marker} at (${x}, ${y}): ${show(colours[i])}, expected ${show(expected)}`,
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

// Overlay control spec, Part 2 ("Proof"): From one colour to another, between a start and an end.
// Bronze is brand 1, #735b3d, an expected colour of its own, never read back from the page.
const BRONZE = [0x73, 0x5b, 0x3d];

test('Part 2, 1. the beta.118 fade to clear is unchanged', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  await expectFade(p, 'f1b', { angle: 180 });
  await expectFade(p, 'f5', { angle: 0, opacity: 0.5 });
});

test('Part 2, 2. Black 100% fades to Bronze 100%', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  await expectFade(p, 'oc2', { angle: 180, opacity: 1, to: BRONZE, toOpacity: 1 });
});

test('Part 2, 3. From at 50% fades to Bronze at 25%', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  await expectFade(p, 'oc3', { angle: 180, opacity: 0.5, to: BRONZE, toOpacity: 0.25 });
});

test('Part 2, 4. the fade starts at 40% and ends at 80%', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  await expectFade(p, 'oc4', { angle: 180, start: 0.4, end: 0.8 });
});

test("Part 2, 6. a container inside one fading to Bronze draws none of it", async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  // A container with no overlay of its own draws no layer at all, or one that is off and has no fade.
  const inner = await p.evaluate(() => {
    const el = document.querySelector('.oc6in > .thallo-block-container__overlay');
    if (el === null) return null;
    const cs = getComputedStyle(el);
    return { image: cs.backgroundImage, opacity: cs.opacity };
  });
  expect(inner === null || (inner.image === 'none' && inner.opacity === '0'), JSON.stringify(inner)).toBe(true);
  expect(await p.locator('.oc6in').count()).toBe(1);
});

test('Part 2, 7. an end before the start draws a hard edge at the start', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  await expectFade(p, 'oc7', { angle: 180, start: 0.8, end: 0.2 });
});

test("Part 2, 8. None at md takes a class's fade away with the colour", async ({ page: p }) => {
  await p.setViewportSize(PHONE);
  await expectFade(p, 'oc8', { angle: 180, to: BRONZE, toOpacity: 1 });
  await p.setViewportSize(WIDE);
  await expectFade(p, 'oc8', { off: true });
});

test('Part 2, 9. Content None with a fade and no tone draws nothing; nor does a tone reset', async ({ page: p }) => {
  for (const size of [PHONE, WIDE]) {
    await p.setViewportSize(size);
    await expectFade(p, 'oc9', { off: true });
    await expectFade(p, 'oc9b', { off: true });
  }
});

test('Part 2, 10. a brand colour at both ends is its fill in light and in dark mode', async ({ page: p }) => {
  await p.setViewportSize(WIDE);
  await expectFade(p, 'oc10', { flat: true, opacity: 1, from: BRONZE });
  await p.evaluate(() => document.documentElement.setAttribute('data-theme', 'dark'));
  await expectFade(p, 'oc10', { flat: true, opacity: 1, from: BRONZE });
});
