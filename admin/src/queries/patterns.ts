import { useQuery, useQueryCache } from '@pinia/colada'
import { toValue, type MaybeRefOrGetter } from 'vue'
import { authFetch } from '@/api/authFetch'
import { client } from '@/api/client'
import { toApiError } from '@/api/errors'
import { runtimeConfig } from '@/runtime/config'
import type { BlockInstance } from '@/fields/components/blocks/useBlockListOps'
import { allocateIds, type FactoryBlock } from './blockFactory'
import { qk } from './keys'
import thumbSizes from '@/editor/palette/patternThumbSizes.json'

// The section and page library (the designer's Blocks tab): ready-made sections and starter
// pages, served as block trees WITHOUT ids. A pattern is nothing new to the editor — inserting
// one is inserting ordinary blocks — so everything here is about turning the server's tree into
// blocks the editor owns: fresh ids, every time, all the way down.

export interface Pattern {
  slug: string
  /** A section is one block; a page is several sections. */
  kind: 'section' | 'page'
  label: string
  category: string
  description: string
  /** A shop pattern whose product block needs a product chosen after inserting it. */
  requires?: 'product' | null
  blocks: PatternBlock[]
  /** Where it belongs: a page body, the header or footer, or one kind of layout. */
  scope?: PatternScope
  region?: 'header' | 'footer' | null
  /** A layout pattern's surface (`entry`, `listing`, `product`…). */
  surface?: string | null
  /** A layout template's Frame settings (width, header, footer); null for every other pattern. */
  settings?: Record<string, string> | null
  /** A section saved from a layout: its fields' labels, as the type it was saved from names them. */
  field_labels?: Record<string, string> | null
  /** A section this site saved from the stage (renamed and deleted by `id`), not a shipped one. */
  saved?: boolean
  id?: string | null
  /**
   * A starter page of the theme in effect: the editor asks the server for it (its pictures copied
   * into the media library) rather than inserting `blocks` as they are.
   */
  insert?: boolean
  /** What such a page leaves for the site to fill in. */
  placeholders?: Placeholder[] | null
  /** The theme's own picture of the page, when it has one. */
  preview?: string | null
}

/** Where a starter page leaves something to fill in: a path into its blocks, what kind, a label. */
export interface Placeholder {
  at: (string | number)[]
  kind: string
  label: string
}

/** A starter page as the server hands it over to insert: blocks without ids. */
export interface StarterPage {
  blocks: PatternBlock[]
  placeholders: Placeholder[]
  /** The user may not upload, so the page came without its pictures. */
  without_pictures: boolean
}

/**
 * Asks for a starter page ready to insert. The server copies its pictures into the media library
 * and makes no entry; a picture it cannot copy fails the whole request (an ApiError saying why).
 */
export async function insertStarterPage(slug: string): Promise<StarterPage> {
  const {
    data: json,
    error,
    response,
  } = await client.POST('/patterns/{slug}/insert', {
    params: { path: { slug } },
  })
  if (error) throw toApiError(error, response)
  const data = ((json as { data?: unknown } | undefined)?.data ?? {}) as Partial<StarterPage>
  return {
    blocks: Array.isArray(data.blocks) ? data.blocks : [],
    placeholders: Array.isArray(data.placeholders) ? data.placeholders : [],
    without_pictures: data.without_pictures === true,
  }
}

export type PatternScope = 'page' | 'region' | 'layout'

/** Where a section is saved from: a page body, one region, or one kind of layout. */
export type SectionPlace =
  | { scope: 'page' }
  | { scope: 'region'; region: 'header' | 'footer' }
  | { scope: 'layout'; surface: string }

/** Whether a pattern belongs where it is offered — a page body, one region, or one layout surface. */
export function belongsIn(p: Pattern, place: SectionPlace): boolean {
  if (place.scope === 'page') return (p.scope ?? 'page') === 'page'
  if (place.scope === 'layout') return p.scope === 'layout' && p.surface === place.surface
  return p.scope === 'region' && p.region === place.region
}

/** A factory block whose nested lists are pattern blocks too. */
export interface PatternBlock extends FactoryBlock {
  data: Record<string, unknown> & { content?: PatternBlock[] }
}

export async function fetchPatterns(): Promise<Pattern[]> {
  const json = await authFetch(`${runtimeConfig.apiBase}/patterns`)
  const patterns: unknown = ((json.data ?? json) as { patterns?: unknown }).patterns
  return Array.isArray(patterns) ? (patterns as Pattern[]) : []
}

export function usePatterns() {
  return useQuery({ key: qk.patterns, query: fetchPatterns })
}

/** One layout's library: its surface's sections and templates for its target, and its saved sections. */
export async function fetchLayoutPatterns(surface: string, target: string): Promise<Pattern[]> {
  const query = new URLSearchParams({ surface, target }).toString()
  const json = await authFetch(`${runtimeConfig.apiBase}/patterns?${query}`)
  const patterns: unknown = ((json.data ?? json) as { patterns?: unknown }).patterns
  return Array.isArray(patterns) ? (patterns as Pattern[]) : []
}

export function useLayoutPatterns(
  surface: MaybeRefOrGetter<string>,
  target: MaybeRefOrGetter<string>,
) {
  return useQuery({
    key: () => qk.layoutPatterns(toValue(surface), toValue(target)),
    query: () => fetchLayoutPatterns(toValue(surface), toValue(target)),
  })
}

/** The pattern's blocks as the editor's own: a fresh id on each, and on every block inside. */
export function instantiate(pattern: Pattern, mint?: () => string): BlockInstance[] {
  return pattern.blocks.map((block) => allocateIds(block, mint))
}

/**
 * Throwaway ids for judging where a pattern would fit — never the editor's own, so judging every
 * card the palette draws spends none of the ids the insert itself will mint.
 */
export function previewIds(): () => string {
  let n = 0
  return () => 'preview' + String(++n).padStart(5, '0')
}

/**
 * Whether inserted blocks carry the page's own heading: a block, at any depth, whose
 * `heading_level` is `h1`. The starter pages open with such a hero or page header, and the theme
 * prints the entry title as an h1 too unless the page's Show title is off.
 */
export function holdsPageHeading(blocks: readonly unknown[]): boolean {
  const visit = (value: unknown): boolean => {
    if (Array.isArray(value)) return value.some(visit)
    if (value === null || typeof value !== 'object') return false
    const record = value as Record<string, unknown>
    const data = record.data
    if (data !== null && typeof data === 'object') {
      if ((data as Record<string, unknown>).heading_level === 'h1') return true
      return Object.values(data as Record<string, unknown>).some(visit)
    }
    return false
  }
  return blocks.some(visit)
}

// A section rides the palette's one insert path (click, Enter, drag) beside the block types. What
// travels down that path is a string, so a section is named apart from a block type's slug.
const KEY = 'pattern:'
export const patternKey = (slug: string): string => KEY + slug
export const isPatternKey = (key: string): boolean => key.startsWith(KEY)
export const patternSlug = (key: string): string => key.slice(KEY.length)

/**
 * A thumbnail's own size, recorded when it was built, so its place is reserved before it loads.
 * Undefined for a pattern with no thumbnail: the card then shows the plain fallback's height.
 */
const thumbs = thumbSizes as unknown as Record<string, [number, number, string?]>

export const patternThumbnailSize = (slug: string): [number, number] | undefined => {
  const entry = thumbs[slug]
  return entry === undefined ? undefined : [entry[0], entry[1]]
}

/**
 * The thumbnail the admin ships for a pattern (built by scripts/build-pattern-thumbnails), addressed
 * by its content's version: a rebuilt picture has a new URL, so no browser shows a cached old one.
 */
export const patternThumbnail = (slug: string): string => {
  const version = thumbs[slug]?.[2]
  return `${import.meta.env.BASE_URL}pattern-thumbs/${slug}.jpg${version ? `?v=${version}` : ''}`
}

// ── Saved sections ──────────────────────────────────────────────────────────
// A block saved from the stage joins the library as a section of its own: inserted as a copy like
// any other, renamed and deleted from its card. Each change refreshes the library.

export interface SavedSectionLabels {
  name?: string
  category?: string
  description?: string
}
export type SavedSectionInput = SavedSectionLabels & {
  name: string
  target?: string
} & SectionPlace

export function useSavedSections() {
  const cache = useQueryCache()
  const refresh = () => cache.invalidateQueries({ key: qk.patterns() })

  /** Save one block, and everything inside it, to the library. */
  async function save(block: BlockInstance, labels: SavedSectionInput): Promise<Pattern> {
    const { data, error, response } = await client.POST('/saved-sections', {
      body: { ...labels, block } as never,
    })
    if (error) throw toApiError(error, response)
    await refresh()
    return (data as unknown as { data: { section: Pattern } }).data.section
  }

  async function rename(id: string, labels: SavedSectionLabels): Promise<void> {
    const { error, response } = await client.PATCH('/saved-sections/{id}', {
      params: { path: { id } },
      body: labels as never,
    })
    if (error) throw toApiError(error, response)
    await refresh()
  }

  async function remove(id: string): Promise<void> {
    const { error, response } = await client.DELETE('/saved-sections/{id}', {
      params: { path: { id } },
    })
    if (error) throw toApiError(error, response)
    await refresh()
  }

  return { save, rename, remove }
}
