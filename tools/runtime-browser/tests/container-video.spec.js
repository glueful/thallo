// A Container's background video, as a browser lays it out on a real published page and on the
// editor's stage (scripts/build-overlay-fixtures). Every container holds the same text, link and
// button, so one with no background (`vidnone`) says how tall the content alone makes it. No clip
// is loaded: nothing outside the fixture is fetched, and only the boxes are measured.
'use strict';

const { test, expect } = require('@playwright/test');

const DIR = '/tools/runtime-browser/fixtures/container-overlay';
const PAGES = { 'the published page': `${DIR}/video.html`, 'the stage': `${DIR}/video-stage.html` };
const WIDTHS = [390, 1200];
/** The container's marker class => its background layer. */
const VIDEOS = ['vidfile', 'vidupload', 'vidover', 'vidboth'];
const LAYERS = {
  ...Object.fromEntries(VIDEOS.map((marker) => [marker, 'video'])),
  vidimage: 'img',
  vidyoutube: '__video-cover',
  vidvimeo: '__video-cover',
};

/** The container `marker`, its background layer and its content, as laid out and as painted. */
const measure = (p, marker, layer) => p.evaluate(({ marker, layer }) => {
  const root = document.querySelector(`.${marker}`);
  root.scrollIntoView({ block: 'center', behavior: 'instant' });
  const el = layer.startsWith('__')
    ? root.querySelector(`.thallo-block-container${layer}`)
    : root.querySelector(layer);
  const inner = root.querySelector('.thallo-block-container__inner');
  const [frame, box, content] = [root, el, inner].map((e) => e.getBoundingClientRect());
  const style = getComputedStyle(el);
  const measured = {
    position: style.position,
    edges: ['left', 'top', 'right', 'bottom'].map((edge) => Math.round(box[edge] - frame[edge])),
    radius: style.borderTopLeftRadius,
    rootRadius: getComputedStyle(root).borderTopLeftRadius,
    pointer: style.pointerEvents,
    height: frame.height,
    contentTop: content.top - frame.top,
  };
  // Where it is painted: with the pointer let onto it, what a point meets first is what is on top.
  el.style.pointerEvents = 'auto';
  inner.style.pointerEvents = 'auto';
  const words = root.querySelector('p').getBoundingClientRect();
  const stack = document.elementsFromPoint(words.left + 4, words.top + words.height / 2);
  const under = (e) => stack.findIndex((hit) => hit === e);
  measured.behind = under(inner) >= 0 && under(el) > under(inner);
  measured.cornerCut = !document.elementsFromPoint(frame.left + 1, frame.top + 1).includes(el);
  el.style.pointerEvents = '';
  inner.style.pointerEvents = '';
  return measured;
}, { marker, layer });

/** The href a pointer at the middle of `selector` would follow. */
const linkAt = (p, selector, fx = 0.5, fy = 0.5) => p.evaluate(({ selector, fx, fy }) => {
  const el = document.querySelector(selector);
  el.scrollIntoView({ block: 'center', behavior: 'instant' });
  const box = el.getBoundingClientRect();
  const hit = document.elementFromPoint(box.left + box.width * fx, box.top + box.height * fy);
  return hit?.closest('a')?.getAttribute('href') ?? null;
}, { selector, fx, fy });

test.beforeEach(async ({ page: p, baseURL }) => {
  await p.route((url) => !url.href.startsWith(baseURL) && url.protocol !== 'data:', (route) => route.abort());
});

for (const [where, url] of Object.entries(PAGES)) {
  for (const width of WIDTHS) {
    test.describe(`${where} at ${width}px`, () => {
      test.beforeEach(async ({ page: p }) => {
        await p.setViewportSize({ width, height: 800 });
        await p.goto(url);
      });

      for (const [marker, layer] of Object.entries(LAYERS)) {
        test(`${marker}: the background covers the container, behind its content`, async ({ page: p }) => {
          const m = await measure(p, marker, layer);
          expect(m.position).toBe('absolute');
          expect(m.edges).toEqual([0, 0, 0, 0]);
          expect(m.behind).toBe(true);
          expect(m.pointer).toBe('none');
        });

        // Not the image: its <picture> stands between it and the container's corners.
        if (layer !== 'img') test(`${marker}: the background takes the container's corners`, async ({ page: p }) => {
          const m = await measure(p, marker, layer);
          expect(parseFloat(m.rootRadius)).toBeGreaterThan(0);
          expect(m.radius).toBe(m.rootRadius);
          expect(m.cornerCut).toBe(true);
        });

        test(`${marker}: the content alone sets the height`, async ({ page: p }) => {
          const bare = await p.evaluate(() => {
            const root = document.querySelector('.vidnone');
            const inner = root.querySelector('.thallo-block-container__inner');
            const top = root.getBoundingClientRect().top;
            return { height: root.offsetHeight, contentTop: inner.getBoundingClientRect().top - top };
          });
          const m = await measure(p, marker, layer);
          expect(m.height).toBeCloseTo(bare.height, 0);
          expect(m.contentTop).toBeCloseTo(bare.contentTop, 0);
        });
      }
    });
  }
}

test('a video fills its box by cropping, not by stretching', async ({ page: p }) => {
  await p.goto(PAGES['the published page']);
  for (const marker of VIDEOS) {
    await expect(p.locator(`.${marker} > video`)).toHaveCSS('object-fit', 'cover');
  }
});

test("a click goes through the video to the content's link and button", async ({ page: p }) => {
  await p.goto(PAGES['the published page']);
  for (const marker of VIDEOS) {
    expect(await linkAt(p, `.${marker} p a`)).toBe('/inner');
    expect(await linkAt(p, `.${marker} a.thallo-block-button, .${marker} .thallo-block-button a`)).toBe('/book');
  }
  // A linked container: a click on the rest of it, where only the video and overlay are, follows its link.
  expect(await linkAt(p, '.vidover', 0.98, 0.5)).toBe('/menu');
  expect(await linkAt(p, '.vidfile', 0.98, 0.5)).toBe(null);
});

test('the overlay is drawn over the video', async ({ page: p }) => {
  await p.goto(PAGES['the published page']);
  const order = await p.evaluate(() => {
    const root = document.querySelector('.vidover');
    root.scrollIntoView({ block: 'center', behavior: 'instant' });
    for (const el of root.children) el.style.pointerEvents = 'auto';
    const box = root.getBoundingClientRect();
    return document.elementsFromPoint(box.left + box.width / 2, box.bottom - 3)
      .filter((el) => el.parentElement === root)
      .map((el) => el.className.match(/__(overlay|video|link|inner)/)?.[1]);
  });
  expect(order.filter((name) => ['overlay', 'video'].includes(name))).toEqual(['overlay', 'video']);
});

test('a YouTube or Vimeo video keeps its frame over the whole cover', async ({ page: p }) => {
  for (const width of WIDTHS) {
    await p.setViewportSize({ width, height: 800 });
    await p.goto(PAGES['the published page']);
    for (const marker of ['vidyoutube', 'vidvimeo']) {
      const m = await p.evaluate((marker) => {
        const cover = document.querySelector(`.${marker} .thallo-block-container__video-cover`);
        const [c, f] = [cover, cover.firstElementChild].map((el) => el.getBoundingClientRect());
        return { width: f.width - c.width, taller: f.height >= c.height - 1,
          centre: (f.top + f.bottom) / 2 - (c.top + c.bottom) / 2 };
      }, marker);
      expect(Math.abs(m.width)).toBeLessThan(1);
      expect(m.taller).toBe(true);
      expect(Math.abs(m.centre)).toBeLessThan(1);
    }
  }
});
