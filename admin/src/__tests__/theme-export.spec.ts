import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import { ok, refusal, themeServer } from './helpers/themeServer'
import ThemeDownloadDialog from '@/pages/appearance/components/ThemeDownloadDialog.vue'
import type { ExportContent, ExportReview } from '@/queries/themes'
import type { ThemeCard } from '@/queries/templates'

// Download… with the site's own blocks and pages: chosen, reviewed, and the zip is what was reviewed.
const card: ThemeCard = {
  name: 'aurora',
  title: 'Aurora',
  version: '1.1.0',
  description: null,
  author: null,
  tags: [],
  colors: null,
  screenshot_url: null,
}
const CHECK = 'GET /themes/aurora/download/check?overrides=1'
const CONTENT = 'GET /themes/aurora/export/content'
const REVIEW = 'POST /themes/aurora/export/review'
const EXPORT = 'POST /themes/aurora/export'
const PLAIN = 'GET /themes/aurora/download?overrides=1'
const PAGE = 'pg0000000001'

const content = (more: Partial<ExportContent> = {}): ExportContent => ({
  in_effect: true,
  may_choose: true,
  pages: [
    { uuid: PAGE, title: 'Our Shop', locale: 'en', draft: false },
    { uuid: 'pg0000000002', title: 'About', locale: 'en', draft: true },
  ],
  blocks: [
    { slug: 'promo', label: 'Promo' },
    { slug: 'quote', label: 'Quote' },
  ],
  more: 0,
  ...more,
})
const reviewed = (more: Partial<ExportReview> = {}): ExportReview => ({
  token: 'tok-1',
  pages: [
    {
      uuid: PAGE,
      locale: 'en',
      name: 'our-shop',
      label: 'Our Shop',
      title: 'Our Shop',
      draft: false,
    },
  ],
  blocks: [{ slug: 'promo', label: 'Promo', chosen: false, used_by: ['pages/our-shop.json'] }],
  notes: [
    {
      file: 'pages/our-shop.json',
      place: 'blocks.0.data.url',
      kind: 'link',
      what: 'A link to another page of this site.',
      becomes: '# and a placeholder.',
    },
  ],
  pictures: [
    {
      uuid: 'pic000000001',
      path: 'assets/img/abc.png',
      size: 2048,
      files: ['pages/our-shop.json'],
    },
  ],
  size: { zip: 4096, limit: 20 * 1024 * 1024 },
  left_out: [],
  problems: [],
  more: { notes: 0, left_out: 0, problems: 0 },
  ...more,
})
const empty = () => ok({ left_out: [], problems: [], more: { left_out: 0, problems: 0 } })
const zipped = () =>
  new Response('PK', {
    headers: { 'content-disposition': 'attachment; filename="aurora-1.1.0.zip"' },
  })

const q = (name: string) => document.querySelector<HTMLElement>(`[data-test="${name}"]`)
const all = (name: string) => [...document.querySelectorAll<HTMLElement>(`[data-test="${name}"]`)]
const said = () => document.querySelector('[role="dialog"]')?.textContent ?? ''
/** What the server answers comes a few turns of the event loop later. */
const settle = async () => {
  for (let i = 0; i < 5; i++) {
    await flushPromises()
    await new Promise((done) => setTimeout(done, 0))
  }
}
const press = async (el: HTMLElement) => {
  el.click()
  await settle()
}
const tick = (row: HTMLElement) => press(row.querySelector<HTMLElement>('button[role="checkbox"]')!)

let mounted: ReturnType<typeof mount> | null = null
async function open() {
  mounted = mount(ThemeDownloadDialog, { props: { open: true, card }, attachTo: document.body })
  await settle()
}

beforeEach(() => {
  setActivePinia(createPinia())
  document.body.innerHTML = ''
  vi.stubGlobal('URL', { ...URL, createObjectURL: vi.fn(() => 'blob:x'), revokeObjectURL: vi.fn() })
})
afterEach(() => {
  mounted?.unmount()
  mounted = null
  vi.unstubAllGlobals()
})

describe('Download with blocks and pages', () => {
  it('is not there without the right, and the download is today’s', async () => {
    const server = themeServer({
      [CHECK]: empty,
      [CONTENT]: () => ok(content({ may_choose: false, pages: [], blocks: [] })),
      [PLAIN]: zipped,
    })
    await open()
    expect(q('theme-export')).toBeNull()
    await press(q('theme-download')!)
    expect(server.to(PLAIN)).toHaveLength(1)
    expect(server.to(REVIEW)).toHaveLength(0)
  })

  it('is not there for a theme that is not in effect', async () => {
    themeServer({ [CHECK]: empty, [CONTENT]: () => ok(content({ in_effect: false })) })
    await open()
    expect(q('theme-export')).toBeNull()
  })

  it('with nothing ticked, the zip is today’s', async () => {
    const server = themeServer({ [CHECK]: empty, [CONTENT]: () => ok(content()), [PLAIN]: zipped })
    await open()
    expect(q('theme-export')).not.toBeNull()
    expect(q('theme-download')!.textContent).toContain('Download')
    await press(q('theme-download')!)
    expect(server.to(PLAIN)).toHaveLength(1)
    expect(server.to(REVIEW)).toHaveLength(0)
  })

  it('reviews what is ticked first, says what becomes of it, and downloads what was reviewed', async () => {
    const server = themeServer({
      [CHECK]: empty,
      [CONTENT]: () => ok(content()),
      [REVIEW]: () => ok({ review: reviewed() }),
      [EXPORT]: zipped,
    })
    await open()
    await tick(all('theme-export-page')[0]!)
    // A name for its file, from its title, and its label.
    expect((q('theme-export-page-name') as HTMLInputElement).value).toBe('our-shop')
    expect((q('theme-export-page-label') as HTMLInputElement).value).toBe('Our Shop')
    expect(q('theme-export-reminder')!.textContent).toContain('words and pictures')
    expect(q('theme-download')!.textContent).toContain('Review')
    await press(q('theme-download')!)
    expect(server.to(REVIEW)[0]!.body).toEqual({
      pages: [{ uuid: PAGE, locale: 'en', name: 'our-shop', label: 'Our Shop' }],
      blocks: [],
      overrides: true,
      without_pictures: [],
    })
    // The block the page uses goes with it, and cannot be left out.
    const promo = all('theme-export-block')[0]!
    expect(promo.textContent).toContain('Goes with pages/our-shop.json')
    expect(promo.querySelector('button[role="checkbox"]')!.getAttribute('aria-checked')).toBe(
      'true',
    )
    expect(promo.querySelector('button[role="checkbox"]')!.hasAttribute('disabled')).toBe(true)
    expect(q('theme-export-size')!.textContent).toContain('4.0 KB')
    expect(said()).toContain('What becomes of what is only this site’s')
    expect(q('theme-download')!.textContent).toContain('Download')
    await press(q('theme-download')!)
    expect(server.to(EXPORT)[0]!.body).toEqual({ review: 'tok-1' })
    expect(mounted!.emitted('update:open')).toEqual([[false]])
  })

  it('a change of what is chosen needs a new review', async () => {
    const server = themeServer({
      [CHECK]: empty,
      [CONTENT]: () => ok(content()),
      [REVIEW]: () => ok({ review: reviewed() }),
    })
    await open()
    await tick(all('theme-export-page')[0]!)
    await press(q('theme-download')!)
    expect(q('theme-export-review')).not.toBeNull()
    // A picture left out.
    await tick(q('theme-export-picture')!)
    expect(q('theme-export-review')).toBeNull()
    expect(q('theme-download')!.textContent).toContain('Review')
    await press(q('theme-download')!)
    expect(server.to(REVIEW)[1]!.body!.without_pictures).toEqual(['pic000000001'])
    // The page's file renamed.
    const name = q('theme-export-page-name') as HTMLInputElement
    name.value = 'shop'
    name.dispatchEvent(new Event('input'))
    await settle()
    expect(q('theme-export-review')).toBeNull()
  })

  it('what changed since the review gets no zip: it says what, and reviews again', async () => {
    let reviews = 0
    const server = themeServer({
      [CHECK]: empty,
      [CONTENT]: () => ok(content()),
      [REVIEW]: () => ok({ review: reviewed({ token: `tok-${++reviews}` }) }),
      [EXPORT]: () =>
        refusal(409, 'changed', 'Something changed since the review.', {
          list: [`page ${PAGE} en`],
          code: 'EXPORT_CHANGED',
        }),
    })
    await open()
    await tick(all('theme-export-page')[0]!)
    await press(q('theme-download')!)
    await press(q('theme-download')!)
    expect(server.to(REVIEW)).toHaveLength(2)
    expect(q('theme-export-review')).not.toBeNull()
    expect(document.querySelector('[role="alert"]')!.textContent).toContain('Here is a new review')
    expect(q('theme-export-error-list')!.textContent).toContain(`page ${PAGE} en`)
    expect(mounted!.emitted('update:open')).toBeUndefined()
  })

  it('a new review that is refused after a change says why, and shows no review', async () => {
    let reviews = 0
    themeServer({
      [CHECK]: empty,
      [CONTENT]: () => ok(content()),
      [REVIEW]: () =>
        ++reviews === 1
          ? ok({ review: reviewed() })
          : refusal(422, 'holds_ids', 'A file made for the zip still holds an id of this site.', {
              list: ['pages/our-shop.json, blocks.0.data.title: an id of this site (entry)'],
            }),
      [EXPORT]: () =>
        refusal(409, 'changed', 'Something changed since the review.', {
          list: [`page ${PAGE} en`],
          code: 'EXPORT_CHANGED',
        }),
    })
    await open()
    await tick(all('theme-export-page')[0]!)
    await press(q('theme-download')!)
    await press(q('theme-download')!)
    const alert = document.querySelector('[role="alert"]')!.textContent
    expect(alert).toContain('nothing was downloaded')
    expect(alert).toContain('still holds an id')
    expect(alert).not.toContain('Here is a new review')
    expect(q('theme-export-error-list')!.textContent).toContain('blocks.0.data.title')
    expect(q('theme-export-review')).toBeNull()
    expect(q('theme-download')!.textContent).toContain('Review')
  })

  it('a review that is no more is not downloaded again', async () => {
    const server = themeServer({
      [CHECK]: empty,
      [CONTENT]: () => ok(content()),
      [REVIEW]: () => ok({ review: reviewed() }),
      [EXPORT]: () => refusal(404, 'not_found', 'There is no such review.'),
    })
    await open()
    await tick(all('theme-export-page')[0]!)
    await press(q('theme-download')!)
    await press(q('theme-download')!)
    expect(document.querySelector('[role="alert"]')!.textContent).toContain('no such review')
    expect(q('theme-export-review')).toBeNull()
    await press(q('theme-download')!)
    expect(server.to(EXPORT)).toHaveLength(1)
    expect(server.to(REVIEW)).toHaveLength(2)
  })

  it('a block a page uses stays ticked when the choice changes, and its pictures go with the page', async () => {
    themeServer({
      [CHECK]: empty,
      [CONTENT]: () => ok(content()),
      [REVIEW]: () => ok({ review: reviewed() }),
    })
    await open()
    await tick(all('theme-export-page')[0]!)
    expect(said()).toContain('The blocks a chosen page uses go with it')
    await press(q('theme-download')!)
    // A picture left out: the review is gone, the block still goes with the page.
    await tick(q('theme-export-picture')!)
    expect(q('theme-export-review')).toBeNull()
    const promo = all('theme-export-block')[0]!
    expect(promo.textContent).toContain('Goes with pages/our-shop.json')
    expect(promo.querySelector('button[role="checkbox"]')!.hasAttribute('disabled')).toBe(true)
    // The page unticked: neither its block nor its picture is there any more.
    await tick(all('theme-export-page')[0]!)
    expect(all('theme-export-block')[0]!.textContent).not.toContain('Goes with')
    expect(q('theme-export-picture')).toBeNull()
  })

  it('an id of this site left in a file stops it, and each place is named', async () => {
    themeServer({
      [CHECK]: empty,
      [CONTENT]: () => ok(content()),
      [REVIEW]: () =>
        refusal(422, 'holds_ids', 'A file made for the zip still holds an id of this site.', {
          list: ['pages/our-shop.json, blocks.0.data.title: an id of this site (entry)'],
        }),
    })
    await open()
    await tick(all('theme-export-page')[0]!)
    await press(q('theme-download')!)
    expect(document.querySelector('[role="alert"]')!.textContent).toContain('still holds an id')
    expect(q('theme-export-error-list')!.textContent).toContain('blocks.0.data.title')
    expect(q('theme-export-review')).toBeNull()
  })

  it('a block can be chosen alone', async () => {
    const server = themeServer({
      [CHECK]: empty,
      [CONTENT]: () => ok(content()),
      [REVIEW]: () =>
        ok({
          review: reviewed({
            pages: [],
            blocks: [{ slug: 'quote', label: 'Quote', chosen: true, used_by: [] }],
          }),
        }),
    })
    await open()
    await tick(all('theme-export-block')[1]!)
    await press(q('theme-download')!)
    expect(server.to(REVIEW)[0]!.body!.blocks).toEqual(['quote'])
    expect(server.to(REVIEW)[0]!.body!.pages).toEqual([])
  })
})
