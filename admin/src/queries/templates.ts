import { authFetch } from '@/api/authFetch'
import { runtimeConfig } from '@/runtime/config'
import type { ThemeManagement } from './themes'

// Templates admin API (glueful/thallo-render pack, /v1/admin/render/templates/*).
// Untyped query params + slash-spanning {path} segments, so this rides on authFetch
// with hand-built URLs like queries/navigation.ts. Template paths are server-pinned to
// slash-separated [A-Za-z0-9._-]+ segments (DB-edited templates spec §5), so embedding
// them raw in the URL path is safe and deterministic.

export interface TemplateRow {
  path: string
  origin: 'db' | 'theme' | 'package' | 'default'
  overridden: boolean
  updated_at: string | null
  /** Browsable theme file (assets/theme.json) — viewable, never editable. */
  readonly?: boolean
}

export interface TemplateDetail {
  path: string
  theme: string
  origin: 'db' | 'theme' | 'package' | 'default'
  source: string
  version_uuid: string | null
  readonly?: boolean
  /** Present only for the pinned disk-only rows (blocks/html.twig, blocks/shortcode.twig). */
  readonly_reason?: string
  /** What keeps a stored edit off the site, or that it is too large to check. */
  violations?: PolicyViolation[]
}

export interface TemplateVersion {
  uuid: string
  created_by: string | null
  created_at: string
  current: boolean
}

/** A save/restore 422 body: `errors` is the linter's {line, message} list. */
export interface PolicyViolation {
  line: number
  message: string
}

const base = () => `${runtimeConfig.apiBase}/render/templates`

const themeQs = (theme: string) => (theme === '' ? '' : `?${new URLSearchParams({ theme })}`)

export interface TemplateListing {
  theme: string
  themes: string[]
  templates: TemplateRow[]
  /** As in RenderThemes. */
  manage?: ThemeManagement
}

export async function fetchTemplates(theme = ''): Promise<TemplateListing> {
  const json = await authFetch(`${base()}${themeQs(theme)}`)
  return (json.data ?? json) as TemplateListing
}

export async function fetchTemplate(path: string, theme = ''): Promise<TemplateDetail> {
  const json = await authFetch(`${base()}/${path}${themeQs(theme)}`)
  return (json.data ?? json) as TemplateDetail
}

/** Throws ApiError; a 422's `body.errors` carries the PolicyViolation list. */
/**
 * A saved version. `warnings` are advisories that did not stop the save: a block template element
 * still drawn with style_classes(), where custom values will not apply (custom style values §3.4).
 */
export interface SavedTemplate {
  version_uuid: string
  warnings?: string[]
}

export async function saveTemplate(
  path: string,
  source: string,
  theme: string,
): Promise<SavedTemplate> {
  const json = await authFetch(`${base()}/${path}${themeQs(theme)}`, {
    method: 'PUT',
    body: JSON.stringify({ source }),
  })
  return (json.data ?? json) as SavedTemplate
}

export async function deleteTemplate(path: string, theme: string): Promise<void> {
  await authFetch(`${base()}/${path}${themeQs(theme)}`, { method: 'DELETE' })
}

export async function fetchVersions(path: string, theme = ''): Promise<TemplateVersion[]> {
  const json = await authFetch(`${base()}/${path}/versions${themeQs(theme)}`)
  return ((json.data ?? json) as { versions: TemplateVersion[] }).versions
}

export async function fetchVersion(
  path: string,
  uuid: string,
  theme = '',
): Promise<{ source: string }> {
  const json = await authFetch(`${base()}/${path}/versions/${uuid}${themeQs(theme)}`)
  return (json.data ?? json) as { source: string }
}

/** Throws ApiError; a 422's `body.errors` = the version fails TODAY'S policy. */
export async function restoreVersion(
  path: string,
  uuid: string,
  theme: string,
): Promise<{ version_uuid: string }> {
  const json = await authFetch(`${base()}/${path}/versions/${uuid}/restore${themeQs(theme)}`, {
    method: 'POST',
  })
  return (json.data ?? json) as { version_uuid: string }
}

/** What a theme says about itself in its theme.json (the Appearance page's gallery card). */
export interface ThemeCard {
  name: string
  title: string
  version: string | null
  description: string | null
  author: string | null
  tags: string[]
  /** Hex colours the drawn thumbnail uses when there is no screenshot. */
  colors: { background?: string; text?: string; accent?: string } | null
  /** Site-relative, versioned by the file's mtime; null when the theme ships none. */
  screenshot_url: string | null
  /** Another one with every install, replacement and restore; null for a hand-copied theme. */
  revision?: string | null
  /** Whether it can go back to another version. */
  has_previous?: boolean
  /** The hand-copied folder of its name that is kept and not used, such as `themes/aurora/`. */
  hidden_folder?: string | null
  parts_warning?: string
  /** On the live theme's card: its blocks the last repair could not bring, each with why. */
  block_conflicts?: string[]
}

export interface RenderThemes {
  themes: string[]
  active: string
  cards: ThemeCard[]
  /** What this user may do to the themes; an answer from before it existed has none. */
  manage?: ThemeManagement
}

/** Selectable themes, their cards, and the active one (feeds the Site › Appearance gallery). */
export async function fetchRenderThemes(): Promise<RenderThemes> {
  const json = await authFetch(`${runtimeConfig.apiBase}/render/themes`)
  return (json.data ?? json) as RenderThemes
}

/** Extract the linter violations from a thrown ApiError body (422s), else []. */
export function violationsFrom(err: unknown): PolicyViolation[] {
  const body = (err as { body?: unknown } | null)?.body
  const errors = (body as { errors?: unknown } | null)?.errors
  return Array.isArray(errors) ? (errors as PolicyViolation[]) : []
}
