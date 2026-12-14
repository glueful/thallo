// Ken Burns, as a browser moves the picture of a real Container and a real Hero, published and on
// the editor's stage (scripts/build-overlay-fixtures). An image the server also has as WebP stands
// in a <picture>, which has no box of its own; one it has not stands in the frame itself. Every
// frame is on the page both ways, and at any moment of the drift both must look the same.
'use strict';

const { test, expect } = require('@playwright/test');

const DIR = '/tools/runtime-browser/fixtures/container-overlay';
const PUBLIC = `${DIR}/drift.html`;
const STAGE = `${DIR}/drift-stage.html`;
const BRIDGE = '/packages/thallo-render/assets/preview/preview-bridge.js';

/** The frames (a Container's root, a Hero's media area) and what each does to its picture. */
const frameOf = (name, format) => (name.startsWith('h')
  ? `.${name}-${format} .thallo-block-hero__media`
  : `.${name}-${format}`);
const DRIFTS = { zin: 'zoom in', zout: 'zoom out', pleft: 'pan left', prite: 'pan right' };
const NAMES = Object.keys(DRIFTS).flatMap((drift) => [`c${drift}`, `h${drift}`]);
/** On the stage a Hero shows its aside slot and not its image: the Containers alone have a picture. */
const STAGED = NAMES.filter((name) => name.startsWith('c'));

/** Four colours, so that a picture that moved looks moved. */
const PICTURE = '<svg xmlns="http://www.w3.org/2000/svg" width="320" height="180">'
  + '<path fill="#d00" d="M0 0h160v90H0z"/><path fill="#0a0" d="M160 0h160v90H160z"/>'
  + '<path fill="#00d" d="M0 90h160v90H0z"/><path fill="#da0" d="M160 90h160v90H160z"/></svg>';

async function open(p, url, css = '') {
  await p.route((address) => address.pathname.includes('/blobs/') || address.hostname !== '127.0.0.1', (route) => (
    route.request().url().includes('/blobs/corner')
      ? route.fulfill({ contentType: 'image/svg+xml', body: PICTURE })
      : route.abort()));
  await p.goto(url);
  await p.addStyleTag({ content: `.drift[class*="thallo-block-container"] { min-height: 160px; } ${css}` });
}

/** The frame `selector` alone at the top of the page, its image loaded. Its image's address. */
const alone = (p, selector) => p.evaluate(async (selector) => {
  const frame = document.querySelector(selector);
  const block = frame.closest('.drift');
  for (const other of document.querySelectorAll('.drift')) {
    other.style.display = other === block ? '' : 'none';
  }
  const img = frame.querySelector('img');
  if (!img) return '';
  img.loading = 'eager';
  await img.decode();
  return img.currentSrc;
}, selector);

/** The frame's drift held `ms` in: what moves, and where the image is in the frame. */
const at = (p, selector, ms) => p.evaluate(({ selector, ms }) => {
  const frame = document.querySelector(selector);
  const moving = document.getAnimations().filter((a) => frame.contains(a.effect.target));
  for (const animation of moving) {
    animation.pause();
    animation.currentTime = ms;
  }
  const media = frame.querySelector('img, video').getBoundingClientRect();
  const box = frame.getBoundingClientRect();
  const round = (n) => Math.round(n * 100) / 100;
  return {
    moving: moving.map((a) => `${a.animationName} ${a.effect.target.tagName}`),
    left: round(media.left - box.left),
    top: round(media.top - box.top),
    width: round(media.width / box.width),
    clipped: getComputedStyle(frame).overflowX,
  };
}, { selector, ms });

const shot = async (p, selector) => (await p.locator(selector).screenshot()).toString('base64');

for (const width of [390, 1200]) {
  for (const name of NAMES) {
    const block = name.startsWith('h') ? 'Hero' : 'Container';
    test(`${block} at ${width}px, ${DRIFTS[name.slice(1)]}: both formats move alike`, async ({ page: p }) => {
      await p.setViewportSize({ width, height: 800 });
      await open(p, PUBLIC);
      const seen = {};
      for (const format of ['plain', 'webp']) {
        const frame = frameOf(name, format);
        const source = await alone(p, frame);
        expect(source.includes('format=webp')).toBe(format === 'webp');
        seen[format] = [];
        for (const ms of [0, 5000, 20000, 40000]) {
          seen[format].push({ ...(await at(p, frame, ms)), painted: await shot(p, frame) });
        }
      }
      const boxes = (format) => seen[format].map(({ painted, ...box }) => box);
      const [start, , turn, end] = boxes('plain');
      // The frames without a WebP copy drift: there, and back.
      expect(start.moving).toEqual(['t-kenburns IMG']);
      expect(start.clipped).toBe('clip');
      expect([start.left, start.width]).not.toEqual([turn.left, turn.width]);
      expect(end).toEqual(start);
      expect(boxes('webp')).toEqual(boxes('plain'));
      expect(seen.webp.map((s) => s.painted)).toEqual(seen.plain.map((s) => s.painted));
    });
  }
}

test('a background that does not fill drifts alike, at its own place and size', async ({ page: p }) => {
  await open(p, PUBLIC);
  for (const name of ['cfit', 'cauto']) {
    const painted = {};
    for (const format of ['plain', 'webp']) {
      await alone(p, `.${name}-${format}`);
      painted[format] = [];
      for (const ms of [0, 5000, 20000]) {
        expect((await at(p, `.${name}-${format}`, ms)).moving).toEqual(['t-kenburns IMG']);
        painted[format].push(await shot(p, `.${name}-${format}`));
      }
      expect(new Set(painted[format]).size).toBe(3);
    }
    expect(painted.webp).toEqual(painted.plain);
  }
});

test('an image deeper in the frame keeps still', async ({ page: p }) => {
  for (const url of [PUBLIC, STAGE]) {
    await open(p, url);
    const deeper = await p.evaluate(() => [...document.querySelectorAll('[class*="deep-"] .thallo-block-image img')]
      .map((img) => [img, ...img.closest('.thallo-block-image').querySelectorAll('*')]
        .every((el) => getComputedStyle(el).animationName === 'none')));
    expect(deeper).toEqual([true, true, true, true]);
  }
});

// A theme of its own may give its <picture> a box: the picture drifts in it, and once.
test('a <picture> with a box of its own still drifts, and only once', async ({ page: p }) => {
  await open(p, PUBLIC, '.thallo-picture { display: block; }'
    + '.thallo-block-container > .thallo-picture { position: absolute; inset: 0; overflow: hidden; }');
  for (const name of NAMES) {
    for (const ms of [0, 5000, 20000]) {
      await alone(p, frameOf(name, 'plain'));
      const plain = await at(p, frameOf(name, 'plain'), ms);
      await alone(p, frameOf(name, 'webp'));
      expect(await at(p, frameOf(name, 'webp'), ms)).toEqual(plain);
    }
  }
});

test('a video background drifts as before', async ({ page: p }) => {
  await open(p, PUBLIC);
  await alone(p, '.cvideo');
  expect(await at(p, '.cvideo', 20000)).toMatchObject({ moving: ['t-kenburns VIDEO'], width: 1.15, clipped: 'clip' });
});

/** The animation of the frame's image, as styled. */
const styled = (p, selector) => p.locator(`${selector} img`).first()
  .evaluate((img) => [getComputedStyle(img).animationName, getComputedStyle(img).animationPlayState]);

test('the drift holds still under the pointer and the keyboard focus', async ({ page: p }) => {
  await open(p, PUBLIC);
  for (const format of ['plain', 'webp']) {
    for (const name of ['czin', 'hzin']) {
      const frame = frameOf(name, format);
      await alone(p, frame);
      await p.mouse.move(0, 799);
      expect(await styled(p, frame)).toEqual(['t-kenburns', 'running']);
      await p.locator(frame).hover({ position: { x: 5, y: 5 } });
      expect(await styled(p, frame)).toEqual(['t-kenburns', 'paused']);
    }
    const frame = frameOf('czin', format);
    await alone(p, frame);
    await p.mouse.move(0, 799);
    await p.locator(`${frame} a`).focus();
    expect(await styled(p, frame)).toEqual(['t-kenburns', 'paused']);
  }
});

test('nothing drifts for a visitor who asks for less motion', async ({ page: p }) => {
  await p.emulateMedia({ reducedMotion: 'reduce' });
  await open(p, PUBLIC);
  for (const name of NAMES) {
    for (const format of ['plain', 'webp']) {
      await alone(p, frameOf(name, format));
      expect(await at(p, frameOf(name, format), 0)).toMatchObject({ moving: [], left: 0, width: 1 });
    }
  }
});

test('on the stage the picture rests, and Play drifts it once, in both formats', async ({ page: p }) => {
  // Play is asked for by hand, so it runs whatever the editor's own preference.
  await p.emulateMedia({ reducedMotion: 'reduce' });
  await open(p, STAGE);
  await p.addScriptTag({ url: BRIDGE });
  await p.evaluate(() => window.postMessage({ type: 'thallo:canvas-hello', nonce: 'drift' }, window.location.origin));
  for (const name of STAGED) {
    const seen = {};
    for (const format of ['plain', 'webp']) {
      const frame = frameOf(name, format);
      await alone(p, frame);
      expect(await at(p, frame, 0)).toMatchObject({ moving: [], left: 0, width: 1 });
      await p.locator(frame).evaluate((el) => window.postMessage({
        type: 'thallo:motion-play', nonce: 'drift', id: el.closest('[data-thallo-block]').dataset.thalloBlock,
      }, window.location.origin));
      await expect(p.locator(frame)).toHaveAttribute('data-thallo-motion-play', 'to');
      seen[format] = [await at(p, frame, 0), await at(p, frame, 4000), await at(p, frame, 8000)];
    }
    expect(seen.plain[0].moving).toEqual(['thallo-canvas-kenburns IMG']);
    expect([seen.plain[0].left, seen.plain[0].width]).not.toEqual([seen.plain[2].left, seen.plain[2].width]);
    expect(seen.webp).toEqual(seen.plain);
  }
});

test('without Play the stage holds every picture still', async ({ page: p }) => {
  await open(p, STAGE);
  for (const name of STAGED) {
    for (const format of ['plain', 'webp']) {
      await alone(p, frameOf(name, format));
      expect(await at(p, frameOf(name, format), 0)).toMatchObject({ moving: [], left: 0, width: 1 });
    }
  }
});
