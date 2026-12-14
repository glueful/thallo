// The corners of a Container's background image, as painted on a real published page and on the
// editor's stage (scripts/build-overlay-fixtures). An image the server also has as WebP stands in a
// <picture>; one it has not stands in the Container itself. Each rounding is on the page both ways,
// and both must paint the same. The page is white and the images are one colour each, so the colour
// at a corner says whether the image was cut there.
'use strict';

const { test, expect } = require('@playwright/test');

const DIR = '/tools/runtime-browser/fixtures/container-overlay';
const PAGES = { 'the published page': `${DIR}/corners.html`, 'the stage': `${DIR}/corners-stage.html` };
const WIDTHS = [390, 1200];

const WHITE = [255, 255, 255];
const RED = [220, 0, 0];
const BLUE = [0, 0, 220];
/** One pixel of each colour, as WebP and as PNG. */
const PIXELS = {
  red: {
    'image/webp': 'UklGRhwAAABXRUJQVlA4TA8AAAAvAAAAAAcQ5Y7+ByKi/wEA',
    'image/png': 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWO4w8AAAAKYAN2+2dIjAAAAAElFTkSuQmCC',
  },
  blu: {
    'image/webp': 'UklGRhwAAABXRUJQVlA4TA8AAAAvAAAAAAcQUe7+ByKi/wEA',
    'image/png': 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYLgDAADgAN2cPMzsAAAAAElFTkSuQmCC',
  },
};

/** The colours at the corners [top left, top right, bottom right, bottom left] when those named are rounded. */
const cut = (rounded, inside = RED, outside = WHITE) => ['tl', 'tr', 'br', 'bl']
  .map((corner) => (rounded.includes(corner) ? outside : inside));
const ALL = ['tl', 'tr', 'br', 'bl'];
const CASES = {
  all: cut(ALL),
  tl: cut(['tl']),
  tr: cut(['tr']),
  br: cut(['br']),
  bl: cut(['bl']),
  none: cut([]),
  border: cut(ALL),
  // A link, with a dark overlay over the image and a colour under it: the pointer is on it.
  over: cut(ALL),
  outer: cut(ALL),
  // Inside a rounded container: a square one stays square, a rounded one shows the outer image.
  insq: cut([], BLUE),
  inrd: cut(ALL, BLUE, RED),
};

/** Answers the fixture's images with a pixel of their colour, in the format asked for. */
const answerImages = (p) => p.route(/\/blobs\/corner(web|old)(red|blu)/, (route) => {
  const address = route.request().url();
  const type = address.includes('format=webp') ? 'image/webp' : 'image/png';
  const colour = address.includes('red') ? 'red' : 'blu';
  return route.fulfill({ contentType: type, body: Buffer.from(PIXELS[colour][type], 'base64') });
});

/** The page on white, each container tall enough to hold its corners. */
async function open(p, url) {
  await p.goto(url);
  await p.addStyleTag({ content: `html, body, main { background: #fff !important; }
    .corner { min-height: 120px; }
    .outer-webp, .outer-plain { padding: 30px; }` });
}

/** The container's own screenshot, and the colours two pixels in from each corner of it. */
async function paint(p, marker) {
  const loc = p.locator(`.${marker}`);
  await loc.evaluate((el) => {
    // Alone at the top of the page, so that where it stands cannot change how it is drawn.
    const top = el.parentElement.closest('.corner') ?? el;
    for (const other of document.querySelectorAll('.corner')) {
      if (!top.contains(other)) other.style.display = 'none';
    }
  });
  const source = await loc.locator('.thallo-block-container__bg').first().evaluate(async (img) => {
    img.loading = 'eager';
    await img.decode();
    return img.currentSrc;
  });
  await loc.hover({ position: { x: 60, y: 60 } });
  const png = (await loc.screenshot({ animations: 'disabled' })).toString('base64');
  const corners = await p.evaluate(async (b64) => {
    const img = new Image();
    img.src = `data:image/png;base64,${b64}`;
    await img.decode();
    const { width: w, height: h } = img;
    const ctx = Object.assign(document.createElement('canvas'), { width: w, height: h }).getContext('2d');
    ctx.drawImage(img, 0, 0);
    return [[2, 2], [w - 3, 2], [w - 3, h - 3], [2, h - 3]]
      .map(([x, y]) => Array.from(ctx.getImageData(x, y, 1, 1).data.slice(0, 3)));
  }, png);
  return { corners, png, source };
}

for (const [where, url] of Object.entries(PAGES)) {
  for (const width of WIDTHS) {
    test.describe(`${where} at ${width}px`, () => {
      for (const [name, expected] of Object.entries(CASES)) {
        test(`${name}: the image is cut where the container is rounded, in both formats`, async ({ page: p }) => {
          await p.setViewportSize({ width, height: 800 });
          await answerImages(p);
          await open(p, url);
          const plain = await paint(p, `${name}-plain`);
          await open(p, url);
          const webp = await paint(p, `${name}-webp`);

          expect(plain.source).not.toContain('format=webp');
          expect(webp.source).toContain('format=webp');
          expect(plain.corners).toEqual(expected);
          expect(webp.corners).toEqual(expected);
          expect(webp.png === plain.png).toBe(true);
        });
      }
    });
  }
}
