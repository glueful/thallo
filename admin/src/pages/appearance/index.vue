<script setup lang="ts">
// Site › Appearance: how the site LOOKS, in five tabs — Theme, Colours, Design, Typefaces, Logos &
// site icon (appearance tabs spec). These are general settings and share that endpoint with
// Settings › General, which owns how the site behaves; each page edits and saves only its own keys
// (useSettingsForm), and one Save saves every tab.
import {
  computed,
  nextTick,
  onBeforeUnmount,
  onMounted,
  ref,
  shallowRef,
  useTemplateRef,
  watch,
} from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQueryCache } from '@pinia/colada'
import { useGeneralSettings, useGeneralSettingsMutations } from '@/queries/generalSettings'
import { useSettingsForm } from '@/composables/useSettingsForm'
import AssetField from '@/fields/components/AssetField.vue'
import FaviconPreview from './components/FaviconPreview.vue'
import AppearancePreview from './components/AppearancePreview.vue'
import { blobDisplayUrl } from '@/queries/media'
import { contentLossOf } from '@/queries/contentLoss'
import { fetchRenderThemes, type ThemeCard } from '@/queries/templates'
import type { ThemeManagement } from '@/queries/themes'
import ThemeGallery from './components/ThemeGallery.vue'
import ThemeUploadDialog from './components/ThemeUploadDialog.vue'
import ThemeDownloadDialog from './components/ThemeDownloadDialog.vue'
import ThemeActionDialog from './components/ThemeActionDialog.vue'
import ContentLossNotice from '@/components/ContentLossNotice.vue'
import CopyButton from '@/components/CopyButton.vue'
import BrandColorField from './components/BrandColorField.vue'
import TypefacesCard from './components/TypefacesCard.vue'
import FontFamilyPicker from './components/FontFamilyPicker.vue'
import { useNotify } from '@/composables/useNotify'
import { useAppearanceChanges } from '@/composables/useAppearanceChanges'
import { useContentLoss } from '@/composables/useContentLoss'
import { useThemeOutcome } from '@/composables/useThemeOutcome'
import { focusGallery, isFocusLost } from './focusBack'
import { useStyleSchema } from '@/queries/styleSchema'
import { qk } from '@/queries/keys'
import {
  fetchPaletteJobs,
  previewPalette,
  type NeutralKey,
  type PaletteJob,
  type PaletteLook,
} from '@/queries/palette'
import CustomNeutralFields from './components/CustomNeutralFields.vue'
import BrandColorsField from './components/BrandColorsField.vue'
import {
  adoptIds,
  dropRemoved,
  keepCommitted,
  matches,
  newer,
  parseDraft,
  parseStored,
  previewBrands,
  serializeDraft,
  submission,
  type BrandRow,
} from './brandColors'
import ContrastChecks from './components/ContrastChecks.vue'
import ClearBrandDialog from './components/ClearBrandDialog.vue'
import {
  TAB_LABELS,
  availableTabs,
  tabFromQuery,
  tabsHolding,
  type AppearanceTab,
} from './appearanceTabs'
import NotLoaded from '@/components/NotLoaded.vue'
import { useUnsaved } from '@/composables/useUnsaved'

definePage({ meta: { requiresAuth: true } })

const { success, warning, error: notifyError } = useNotify()
const { data, status } = useGeneralSettings()
const { save } = useGeneralSettingsMutations()

const { form, dirty, payload, saved, adopt } = useSettingsForm(
  data,
  {
    theme: '',
    theme_accent: 'blue',
    theme_neutral: 'slate',
    theme_radius: 'round',
    theme_font: 'sans',
    theme_font_text_family: '',
    theme_font_headings_family: '',
    theme_background: 'plain',
    theme_color_mode: 'system',
    site_logo: '',
    site_logo_dark: '',
    site_favicon: '',
    theme_neutral_custom: '',
    theme_dark_base: '',
    theme_brand_colors: '',
  },
  { manual: ['theme_brand_colors'] },
)
useUnsaved('Appearance', () => dirty.value)
/** Read, never written here: the favicon preview's tab title, and what a preview opens through. */
const siteName = computed(() => data.value?.site_name ?? '')

// The neutral is a closed family, shown with its 500 stop; the accent is BrandColorField's.
const NEUTRAL_FAMILIES: Array<{ value: string; swatch: string }> = [
  { value: 'slate', swatch: '#64748b' },
  { value: 'gray', swatch: '#6b7280' },
  { value: 'zinc', swatch: '#71717a' },
  { value: 'neutral', swatch: '#737373' },
  { value: 'stone', swatch: '#78716c' },
]
// Design settings (website plan phase 1b): closed enums, labelled for the operator.
const RADIUS_ITEMS = [
  { value: 'sharp', label: 'Sharp — 4px corners, square buttons' },
  { value: 'soft', label: 'Soft — 12px corners, rounded buttons' },
  { value: 'round', label: 'Round — 12px corners, pill buttons (default)' },
]
// Every pairing but Custom is a system stack: it costs a visitor nothing to download.
const FONT_ITEMS = [
  { value: 'sans', label: 'Sans — Figtree throughout (default)' },
  { value: 'editorial', label: 'Editorial — serif headings, sans body' },
  { value: 'serif', label: 'Serif — serif throughout' },
  { value: 'humanist', label: 'Humanist — warm, open sans' },
  { value: 'geometric', label: 'Geometric — round, even sans' },
  { value: 'slab', label: 'Slab — slab-serif headings, sans body' },
  { value: 'mono', label: 'Mono — monospace throughout' },
  { value: 'system', label: "System — each visitor's own interface font" },
  { value: 'custom', label: 'Custom — choose from the font library' },
]
const BACKGROUND_ITEMS = [
  { value: 'plain', label: 'Plain — white page, tinted panels (default)' },
  { value: 'tinted', label: 'Tinted — tinted page, white panels' },
]
const COLOR_MODE_ITEMS = [
  { value: 'system', label: "System — follows each visitor's device; visitors can switch" },
  { value: 'light', label: 'Light — always light' },
  { value: 'dark', label: 'Dark — always dark' },
]
const neutralItems = [
  ...NEUTRAL_FAMILIES.map((f) => ({ value: f.value, label: f.value })),
  { value: 'custom', label: 'Custom — your own colours' },
]
const neutralSwatch = computed(() =>
  form.theme_neutral === 'custom'
    ? (neutralCustom.value?.bg ?? '#ffffff')
    : (NEUTRAL_FAMILIES.find((f) => f.value === form.theme_neutral)?.swatch ?? '#64748b'),
)

// ── The palette (custom palette spec §2, §5.1) ───────────────────────────────────────────────
// The form keeps each palette key as the JSON string the server stores; these read and write it.
const NEUTRAL_KEYS: NeutralKey[] = ['bg', 'surface', 'surface_2', 'ink', 'muted', 'line']

function parseJson(value: string | undefined): Record<string, unknown> | null {
  if (!value) return null
  try {
    const parsed: unknown = JSON.parse(value)
    return typeof parsed === 'object' && parsed !== null
      ? (parsed as Record<string, unknown>)
      : null
  } catch {
    return null
  }
}

const neutralCustom = computed<Record<NeutralKey, string> | null>(() => {
  const parsed = parseJson(form.theme_neutral_custom)
  if (parsed === null) return null
  const out = {} as Record<NeutralKey, string>
  for (const key of NEUTRAL_KEYS) out[key] = String(parsed[key] ?? '')
  return out
})
function setNeutralCustom(next: Record<NeutralKey, string>): void {
  form.theme_neutral_custom = JSON.stringify(next)
}

// ── The brand colours (custom palette spec §2.3, §5.1) ─────────────────────────────────────────
// Two readings of the stored list, kept apart (brand colour list plan ruling 11):
// - editBase: the list the rows were edited from; its revision is what Save sends as `base`. It
//   moves only when the rows take its values — a refetch while the rows hold no brand edit, this
//   editor's own save, or its own Clear when nothing else changed in between — so a revision always
//   travels with the values it describes and a stale save is refused, never sent as current.
// - seen: the newest list observed anywhere; it only numbers new rows for the preview.
// The rows and their base have ONE owner, the watcher below: useSettingsForm leaves
// `theme_brand_colors` to this page (`manual`), so rows and revision are always installed together.
const editBase = ref(parseStored(undefined))
const seen = ref(editBase.value)
let brandsLoaded = false
const storedBrands = computed(() => editBase.value)
const brandRows = computed<BrandRow[]>(() => parseDraft(form.theme_brand_colors))
function setBrandRows(next: BrandRow[]): void {
  form.theme_brand_colors = serializeDraft(next)
}
watch(
  () => (data.value === undefined ? undefined : (data.value.theme_brand_colors ?? '')),
  (json) => {
    if (json === undefined) return // the settings have not arrived yet
    const observed = parseStored(json)
    // The first reading replaces the empty start outright: newer() keeps the first of two
    // revision-0 lists, which would drop a migrated list's removed ids from the preview's numbering.
    seen.value = brandsLoaded ? newer(seen.value, observed) : observed
    // The first settings always install the rows with their revision (a migrated list is revision 0
    // with colours). After that a newer list replaces the rows only while they hold no brand edit;
    // edited rows keep the base they began from, and their save is refused if it is stale.
    const first = !brandsLoaded
    if (
      first ||
      (observed.revision > editBase.value.revision && matches(brandRows.value, editBase.value))
    ) {
      brandsLoaded = true
      adopt({ theme_brand_colors: serializeDraft(parseDraft(json)) })
      editBase.value = observed
    }
  },
  { immediate: true },
)
/** A Clear's own result: the row leaves; the base moves only if nothing else changed in between. */
function onBrandCleared(id: number, written: string | null): void {
  adopt({ theme_brand_colors: serializeDraft(brandRows.value.filter((row) => row.id !== id)) })
  if (written === null) return
  const after = parseStored(written)
  seen.value = newer(seen.value, after)
  if (after.revision === editBase.value.revision + 1) {
    editBase.value = after
    adopt({ theme_brand_colors: serializeDraft(dropRemoved(brandRows.value, after)) })
  }
}
const brandLimit = computed(() => styleSchema.value?.palette?.limit ?? 3)
/** The message a refused list came back with, shown under the rows until the next save. */
const brandError = ref<string | null>(null)
/** Why the chosen theme was refused; it can name many files, so it stays until the next save. */
const themeError = ref<string | null>(null)

// The family the form had before Custom: Custom's first values come from it, and Reset returns to it.
const lastFamily = ref(form.theme_neutral === 'custom' ? '' : form.theme_neutral)
watch(
  () => form.theme_neutral,
  async (next, previous) => {
    if (next !== 'custom') {
      lastFamily.value = next
      return
    }
    const family = previous && previous !== 'custom' ? previous : lastFamily.value || 'slate'
    if (form.theme_dark_base === '') form.theme_dark_base = family
    if (neutralCustom.value !== null) return // stored or already edited: never pre-filled again
    try {
      const look = await previewPalette({ theme_neutral: family, palette: emptyPalette() })
      const light = look.values.light
      if (form.theme_neutral === 'custom' && neutralCustom.value === null) {
        setNeutralCustom({
          bg: light.background ?? '#ffffff',
          surface: light.surface ?? '#ffffff',
          surface_2: light['surface-2'] ?? '#ffffff',
          ink: light.text ?? '#000000',
          muted: light.muted ?? '#666666',
          line: light.line ?? '#dddddd',
        })
      }
    } catch {
      // the six fields stay empty to fill in by hand
    }
  },
)
function resetNeutral(): void {
  form.theme_neutral = form.theme_dark_base || lastFamily.value || 'slate'
  form.theme_neutral_custom = ''
}
function emptyPalette(): PaletteLook['palette'] {
  return { neutral_custom: null, dark_base: null, brands: [] }
}
const resetFamily = computed(() => form.theme_dark_base || lastFamily.value || 'slate')

const { data: styleSchema } = useStyleSchema()
// Whether the site has a dark mode at all (System or Dark): the pending choice, so the dark base
// shows or hides as soon as the colour mode changes.
const colorMode = computed(() =>
  form.theme_color_mode
    ? form.theme_color_mode !== 'light'
    : styleSchema.value?.palette?.color_mode !== false,
)
const schemaSlots = computed(() => styleSchema.value?.palette?.slots ?? {})

/** The pending palette: what the preview frames and the contrast checks judge. */
const pendingPalette = computed<PaletteLook['palette']>(() => {
  return {
    neutral_custom: form.theme_neutral === 'custom' ? neutralCustom.value : null,
    dark_base: form.theme_dark_base || null,
    // New rows are numbered above every id seen anywhere (never stored: the save assigns ids).
    brands: previewBrands(brandRows.value, seen.value),
  }
})
/** The saved palette, read as the form reads it. */
const savedPalette = computed<PaletteLook['palette']>(() => {
  const stored = data.value as Record<string, string | undefined> | undefined
  const custom = parseJson(stored?.theme_neutral_custom)
  const brands = storedBrands.value.colors.map((c) => ({ id: c.id, name: c.name, hex: c.hex }))
  return {
    neutral_custom:
      stored?.theme_neutral === 'custom' && custom !== null
        ? (Object.fromEntries(NEUTRAL_KEYS.map((k) => [k, String(custom[k] ?? '')])) as Record<
            NeutralKey,
            string
          >)
        : null,
    dark_base: stored?.theme_dark_base || null,
    brands,
  }
})
const paletteChanged = computed(
  () => JSON.stringify(pendingPalette.value) !== JSON.stringify(savedPalette.value),
)
const contrastLook = computed<PaletteLook>(() => ({
  theme_accent: form.theme_accent,
  theme_neutral: form.theme_neutral,
  theme_background: form.theme_background,
  palette: pendingPalette.value,
}))

// The running replacements (custom palette spec §4.4): their progress, refreshed every 2 s while
// one runs; when the last one ends, the palette is read again.
const jobs = ref<PaletteJob[]>([])
let jobTimer: ReturnType<typeof setInterval> | null = null
const queryCache = useQueryCache()
async function loadJobs(): Promise<void> {
  try {
    const before = jobs.value.some((j) => j.status === 'running')
    jobs.value = await fetchPaletteJobs()
    const running = jobs.value.some((j) => j.status === 'running')
    if (running && jobTimer === null) jobTimer = setInterval(() => void loadJobs(), 2000)
    if (!running && jobTimer !== null) {
      clearInterval(jobTimer)
      jobTimer = null
    }
    if (before && !running) {
      void queryCache.invalidateQueries({ key: qk.styleSchema() })
      void queryCache.invalidateQueries({ key: ['settings', 'general'] })
    }
  } catch {
    jobs.value = []
  }
}
onMounted(() => void loadJobs())
onBeforeUnmount(() => {
  if (jobTimer !== null) clearInterval(jobTimer)
})

/** Clear opens the usage dialog: Clear when nothing uses the colour, else Replace with…. */
const clearing = ref<number | null>(null)
function onClearBrand(id: number): void {
  clearing.value = id
}
const clearingName = computed(() =>
  clearing.value === null
    ? ''
    : (styleSchema.value?.palette?.labels[`color.brand-${clearing.value}`] ??
      `Brand ${clearing.value}`),
)
/** A clear or a replacement started: read the palette, the settings and the jobs again. */
function onPaletteChanged(result?: { cleared: number; brandColors: string | null }): void {
  if (result !== undefined) onBrandCleared(result.cleared, result.brandColors)
  void queryCache.invalidateQueries({ key: qk.styleSchema() })
  void queryCache.invalidateQueries({ key: ['settings', 'general'] })
  appearanceChanges.notify('appearance')
  void loadJobs()
}

/**
 * This page's keys as the server should take them: a palette key only when it changed — a brand
 * colour only once it is a name and a colour (Clear is how one is taken off), the dark base never
 * as '' — and the rest as they stand.
 */
function savePayload(): Record<string, unknown> {
  const out: Record<string, unknown> = { ...payload() }
  const stored = (key: string) =>
    String((data.value as Record<string, unknown> | undefined)?.[key] ?? '')
  const brands = submission(brandRows.value, storedBrands.value)
  if (brands === null) delete out.theme_brand_colors
  else out.theme_brand_colors = brands.json
  if (form.theme_neutral_custom === stored('theme_neutral_custom')) delete out.theme_neutral_custom
  if (form.theme_dark_base === '' || form.theme_dark_base === stored('theme_dark_base'))
    delete out.theme_dark_base
  return out
}

/** What the preview frames: the look as it stands in the form, saved or not. */
const pendingLook = computed(() => ({
  // The palette rides along only once it differs from the saved one (custom palette spec §5.1).
  ...(paletteChanged.value ? { palette: pendingPalette.value } : {}),
  // Only a theme OTHER than the live one is previewed as a theme; see PendingLook.
  theme: form.theme !== '' && form.theme !== (data.value?.theme ?? '') ? form.theme : '',
  accent: form.theme_accent,
  neutral: form.theme_neutral,
  radius: form.theme_radius,
  font: form.theme_font,
  background: form.theme_background,
  // Custom's families ride along only with the pairing that uses them. `none` is a saved family
  // taken off but not yet saved: '' would mean "as saved" to the preview.
  ...(form.theme_font === 'custom'
    ? {
        font_text_family: form.theme_font_text_family || 'none',
        font_headings_family: form.theme_font_headings_family || 'none',
      }
    : {}),
}))

// Live theme options (theme-setting spec §4): fetched from the render pack. A fetch failure (pack
// absent, no permission) or a body without the list hides the Theme tab once the load ends; while
// it is pending the tab stays, so a page opened on Theme never jumps there from Colours.
const themeCards = ref<ThemeCard[]>([])
const themesLoaded = ref(false)
/** What this user may do with the themes; null where the server says nothing of it. */
const manage = ref<ThemeManagement | null>(null)
const mayUpload = computed(() => manage.value?.allowed === true)
/** An answer from before `download` was there: whoever may change themes may do this too. */
const mayDownload = computed(() => manage.value?.download ?? mayUpload.value)
async function loadThemes(): Promise<ThemeCard[]> {
  const answer = await fetchRenderThemes()
  // A body without the list must not be assigned — the template reads its length.
  const cards: unknown = answer.cards
  themeCards.value = Array.isArray(cards) ? (cards as ThemeCard[]) : []
  manage.value = answer.manage ?? null
  // A theme that was chosen here and is gone cannot be saved: the choice goes back to the live one.
  const isThere = (name?: string) => themeCards.value.some((card) => card.name === name)
  if (!isThere(form.theme) && isThere(data.value?.theme)) form.theme = data.value!.theme!
  return themeCards.value
}
onMounted(async () => {
  try {
    await loadThemes()
  } catch {
    themeCards.value = []
  } finally {
    themesLoaded.value = true
  }
})

// ── Changing and downloading themes ───────────────────────────────────────────────────────────
const uploading = ref(false)
const isWritable = computed(() => manage.value?.writable !== false)
function openUpload(): void {
  uploading.value = true
}
/** Counts what the preview cannot know of: the theme it shows has other files now. */
const changedFiles = ref(0)
/**
 * Reads again what hangs on the themes. What is being edited here stays, and so does what is shown when it
 * cannot be read.
 *
 * @param isLive whether visitors got another theme, or another version, by it
 * @param name of the theme that was changed
 */
function themesChanged(isLive: boolean, name: string): void {
  if (isLive || name === form.theme) changedFiles.value++
  themeOutcome.changed(isLive)
}
async function onInstalled(theme: { name: string; title: string; live: boolean }): Promise<void> {
  // The list that is shown stays when it cannot be read again.
  const isListed = await loadThemes().then(
    (cards) => cards.some((card) => card.name === theme.name),
    () => false,
  )
  themesChanged(theme.live, theme.name)
  success(
    theme.live ? `${theme.title} is installed and live` : `${theme.title} is installed`,
    !isListed
      ? 'Reload this page to see it in the list.'
      : theme.live
        ? 'Visitors see it on the next page view.'
        : 'Choose it to see it in the preview. Save makes it live.',
  )
}

type ThemeAction = 'replace' | 'restore' | 'delete'
/** The theme that is changed, and by what; it stays until the next one, for a dialog that is closing. */
const changing = shallowRef<{
  action: ThemeAction
  card: ThemeCard
  from: HTMLElement | null
} | null>(null)
const isChanging = ref(false)
/** As the list has it now: a dialog can be open before the list was read again after the last change. */
const changingCard = computed(() => {
  const card = changing.value?.card
  return themeCards.value.find((one) => one.name === card?.name) ?? card
})
function openChange(action: ThemeAction, card: ThemeCard, from: HTMLElement | null): void {
  changing.value = { action, card, from }
  isChanging.value = true
}
/** For a dialog that cannot tell whether a change was made: then it was, as far as this page goes. */
async function readThemesAgain(): Promise<ThemeCard[]> {
  // The others are told whether or not the list can be read here.
  return loadThemes().finally(() => themesChanged(true, ''))
}
/** @param left why some files of a deleted theme are on the server still: its dialog says so */
async function onChanged({ live, left = null }: { live: boolean; left?: string | null }) {
  const { action, card, from } = changing.value!
  const isRead = await loadThemes().then(
    () => true,
    () => false,
  )
  if (!isRead && action === 'delete') {
    themeCards.value = themeCards.value.filter((one) => one.name !== card.name)
  }
  // Its menu may have had the focus already.
  if (action === 'delete' && from !== null) void focusGallery()
  themesChanged(live, card.name)
  if (left !== null) return
  success(
    {
      replace: `${card.title} was replaced`,
      restore: `The previous version of ${card.title} is back`,
      delete: `${card.title} is deleted`,
    }[action],
    action === 'delete'
      ? undefined
      : !isRead
        ? 'Reload this page to see it in the list.'
        : live
          ? 'Visitors see it on the next page view.'
          : undefined,
  )
}
const downloading = ref(false)
const downloadOf = ref<ThemeCard | null>(null)
const downloadFrom = shallowRef<HTMLElement | null>(null)
function openDownload(card: ThemeCard, from: HTMLElement | null): void {
  downloadOf.value = card
  downloadFrom.value = from
  downloading.value = true
}

// ── The tabs (appearance tabs spec §2–§3) ─────────────────────────────────────────────────────
// The open tab is the URL's ?tab= — the default leaves it out — so a refresh, a shared link, and
// back and forward all open the same tab. A tab the user picks is pushed, so Back returns to the
// last one; the panels are UTabs' own and never unmount, so nothing unsaved is lost.
const route = useRoute()
const router = useRouter()
const tabs = computed(() => availableTabs(!themesLoaded.value || themeCards.value.length > 0))
const tab = computed<AppearanceTab>({
  get: () => tabFromQuery(route.query.tab, tabs.value),
  set: (next) => {
    const query = { ...route.query }
    if (next === tabs.value[0]) delete query.tab
    else query.tab = next
    void router.push({ query })
  },
})
// Each item names its panel's slot: `#theme`, `#colours`, … below.
const tabItems = computed(() =>
  tabs.value.map((value) => ({ label: TAB_LABELS[value], value, slot: value })),
)

/** The keys Save would send that differ from what is stored: each one's tab shows a dot. */
/** What the last successful save stored, until the settings are read again: the dots' reference. */
const savedSettings = ref<Record<string, unknown> | null>(null)
watch(data, () => {
  savedSettings.value = null
})
const dirtyTabs = computed(() => {
  const stored = (savedSettings.value ?? data.value ?? {}) as Record<string, unknown>
  const out = savePayload()
  const tabs = tabsHolding(
    Object.keys(out).filter((key) => String(out[key] ?? '') !== String(stored[key] ?? '')),
  )
  // A brand colour row Save would not send yet (a name with no colour) is still unsaved work.
  if (!matches(brandRows.value, editBase.value)) tabs.add('colours')
  return tabs
})

// Each tab keeps its own scroll position in the panel's scrolling body; a new tab starts at the top.
const tabsColumn = ref<HTMLElement | null>(null)
const scrollOf = new Map<AppearanceTab, number>()
watch(tab, async (next, previous) => {
  const body = tabsColumn.value?.closest<HTMLElement>('[data-slot="body"]')
  if (!body) return
  scrollOf.set(previous, body.scrollTop)
  await nextTick()
  body.scrollTop = scrollOf.get(next) ?? 0
})

// A link to a card on a tab (`/appearance?tab=typefaces#typefaces`) scrolls to it once it shows.
let scrolledTo = ''
watch(
  () => [route.hash, tab.value, themesLoaded.value] as const,
  async ([hash]) => {
    if (!hash || hash === scrolledTo) return
    await nextTick()
    const target = document.getElementById(decodeURIComponent(hash.slice(1)))
    if (!target || target.closest('[hidden]')) return
    scrolledTo = hash
    target.scrollIntoView({ block: 'start' })
  },
  { immediate: true },
)

// An address naming a tab that is not there (a hidden Theme, an unknown name) is corrected to what
// the page shows — a correction, not a history entry.
watch(
  () => [themesLoaded.value, route.query.tab, tab.value] as const,
  ([loaded, queried, shown]) => {
    if (!loaded || queried === undefined || queried === shown) return
    const query = { ...route.query }
    if (shown === tabs.value[0]) delete query.tab
    else query.tab = shown
    void router.replace({ query })
  },
)
/** The tabs holding a field the last refused save named; cleared when the next save starts. */
const errorTabs = ref(new Set<AppearanceTab>())

// AssetField drives the same picker the block editor uses; single asset.
const logoField = { name: 'site_logo', label: '', type: 'asset' } as const
const logoDarkField = { name: 'site_logo_dark', label: '', type: 'asset' } as const
const faviconField = { name: 'site_favicon', label: '', type: 'asset' } as const

// A saved appearance changes every stage's head: the admin's other tabs reload theirs.
const appearanceChanges = useAppearanceChanges()
const themeOutcome = useThemeOutcome(appearanceChanges)
appearanceChanges.onChange((change) => {
  if (change.kind === 'themes') loadThemes().catch(() => undefined)
})

// ── A theme that would hide published content ──────────────────────────────────────────────────
// Such a save is refused with the list of what would disappear. The list belongs to the chosen theme: with
// another one all of it ends, and the next save asks anew. The rest of the form is not touched by it.
const contentLoss = useContentLoss(
  (confirmation) => void store(confirmation),
  () => {
    if (tab.value !== 'theme') sayLoss()
  },
)
const lossNotice = useTemplateRef('lossNotice')
watch(
  () => form.theme,
  () => contentLoss.clear(),
  { flush: 'sync' },
)
async function showLoss(): Promise<void> {
  if (tab.value !== 'theme') {
    const query = { ...route.query }
    delete query.tab // it is the first one
    await router.push({ query })
  }
  // The tab's own scroll position is put back first.
  await nextTick()
  await nextTick()
  lossNotice.value?.focus()
}
/** What the button beside Save says of it on every tab; on a phone only its icon and colour do. */
const LOSS = {
  searching: {
    label: 'Looking for content…',
    icon: 'i-lucide-loader-circle',
    color: 'neutral',
    why: 'Thallo is still looking for content that this theme would hide.',
  },
  failed: {
    label: 'Could not finish looking',
    icon: 'i-lucide-circle-x',
    color: 'error',
    why: 'Thallo could not finish looking for content that this theme would hide. Try again on the Theme tab.',
  },
  ready: {
    label: 'See what disappears',
    icon: 'i-lucide-triangle-alert',
    color: 'warning',
    why: 'First tick “Hide these blocks from visitors” on the Theme tab.',
  },
  old: { label: 'The list is too old', icon: 'i-lucide-clock-alert', color: 'error', why: '' },
  stopped: { label: 'Nothing was saved', icon: 'i-lucide-circle-x', color: 'error', why: '' },
} as const
const lossState = computed(() => {
  const { stage, isWaiting, problem } = contentLoss
  return stage.value !== null && (isWaiting.value || problem.value !== '')
    ? LOSS[stage.value]
    : null
})
/** For whoever does not see the notice. */
function sayLoss(): void {
  if (lossState.value === null) return
  warning(lossState.value.label, contentLoss.problem.value || lossState.value.why)
}
/** Nobody is taken away from a field by an answer that comes late. */
const isTyping = () =>
  document.activeElement?.matches(
    'textarea, select, [contenteditable="true"], input:not([type="checkbox"], [type="radio"])',
  ) === true
const liveCard = computed(() => themeCards.value.find((card) => card.name === data.value?.theme))
function keepLiveTheme(): void {
  form.theme = liveCard.value!.name
  void focusGallery()
}

/** The form as it was when Save was pressed: all that this press saves, however long it takes. */
const whatToSave = () => ({
  body: savePayload(),
  sent: payload(),
  brands: submission(brandRows.value, storedBrands.value),
})
let asked: ReturnType<typeof whatToSave> | null = null

async function onSave(): Promise<void> {
  if (contentLoss.isWaiting.value) return
  contentLoss.pressed()
  asked = whatToSave()
  await store(contentLoss.confirmation.value, true)
}

/**
 * @param confirmation of what the theme hides, where it was confirmed
 * @param isPressed false where it goes on by itself: then the focus stays where its owner is by now
 */
async function store(confirmation: string | null, isPressed = false): Promise<void> {
  if (asked === null) return
  const { body, sent, brands } = asked
  const round = contentLoss.round()
  errorTabs.value = new Set()
  brandError.value = null
  themeError.value = null
  try {
    const result = await save.mutateAsync({
      ...body,
      ...(confirmation === null ? {} : { hide_blocks: confirmation }),
    })
    contentLoss.clear()
    if (!isPressed) void focusGallery() // the notice may have had the focus
    savedSettings.value = result as unknown as Record<string, unknown>
    if (brands !== null) {
      // The list this save committed (the server captures it in the save's transaction, plan ruling
      // 13): the new rows take its ids, in the rows as they are now and in what was sent, so
      // "nothing changed since" compares like with like; and it is the new base.
      const committed = parseStored(result.theme_brand_colors)
      // A colour whose row was removed while the save was in flight is saved now: it comes back.
      const rows = adoptIds(brandRows.value, brands.keys, committed)
      adopt({ theme_brand_colors: serializeDraft(keepCommitted(rows, brands.keys, committed)) })
      sent.theme_brand_colors = serializeDraft(
        adoptIds(parseDraft(sent.theme_brand_colors), brands.keys, committed),
      )
      editBase.value = committed
      seen.value = newer(seen.value, committed)
    }
    saved(sent)
    // adopt() above took in the rows with what was changed in them while the save ran.
    if (!matches(brandRows.value, editBase.value)) dirty.value = true
    appearanceChanges.notify('appearance')
    success('Appearance saved', 'Changes apply on the next page view.')
  } catch (e) {
    const isListed = tabs.value.includes('theme')
    if (isListed && contentLoss.take(e, round)) {
      const { stage } = contentLoss
      const isTheirs = isPressed ? !isTyping() : tab.value === 'theme' && isFocusLost()
      if (stage.value !== null && isTheirs) await showLoss()
      // One that is started again by itself is still the same search.
      else if (isPressed || (stage.value !== 'searching' && tab.value !== 'theme')) sayLoss()
      return
    }
    if (contentLossOf(e) !== null) {
      // Without the themes, this page sends the one it was loaded with, and the site has another by now.
      warning(
        'Nothing was saved',
        isListed
          ? 'The theme that you had chosen would hide some of your content.'
          : 'The theme was changed meanwhile. Reload this page, and make your changes again.',
      )
      return
    }
    const fields = (e as { fieldErrors?: Record<string, string> }).fieldErrors ?? {}
    brandError.value = fields.theme_brand_colors ?? null
    themeError.value = fields.theme ?? null
    // A refused save opens the first tab, in tab order, holding a field it names (spec §3).
    const holding = tabsHolding(Object.keys(fields))
    errorTabs.value = holding
    const first = tabs.value.find((t) => holding.has(t))
    if (first !== undefined) tab.value = first
    notifyError(e, 'Couldn’t save the appearance settings')
  }
}
</script>

<template>
  <UDashboardPanel id="appearance">
    <template #header>
      <UDashboardNavbar title="Appearance">
        <template #right>
          <NotLoaded v-if="status === 'error' && !data" />
          <template v-if="lossState">
            <UButton
              :icon="lossState.icon"
              :color="lossState.color"
              variant="ghost"
              :label="lossState.label"
              :aria-label="lossState.label"
              :ui="{
                label: 'hidden sm:inline',
                leadingIcon:
                  contentLoss.stage.value === 'searching'
                    ? 'animate-spin motion-reduce:animate-none'
                    : '',
              }"
              data-test="content-loss-show"
              @click="() => void showLoss()"
            />
            <span id="appearance-save-why-not" class="sr-only">{{ lossState.why }}</span>
          </template>
          <UChip :show="dirty" color="warning" size="sm">
            <UButton
              icon="i-lucide-save"
              :loading="save.isLoading.value"
              :disabled="!data || contentLoss.isWaiting.value"
              :aria-describedby="
                contentLoss.isWaiting.value ? 'appearance-save-why-not' : undefined
              "
              data-test="appearance-save"
              @click="onSave"
            >
              Save
            </UButton>
          </UChip>
        </template>
      </UDashboardNavbar>
    </template>

    <template #body>
      <div class="mx-auto w-full max-w-[110rem] pb-5">
        <div v-if="status === 'pending'" class="space-y-3">
          <USkeleton class="h-28" />
          <USkeleton class="h-40" />
          <USkeleton class="h-40" />
        </div>
        <!-- The settings in tabs on the left; the homepage wearing them on the right, pinned while
             the cards scroll, whichever tab is open. Below xl the preview comes first, full width. -->
        <div v-else class="grid gap-6 xl:grid-cols-[minmax(0,32rem)_minmax(0,1fr)]">
          <div ref="tabsColumn" class="order-2 xl:order-1">
            <!-- UTabs' own panels, kept mounted: each is wired to its tab (id / aria-labelledby /
                 aria-controls), hidden with the `hidden` attribute, and nothing unsaved is lost on
                 a switch. -->
            <UTabs
              v-model="tab"
              variant="link"
              :items="tabItems"
              :unmount-on-hide="false"
              activation-mode="manual"
              :ui="{
                // The products page's tabs: whole labels, never truncated — at xl the column holds
                // all five, unsaved dots and all — and the active tab underlined. (No sideways scroll:
                // it would clip the underline, which sits a pixel below the strip.)
                // The bar stays put while the tab's content scrolls under it: it sticks over the panel
                // body's top padding (p-4, sm:p-6), so nothing shows through above it.
                list: 'sticky -top-4 z-10 -mt-4 mb-4 bg-default pt-5 sm:-top-6 sm:-mt-6 sm:pt-7',
                trigger: 'shrink-0',
                label: 'overflow-visible text-clip',
              }"
              data-test="appearance-tabs"
            >
              <template #trailing="{ item }">
                <span
                  v-if="errorTabs.has(item.value as AppearanceTab)"
                  class="inline-block size-2 rounded-full bg-error"
                  :data-test="`appearance-tab-error-${item.value}`"
                  ><span class="sr-only">has errors</span></span
                >
                <span
                  v-else-if="dirtyTabs.has(item.value as AppearanceTab)"
                  class="inline-block size-2 rounded-full bg-warning"
                  :data-test="`appearance-tab-dirty-${item.value}`"
                  ><span class="sr-only">unsaved changes</span></span
                >
              </template>

              <template #theme>
                <div class="space-y-6" data-test="appearance-panel-theme">
                  <USkeleton v-if="!themesLoaded" class="h-40" />
                  <UCard v-else-if="themeCards.length > 0" data-test="theme-card">
                    <template #header>
                      <div class="space-y-3">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                          <p class="min-w-0 flex-1 basis-60 text-sm text-muted">
                            Choose one to see it in the preview; Save makes it live on the next page
                            view. To make your own, duplicate a theme in the
                            <RouterLink to="/templates" class="text-primary hover:underline"
                              >Theme editor</RouterLink
                            >.
                          </p>
                          <UButton
                            v-if="mayUpload"
                            icon="i-lucide-upload"
                            color="neutral"
                            variant="outline"
                            label="Upload theme"
                            :disabled="!isWritable"
                            :aria-describedby="isWritable ? undefined : 'theme-upload-why-not'"
                            data-test="theme-upload"
                            @click="openUpload"
                          />
                        </div>
                        <div
                          v-if="manage && mayUpload && !isWritable"
                          id="theme-upload-why-not"
                          class="space-y-1 text-sm text-muted"
                          data-test="theme-upload-why-not"
                        >
                          <p class="wrap-anywhere">{{ manage.reason }}</p>
                          <p v-if="manage.command" class="flex flex-wrap items-center gap-1">
                            <span>You can install a theme from a terminal:</span>
                            <code
                              class="rounded bg-elevated px-1.5 py-0.5 text-xs wrap-anywhere text-default"
                              >{{ manage.command }}</code
                            >
                            <CopyButton :value="manage.command" label="Copy the command" />
                          </p>
                        </div>
                      </div>
                    </template>
                    <ThemeGallery
                      v-model="form.theme"
                      :cards="themeCards"
                      :live="data?.theme ?? ''"
                      :manageable="mayDownload"
                      :changeable="mayUpload"
                      :writable="isWritable"
                      @download="openDownload"
                      @change="openChange"
                    />
                    <p
                      v-if="themeError"
                      role="alert"
                      tabindex="0"
                      class="mt-3 max-h-60 overflow-y-auto text-sm text-error wrap-anywhere"
                      data-test="theme-error"
                    >
                      {{ themeError }}
                    </p>
                    <ContentLossNotice
                      v-if="contentLoss.stage.value && contentLoss.loss.value"
                      ref="lossNotice"
                      v-model:hide="contentLoss.hide.value"
                      class="mt-4"
                      :loss="contentLoss.loss.value"
                      :old="contentLoss.stage.value === 'old'"
                      :note="contentLoss.note.value"
                      :problem="contentLoss.problem.value"
                      :more="contentLoss.hasMore.value"
                      :loading="contentLoss.isLoadingRows.value"
                      @again="contentLoss.tryAgain"
                      @all="contentLoss.showAll"
                    >
                      <UButton
                        v-if="liveCard && liveCard.name !== form.theme"
                        color="neutral"
                        variant="outline"
                        size="sm"
                        :label="`Keep ${liveCard.title}`"
                        :ui="{ label: 'whitespace-normal text-start wrap-anywhere' }"
                        data-test="content-loss-keep"
                        @click="keepLiveTheme"
                      />
                    </ContentLossNotice>
                    <ThemeUploadDialog
                      v-if="manage && mayUpload"
                      v-model:open="uploading"
                      :manage="manage"
                      :reload="readThemesAgain"
                      @installed="onInstalled"
                    />
                    <ThemeUploadDialog
                      v-if="manage && changing?.action === 'replace' && changingCard"
                      v-model:open="isChanging"
                      :manage="manage"
                      :reload="readThemesAgain"
                      :replaces="changingCard"
                      :from="changing.from"
                      @replaced="onChanged"
                    />
                    <ThemeActionDialog
                      v-else-if="changing && changing.action !== 'replace' && changingCard"
                      v-model:open="isChanging"
                      :action="changing.action"
                      :card="changingCard"
                      :from="changing.from"
                      :reload="readThemesAgain"
                      @done="onChanged"
                    />
                    <ThemeDownloadDialog
                      v-if="downloadOf"
                      v-model:open="downloading"
                      :card="downloadOf"
                      :from="downloadFrom"
                    />
                  </UCard>
                </div>
              </template>

              <template #colours>
                <div class="space-y-6" data-test="appearance-panel-colours">
                  <UCard data-test="theme-colors-card">
                    <div class="space-y-6">
                      <p class="text-sm text-muted">
                        Re-skins the theme's tokens only — never changes templates. The default blue
                        / slate reproduces the current look.
                      </p>
                      <!-- One per row, like the design settings below: side by side at this width the longer
                         description wrapped and pushed its select out of line with the other. -->
                      <div class="grid gap-6">
                        <UFormField
                          label="Accent"
                          description="A colour family, or your own brand colour."
                        >
                          <BrandColorField v-model="form.theme_accent" />
                        </UFormField>
                        <UFormField label="Neutral" description="Backgrounds, text, borders.">
                          <div class="flex items-center gap-2">
                            <span
                              class="inline-block size-4 rounded-full ring-1 ring-default"
                              :style="{ background: neutralSwatch }"
                              data-test="theme-neutral-swatch"
                            />
                            <USelect
                              v-model="form.theme_neutral"
                              :items="neutralItems"
                              value-key="value"
                              class="w-full"
                              data-test="theme-neutral"
                            />
                          </div>
                        </UFormField>
                        <CustomNeutralFields
                          v-if="form.theme_neutral === 'custom' && neutralCustom"
                          :model-value="neutralCustom"
                          :dark-base="form.theme_dark_base ?? ''"
                          :show-dark-base="colorMode"
                          :family="resetFamily"
                          @update:model-value="setNeutralCustom"
                          @update:dark-base="(v: string) => (form.theme_dark_base = v)"
                          @reset="resetNeutral"
                        />
                        <UFormField
                          v-if="brandLimit > 0"
                          label="Brand colours"
                          description="Named colours every block's colour picker offers."
                        >
                          <template #hint>
                            <span class="tabular-nums" data-test="brand-count"
                              >{{ brandRows.length }} of {{ brandLimit }}</span
                            >
                          </template>
                          <BrandColorsField
                            :rows="brandRows"
                            :palette="schemaSlots"
                            :jobs="jobs"
                            :limit="brandLimit"
                            @update:rows="setBrandRows"
                            @clear="onClearBrand"
                          />
                          <p
                            v-if="brandError"
                            class="mt-2 text-sm text-error"
                            data-test="brand-colors-error"
                          >
                            {{ brandError }}
                          </p>
                        </UFormField>
                        <UFormField label="Contrast">
                          <ContrastChecks :look="contrastLook" />
                        </UFormField>
                        <ClearBrandDialog
                          v-if="clearing !== null"
                          :open="clearing !== null"
                          :id="clearing"
                          :name="clearingName"
                          :palette="styleSchema?.palette"
                          :colours="styleSchema?.vocabulary?.domains.color ?? []"
                          :look="contrastLook"
                          @update:open="(v: boolean) => (v ? null : (clearing = null))"
                          @done="onPaletteChanged"
                        />
                      </div>
                    </div>
                  </UCard>
                </div>
              </template>

              <template #design>
                <div class="space-y-6" data-test="appearance-panel-design">
                  <UCard data-test="theme-design-card">
                    <div class="space-y-6">
                      <p class="text-sm text-muted">
                        Site-wide shape and ground. Each choice re-maps theme tokens only; a button
                        can still pick its own shape.
                      </p>
                      <!-- Stacked: this column is narrow, and each option reads as a sentence. -->
                      <div class="grid gap-6">
                        <UFormField label="Corners" description="Radius of panels and buttons.">
                          <USelect
                            v-model="form.theme_radius"
                            :items="RADIUS_ITEMS"
                            value-key="value"
                            class="w-full"
                            data-test="theme-radius"
                          />
                        </UFormField>
                        <UFormField label="Page ground" description="What the page sits on.">
                          <USelect
                            v-model="form.theme_background"
                            :items="BACKGROUND_ITEMS"
                            value-key="value"
                            class="w-full"
                            data-test="theme-background"
                          />
                        </UFormField>
                        <UFormField
                          label="Colour mode"
                          description="Light or Dark fixes the site to one mode and hides the Color mode switch."
                        >
                          <USelect
                            v-model="form.theme_color_mode"
                            :items="COLOR_MODE_ITEMS"
                            value-key="value"
                            class="w-full"
                            data-test="theme-color-mode"
                          />
                        </UFormField>
                      </div>
                    </div>
                  </UCard>
                </div>
              </template>

              <template #typefaces>
                <div class="space-y-6" data-test="appearance-panel-typefaces">
                  <UCard data-test="theme-typefaces-card">
                    <div class="grid gap-6">
                      <UFormField label="Pairing" description="Headings and body text.">
                        <USelect
                          v-model="form.theme_font"
                          :items="FONT_ITEMS"
                          value-key="value"
                          class="w-full"
                          data-test="theme-font"
                        />
                      </UFormField>
                      <div
                        v-if="form.theme_font === 'custom'"
                        class="space-y-4"
                        data-test="custom-fonts"
                      >
                        <p class="text-xs text-muted">
                          With only a text font, headings use it too; with neither, the theme's own
                          font stays.
                        </p>
                        <!-- Custom's Text and Headings come from the font library (block typeface
                               spec §2.8); Not set leaves the role to its fallback. -->
                        <UFormField label="Text">
                          <FontFamilyPicker
                            v-model="form.theme_font_text_family"
                            label="Text"
                            data-test="font-family-text"
                          />
                        </UFormField>
                        <UFormField label="Headings">
                          <FontFamilyPicker
                            v-model="form.theme_font_headings_family"
                            label="Headings"
                            data-test="font-family-headings"
                          />
                        </UFormField>
                      </div>
                    </div>
                  </UCard>
                  <TypefacesCard />
                </div>
              </template>

              <template #logos>
                <div class="space-y-6" data-test="appearance-panel-logos">
                  <UCard data-test="logos-card">
                    <div class="space-y-6">
                      <!-- One under the other: side by side in this column their descriptions wrapped to
                           different heights and pushed the two upload boxes out of line. A short line
                           says what each is for; the fallback rule sits under the box as help. -->
                      <div class="space-y-6">
                        <UFormField
                          label="Site logo"
                          description="Shown by the Logo block and by themes."
                          help="When unset, the site name is shown instead."
                        >
                          <div data-test="site-logo-picker">
                            <AssetField
                              v-model="form.site_logo"
                              :field="logoField"
                              empty-value=""
                              :library-button="false"
                            />
                          </div>
                        </UFormField>
                        <UFormField
                          label="Site logo (dark)"
                          description="For visitors using a dark colour scheme."
                          help="Falls back to the main logo. Themes without a dark scheme ignore it."
                        >
                          <div data-test="site-logo-dark-picker">
                            <AssetField
                              v-model="form.site_logo_dark"
                              :field="logoDarkField"
                              empty-value=""
                              :library-button="false"
                            />
                          </div>
                        </UFormField>
                      </div>
                      <!-- Site icon (below) -->
                      <div class="space-y-4">
                        <UFormField
                          label="Favicon"
                          description="The site’s icon in browser tabs and bookmarks."
                          help="PNG or SVG, square, 512×512 or larger."
                        >
                          <div data-test="site-favicon-picker">
                            <AssetField
                              v-model="form.site_favicon"
                              :field="faviconField"
                              empty-value=""
                              :library-button="false"
                              :preview="false"
                            />
                          </div>
                        </UFormField>
                        <FaviconPreview
                          v-if="form.site_favicon"
                          :src="blobDisplayUrl(form.site_favicon)"
                          :site-name="siteName"
                        />
                      </div>
                    </div>
                  </UCard>
                </div>
              </template>
            </UTabs>
          </div>
          <div class="order-1 xl:sticky xl:top-0 xl:order-2 xl:self-start">
            <AppearancePreview
              :key="changedFiles"
              :entry="data?.homepage_entry ?? ''"
              :locale="data?.default_locale ?? 'en'"
              :look="pendingLook"
            />
          </div>
        </div>
      </div>
    </template>
  </UDashboardPanel>
</template>
