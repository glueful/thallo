import { useMutation, useQuery, useQueryCache } from '@pinia/colada'
import { client } from '@/api/client'
import { toApiError } from '@/api/errors'
import { qk as keys } from './keys'

// ── General settings (Thallo\Core\Http\Controllers\GeneralSettingsController, /v1/admin/settings/general) ──
//
// Instance settings persisted as env keys in .env. Calls go through the typed `client`; the
// `{ success, message, data: { settings } }` envelope is unwrapped to the flat settings object.

export interface GeneralSettings {
  site_name: string
  site_preview_url: string
  default_locale: string
  default_per_page: number
  max_per_page: number
  cache_ttl: number
  scheduler_enabled: boolean
  webhooks_enabled: boolean
  /** The `thallo.search` capability switch (public search API + reindexing). */
  search_enabled: boolean
  /** Entry uuid rendered at `/`; '' = no homepage (standalone index). Send '' to clear. */
  homepage_entry: string
  /** Asset uuid of the site logo; '' = unset (site name renders instead). */
  site_logo: string
  /** Dark-scheme logo variant uuid; '' = no override (the main logo renders). */
  site_logo_dark: string
  /** Favicon blob uuid; '' = unset (no link tag renders). */
  site_favicon: string
  /** Live theme name (effective); saving '' clears the override to the env default. */
  theme: string
  /** Theme color config (theme-color-config spec §2): accent + neutral Tailwind families. */
  theme_accent: string
  theme_neutral: string
  /** Design settings (website plan phase 1b): closed enums; the defaults are today's look. */
  theme_radius: string
  theme_font: string
  /**
   * The `custom` pairing's Text and Headings (block typeface spec §2.8): font library IDs — a
   * built-in or an uploaded family; '' = none (headings follow the text; no text keeps the theme's).
   */
  theme_font_text_family: string
  theme_font_headings_family: string
  theme_background: string
  /** Colour mode: system | light | dark — the site's choice, else the install default. */
  theme_color_mode: string
  /**
   * The palette (custom palette spec §2), each a JSON string: the Custom neutral's six colours
   * (`theme_neutral` `custom`), the family dark mode is built from, and the brand colour list
   * (`{revision, colors: [{id, name, hex}], removed: [{id, name}]}`, §2.3). '' = unset. A brand
   * colour is cleared through the palette's Clear, never by saving.
   */
  theme_neutral_custom?: string
  theme_dark_base?: string
  theme_brand_colors?: string
  /** Admin SPA base URL for the preview bar's Edit/Design links. */
  admin_url: string
  /** Content types with public listings/archives ([] = none). */
  listing_types: string[]
}

export type GeneralSettingsInput = Partial<GeneralSettings> & {
  /** The content that the theme would hide, as its owner agreed to it: see contentLoss.ts. */
  hide_blocks?: string
}

const qk = () => ['settings', 'general'] as const

export async function fetchGeneralSettings(): Promise<GeneralSettings> {
  const { data, error, response } = await client.GET('/settings/general')
  if (error) throw toApiError(error, response)
  return (data?.data?.settings ?? {}) as GeneralSettings
}

export function useGeneralSettings() {
  return useQuery({ key: qk(), query: fetchGeneralSettings })
}

export async function updateGeneralSettings(input: GeneralSettingsInput): Promise<GeneralSettings> {
  const { data, error, response } = await client.PUT('/settings/general', { body: input })
  if (error) throw toApiError(error, response)
  return (data?.data?.settings ?? {}) as GeneralSettings
}

export function useGeneralSettingsMutations() {
  const cache = useQueryCache()
  const save = useMutation({
    mutation: updateGeneralSettings,
    onSettled: () => {
      void cache.invalidateQueries({ key: qk() })
      // The style schema carries the palette every colour picker offers.
      void cache.invalidateQueries({ key: keys.styleSchema() })
    },
  })
  return { save }
}
