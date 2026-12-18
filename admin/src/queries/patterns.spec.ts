import { describe, it, expect, vi } from 'vitest'

const clientPost = vi.hoisted(() => vi.fn())
vi.mock('@/api/client', () => ({ client: { POST: clientPost } }))

import {
  belongsIn,
  insertStarterPage,
  instantiate,
  isPatternKey,
  patternKey,
  patternSlug,
  patternThumbnail,
  patternThumbnailSize,
  previewIds,
  type Pattern,
} from './patterns'
import { qk } from './keys'

// A pattern is a tree of ordinary blocks that arrives with no ids: the editor mints them, for the
// block and everything inside it, every time — two inserts of one section are two sets of blocks.
const SECTION: Pattern = {
  slug: 'features-grid',
  kind: 'section',
  label: 'Feature grid',
  category: 'Features',
  description: 'A heading and three feature cards.',
  blocks: [
    {
      type: 'container',
      data: {
        element: 'section',
        content: [
          { type: 'heading', data: { text: 'Hi', level: 'h2' }, settings: {} },
          {
            type: 'container',
            data: { content: [{ type: 'feature', data: { title: 'One' }, settings: {} }] },
            settings: {
              style: { layout: { display: { base: { type: 'choice', value: 'grid' } } } },
            },
          },
        ],
      },
      settings: {},
    },
  ],
}

describe('patterns', () => {
  it('gives every block of a pattern a fresh id, all the way down, and keeps what it says', () => {
    const [a] = instantiate(SECTION)
    const [b] = instantiate(SECTION)
    const ids = (block: typeof a): string[] => [
      block!.id,
      ...((block!.data.content as (typeof a)[] | undefined) ?? []).flatMap(ids),
    ]
    const all = [...ids(a), ...ids(b)]
    expect(all).toHaveLength(8)
    expect(new Set(all).size).toBe(8)
    for (const id of all) expect(id).toMatch(/^[A-Za-z0-9_-]{12}$/)

    const grid = (a!.data.content as (typeof a)[])[1]!
    expect(grid.settings).toEqual(SECTION.blocks[0]!.data.content![1]!.settings)
    expect((grid.data.content as (typeof a)[])[0]!.data.title).toBe('One')
    expect(a!.data.element).toBe('section')
  })

  it('names a pattern apart from a block type on the palette’s one insert path', () => {
    expect(patternKey('faq')).toBe('pattern:faq')
    expect(isPatternKey('pattern:faq')).toBe(true)
    expect(isPatternKey('faq')).toBe(false)
    expect(patternSlug('pattern:faq')).toBe('faq')
  })
})

describe('the layout place (sections and templates design §3)', () => {
  const layoutPattern = (surface: string, extra: Partial<Pattern> = {}): Pattern => ({
    slug: `${surface}-part`,
    kind: 'section',
    label: 'Part',
    category: 'Article',
    description: '',
    blocks: [],
    scope: 'layout',
    surface,
    ...extra,
  })

  it('a layout pattern belongs in its own surface only', () => {
    expect(belongsIn(layoutPattern('entry'), { scope: 'layout', surface: 'entry' })).toBe(true)
    expect(belongsIn(layoutPattern('entry'), { scope: 'layout', surface: 'listing' })).toBe(false)
    expect(belongsIn(layoutPattern('entry'), { scope: 'page' })).toBe(false)
    expect(belongsIn(layoutPattern('entry'), { scope: 'region', region: 'header' })).toBe(false)
  })

  it('a page pattern is not in a layout place', () => {
    const page: Pattern = { ...layoutPattern('entry'), scope: 'page', surface: null }
    expect(belongsIn(page, { scope: 'layout', surface: 'entry' })).toBe(false)
  })

  it('a layout’s library is keyed by its surface and target, under the library’s key', () => {
    expect(qk.layoutPatterns('entry', 'post')).toEqual(['patterns', 'layout', 'entry', 'post'])
    expect(qk.layoutPatterns('entry', 'post').slice(0, 1)).toEqual([...qk.patterns()])
  })
})

describe('judging where a pattern fits (sections and templates design §4)', () => {
  it('previews with throwaway ids, never the editor’s own', () => {
    const blocks = instantiate(SECTION, previewIds())
    const ids = JSON.stringify(blocks).match(/"id":"[^"]+"/g) ?? []
    expect(ids.length).toBeGreaterThan(1)
    for (const id of ids) expect(id).toMatch(/"id":"preview\d{5}"/)
    expect(new Set(ids).size).toBe(ids.length)
  })
})

describe('a pattern’s picture (sections and templates design §6)', () => {
  it('is addressed by its content, so a rebuilt picture is never served from an old cache', async () => {
    const sizes = (await import('@/editor/palette/patternThumbSizes.json'))
      .default as unknown as Record<string, [number, number, string]>
    const [width, height, version] = sizes['faq']!
    expect(version).toMatch(/^[0-9a-f]{8}$/)
    expect(patternThumbnail('faq')).toMatch(new RegExp(`pattern-thumbs/faq\\.jpg\\?v=${version}$`))
    expect(patternThumbnailSize('faq')).toEqual([width, height])
  })
})

// A theme's starter page is asked for, not inserted as listed: the server copies its pictures first.
describe('insertStarterPage', () => {
  it('asks the server for the page by its slug and hands over what it answers', async () => {
    const blocks = [{ type: 'image', data: { image: 'blobpic00001' }, settings: {} }]
    const placeholders = [{ at: [0, 'data', 'image'], kind: 'image', label: 'Hero' }]
    clientPost.mockResolvedValueOnce({
      data: { success: true, data: { blocks, placeholders, without_pictures: false } },
      error: undefined,
      response: new Response(null, { status: 200 }),
    })
    const page = await insertStarterPage('theme:shop:home')
    expect(clientPost).toHaveBeenLastCalledWith('/patterns/{slug}/insert', {
      params: { path: { slug: 'theme:shop:home' } },
    })
    expect(page).toEqual({ blocks, placeholders, without_pictures: false })
  })

  it('a page that could not be copied is an error that says why', async () => {
    clientPost.mockResolvedValueOnce({
      data: undefined,
      error: { success: false, message: 'The picture img/a.png could not be copied.' },
      response: new Response(null, { status: 503 }),
    })
    await expect(insertStarterPage('theme:shop:home')).rejects.toMatchObject({
      status: 503,
      message: 'The picture img/a.png could not be copied.',
    })
  })
})
