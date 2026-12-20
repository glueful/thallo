import { useMutation, useQuery, useQueryCache } from '@pinia/colada'
import { client } from '@/api/client'
import { authFetch } from '@/api/authFetch'
import { toApiError } from '@/api/errors'
import { runtimeConfig } from '@/runtime/config'
import { qk } from './keys'
import { resetBlockFactoryCache } from './blockFactory'
import type { ContentTypeField } from './contentTypes'

// The global block-type registry (block-builder spec §1): reusable block schemas the
// `blocks` field type composes. Slugs are immutable (the blocks/{slug}.twig template
// contract); removal is deactivation only — plus zero-usage HARD delete and declared
// schema migrations (block-migrations spec §2/§6).

/** Mirrors the backend Thallo\Core\Content\Blocks\BlockDepth::MAX (nesting amendment §A2). */
export const MAX_BLOCK_DEPTH = 5

/** What a block type offers, expanded by the server (hover state spec §2.2.1), in schema order. */
export interface BlockStylePaths {
  /** The block's effective style paths: every target's, a hover path only beside its resting one. */
  block: string[]
  /** Each part's paths, by part name. */
  parts: Record<string, string[]>
}

export interface BlockType {
  uuid: string
  slug: string
  label: string
  icon: string | null
  /** Free-form picker grouping ("Layout", "Content", …); null groups under "Other". */
  category: string | null
  description: string | null
  active: boolean
  schema: ContentTypeField[]
  /** Style capability paths or groups (visual builder §1.7); null means none. */
  style_capabilities: string[] | null
  /** Named style targets and the capability → target map; null until declared. */
  style_targets: Record<string, unknown> | null
  /** Rendering hints: `renders_children_inline`. */
  flags: Record<string, boolean> | null
  /** Starter content for a freshly inserted block. */
  starter_content: Record<string, unknown> | null
  /** What the type offers, expanded by the server (hover state spec §2.2.1); absent on a synthetic type. */
  style_paths?: BlockStylePaths | null
  /**
   * The targets and parts whose every element the active template draws with `style_element()`, so
   * a custom value there renders (custom style values spec §3.4.1); absent on a synthetic type.
   */
  custom_targets?: string[]
  /** Targets the template draws the older way: Custom is shown disabled there. */
  custom_unsupported?: string[]
  /**
   * Part => the targets the active template draws it over, one stack per element, highest first
   * (gradient backgrounds): the server composes the part's gradient over theirs.
   */
  drawn_over?: Record<string, string[][]>
  /**
   * The theme that brought the block; null for one the site made. `changed_here`: the site has changed
   * it since the themes last set it.
   */
  theme?: { name: string; label: string; changed_here: boolean } | null
  /**
   * False only for a block a theme brought that the theme in effect cannot draw: left out of Add
   * block, while existing blocks still open. Worked out by the server on every read.
   */
  offered?: boolean
}

export async function fetchBlockTypes(): Promise<BlockType[]> {
  const { data, error, response } = await client.GET('/block-types')
  if (error) throw toApiError(error, response)
  const rows = ((data as unknown as { data?: { block_types?: BlockType[] } })?.data?.block_types ??
    []) as Array<BlockType & { active: boolean | number }>
  // Normalize at the boundary: the API hydrates `active` as an int (1/0),
  // and Reka's USwitch does a STRICT boolean check — `1` renders unchecked.
  return rows.map((t) => ({ ...t, active: Boolean(t.active) }))
}

export function useBlockTypes() {
  return useQuery({ key: qk.blockTypes, query: fetchBlockTypes })
}

export interface BlockTypePayload {
  label: string
  icon?: string | null
  category?: string | null
  description?: string | null
  schema: ContentTypeField[]
  /**
   * The setting groups the block supports (its Style and Layout tabs). ABSENT leaves the type's
   * declaration alone — what an editor sends when the choice was not touched, and always for a
   * code-declared type; an empty list clears it.
   */
  style_capabilities?: string[]
}

/** What a block type made in the admin may be given, and which types are not the admin's to give. */
export interface BlockTypeStyleOptions {
  /** Setting groups on offer, in the server's order. */
  options: string[]
  /** Slugs whose declaration is code's: shown read-only. */
  codeDeclared: string[]
}

export async function fetchBlockTypeStyleOptions(): Promise<BlockTypeStyleOptions> {
  const { data, error, response } = await client.GET('/block-types')
  if (error) throw toApiError(error, response)
  const body = (
    data as unknown as {
      data?: { style_capability_options?: string[]; code_declared_slugs?: string[] }
    }
  )?.data
  return {
    options: body?.style_capability_options ?? [],
    codeDeclared: body?.code_declared_slugs ?? [],
  }
}

export function useBlockTypeStyleOptions() {
  return useQuery({ key: [...qk.blockTypes(), 'style-options'], query: fetchBlockTypeStyleOptions })
}

export function useBlockTypeMutations() {
  const cache = useQueryCache()
  const invalidate = () => {
    resetBlockFactoryCache()
    return cache.invalidateQueries({ key: qk.blockTypes() })
  }

  const create = useMutation({
    mutation: async (body: BlockTypePayload & { slug: string }) => {
      const { error, response } = await client.POST('/block-types', {
        body: body as never,
      })
      if (error) throw toApiError(error, response)
    },
    onSettled: invalidate,
  })

  const update = useMutation({
    mutation: async ({ slug, ...body }: BlockTypePayload & { slug: string }) => {
      const { error, response } = await client.PATCH('/block-types/{slug}', {
        params: { path: { slug } },
        body: body as never,
      })
      if (error) throw toApiError(error, response)
    },
    onSettled: invalidate,
  })

  const setActive = useMutation({
    mutation: async ({ slug, active }: { slug: string; active: boolean }) => {
      const path = active ? '/block-types/{slug}/activate' : '/block-types/{slug}/deactivate'
      const { error, response } = await client.POST(path, { params: { path: { slug } } })
      if (error) throw toApiError(error, response)
    },
    onSettled: invalidate,
  })

  return { create, update, setActive }
}

// ── Usage / hard-delete / schema migrations (block-migrations spec) ────────────
// authFetch: these endpoints aren't in the generated OpenAPI schema yet.

const base = () => `${runtimeConfig.apiBase}/block-types`

export interface BlockTypeUsage {
  /** Every place that uses it: deleting needs 0. */
  total: number
  per_type: {
    type: string
    drafts: number
    publications: number
    sample: { entry_uuid: string; title: string | null }[]
  }[]
  allowlists: string[]
  layouts: number
  /** The header and the footer. */
  regions: number
  saved_sections: number
}

export async function fetchBlockTypeUsage(slug: string): Promise<BlockTypeUsage> {
  const json = await authFetch(`${base()}/${slug}/usage`)
  return (json.data ?? json) as BlockTypeUsage
}

export function useBlockTypeUsage(slug: () => string) {
  return useQuery({
    key: () => qk.blockTypeUsage(slug()),
    query: () => fetchBlockTypeUsage(slug()),
  })
}

export interface BlockTypeMigration {
  uuid: string
  status: 'running' | 'completed' | 'failed'
  ops: ({ op: 'rename'; from: string; to: string } | { op: 'delete'; name: string })[]
  work_items_total: number
  work_items_done: number
  work_items_failed: number
  created_at: string
  completed_at: string | null
}

export async function fetchBlockTypeMigrations(slug: string): Promise<BlockTypeMigration[]> {
  const json = await authFetch(`${base()}/${slug}/migrations`)
  const data = (json.data ?? json) as { migrations?: BlockTypeMigration[] }
  return data.migrations ?? []
}

export function useBlockTypeMigrations(slug: () => string) {
  return useQuery({
    key: () => qk.blockTypeMigrations(slug()),
    query: () => fetchBlockTypeMigrations(slug()),
  })
}

export type BlockMigrationOp =
  | { op: 'rename'; from: string; to: string }
  | { op: 'delete'; name: string }

export async function declareBlockTypeMigration(
  slug: string,
  ops: BlockMigrationOp[],
): Promise<void> {
  await authFetch(`${base()}/${slug}/migrations`, {
    method: 'POST',
    body: JSON.stringify({ ops }),
  })
}

export async function deleteBlockType(slug: string): Promise<void> {
  await authFetch(`${base()}/${slug}`, { method: 'DELETE' })
}

/** A block the live theme cannot bring, what it clashes with, and how to solve it. */
export interface ThemeBlockConflict {
  block: string
  with: string
  why: string
  solve: string
  /** false: the theme itself is in the way (a broken file, a reserved name), not a block of this site */
  site?: boolean
}

/**
 * What keeps the live theme from bringing its blocks. Null when refused (403: neither content.manage
 * nor templates.manage), so it is not asked again; [] when it cannot be read: a warning never fails a page.
 */
export async function fetchThemeBlockWarning(): Promise<ThemeBlockConflict[] | null> {
  try {
    const json = await authFetch(`${base()}/theme-warning`)
    const data = (json.data ?? json) as { conflicts?: ThemeBlockConflict[] }
    return data.conflicts ?? []
  } catch (e) {
    return (e as { status?: number }).status === 403 ? null : []
  }
}

export function useThemeBlockWarning() {
  return useQuery({
    key: ['block-types', 'theme-warning'],
    query: fetchThemeBlockWarning,
  })
}
