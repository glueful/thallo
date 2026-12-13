<script setup lang="ts">
import { computed, onMounted, reactive, ref, shallowRef } from 'vue'
import { useRoute } from 'vue-router'
import { useQueryCache } from '@pinia/colada'
import { qk } from '@/queries/keys'
import { ApiError } from '@/api/errors'
import { useNotify } from '@/composables/useNotify'
import { useAppearanceChanges } from '@/composables/useAppearanceChanges'
import { useThemeOutcome } from '@/composables/useThemeOutcome'
import { useUnsavedNames } from '@/composables/useUnsaved'
import { useTenantStore } from '@/stores/tenant'
import {
  deleteTemplate,
  fetchTemplate,
  fetchTemplates,
  saveTemplate,
  violationsFrom,
  type PolicyViolation,
  type TemplateDetail,
  type TemplateRow,
} from '@/queries/templates'
import TemplateEditor from './components/TemplateEditor.vue'
import HistoryPanel from './components/HistoryPanel.vue'
import DuplicateThemeDialog from './components/DuplicateThemeDialog.vue'

const notify = useNotify()
const tenant = useTenantStore()
const theme = ref('')
const themes = ref<string[]>([])
const templates = ref<TemplateRow[]>([])
const query = ref('')
const openFolders = reactive<Record<string, boolean>>({})
const selectedPath = ref<string | null>(null)
const source = ref('')
const origin = ref<string>('')
const isReadOnly = ref(false)
const readonlyReason = ref<string | null>(null)
const violations = ref<PolicyViolation[]>([])
/** Why the site may not use the text as it is stored. */
const storedViolations = ref<PolicyViolation[]>([])
/** Those of a save that was just refused are about the text as it is now. */
const shownViolations = computed(() =>
  violations.value.length > 0 ? violations.value : storedViolations.value,
)
/** What the last save advised without refusing it (custom values that will not apply). */
const warnings = ref<string[]>([])
const queryCache = useQueryCache()
const saving = ref(false)
const historyOpen = ref(false)

/** The theme that the open template is of. A new one with every one opened. */
const from = shallowRef({ theme: '' })
/** The text as it is stored. */
const stored = ref('')
const sameLines = (text: string) => text.replace(/\r\n?/g, '\n')
const isDirty = () =>
  selectedPath.value !== null && sameLines(source.value) !== sameLines(stored.value)
useUnsavedNames(() => (isDirty() ? [selectedPath.value!] : []))

/** Answers to what was asked before the last of these are late, and dropped. */
let openTurn = 0
let listTurn = 0

function show(path: string, theme: string, detail: TemplateDetail | null) {
  selectedPath.value = path
  from.value = { theme: theme || (detail?.theme ?? '') }
  source.value = stored.value = detail?.source ?? ''
  origin.value = detail?.origin ?? 'empty'
  isReadOnly.value = detail?.readonly === true
  readonlyReason.value = detail?.readonly_reason ?? null
  violations.value = []
  storedViolations.value = detail?.violations ?? []
  warnings.value = []
  saving.value = false
  changed.value = null
}

function close() {
  openTurn++
  selectedPath.value = null
  source.value = stored.value = ''
  from.value = { theme: '' }
  historyOpen.value = false
  saving.value = false
}

const groups = computed(() => {
  const q = query.value.trim().toLowerCase()
  const byFamily = new Map<string, TemplateRow[]>()
  for (const t of templates.value) {
    if (t.path === 'custom.css') continue // the pinned Site entry owns it
    if (q !== '' && !t.path.toLowerCase().includes(q)) continue
    const family = t.path.includes('/') ? t.path.split('/')[0]! : 'root'
    if (!byFamily.has(family)) byFamily.set(family, [])
    byFamily.get(family)!.push(t)
  }
  return [...byFamily.entries()].sort(([a], [b]) => a.localeCompare(b))
})

/** The saved custom.css row, when one exists (drives the pinned entry's badge). */
const customCssRow = computed(() => templates.value.find((t) => t.path === 'custom.css'))

/** Searching force-opens matching folders; otherwise the user's toggle state rules. */
const searching = computed(() => query.value.trim() !== '')

/** The list label inside a folder: the path minus the folder prefix. */
function fileName(path: string, family: string): string {
  return path.startsWith(`${family}/`) ? path.slice(family.length + 1) : path
}

/** Switch the theme being edited: reload the listing, drop the selection. */
async function switchTheme(next: string) {
  if (next === theme.value) return
  theme.value = next
  close()
  await loadList()
}

// Duplicate: a server-side copy of the CURRENT theme into themes/{name}/, which is edited next.
const cloneOpen = ref(false)
/** Not for whoever may not change the themes that every workspace uses; an older answer does not say. */
const mayDuplicate = ref(true)

/** Nobody can tell whether a theme was made here, or somebody else made it. */
async function onStale() {
  themeOutcome.changed(true)
  await loadList()
}

async function onDuplicated(made: { theme: string; themes: string[]; live: boolean }) {
  themes.value = made.themes
  themeOutcome.changed(made.live)
  notify.success(
    `Theme “${made.theme}” created`,
    made.live ? 'It is live now, and you are editing it.' : 'You are now editing the new theme.',
  )
  await switchTheme(made.theme)
}

async function loadList() {
  const mine = ++listTurn
  try {
    const result = await fetchTemplates(theme.value)
    if (mine !== listTurn) return
    theme.value = result.theme
    themes.value = result.themes ?? []
    templates.value = result.templates
    mayDuplicate.value = result.manage?.allowed !== false
  } catch (err) {
    if (mine === listTurn) notify.error(err, "Couldn't load templates")
  }
}

/** The theme that was deleted while a template of it was being edited here. */
const goneTheme = ref('')

/** The themes were changed in another tab. What is being typed here stays, whatever became of its theme. */
async function readThemesAgain() {
  if (theme.value === '') return
  const was = theme.value
  const mine = ++listTurn
  try {
    const result = await fetchTemplates(was).catch((err: unknown) => {
      // It is gone; the live one is there.
      if (err instanceof ApiError && err.status === 404) return fetchTemplates('')
      throw err
    })
    if (mine !== listTurn) return
    themes.value = result.themes ?? []
    goneTheme.value = result.theme !== was && isDirty() ? was : ''
    if (goneTheme.value !== '') return
    if (result.theme !== was) close()
    theme.value = result.theme
    templates.value = result.templates
    await readOpenAgain(mine)
  } catch {
    // Nothing was asked for here. The next thing that is opened says what is wrong.
  }
}
const appearanceChanges = useAppearanceChanges()
const themeOutcome = useThemeOutcome(appearanceChanges)
appearanceChanges.onChange((change) => {
  if (change.kind === 'themes') void readThemesAgain()
})

/** Null: custom.css that was never saved, which is empty and no error. */
async function read(path: string, of: string): Promise<TemplateDetail | null> {
  if (path !== 'custom.css') return fetchTemplate(path, of)
  try {
    return { ...(await fetchTemplate(path, of)), readonly: false }
  } catch (err) {
    if (err instanceof ApiError && err.status === 404) return null
    throw err
  }
}

async function open(path: string) {
  const mine = ++openTurn
  const asked = theme.value
  try {
    const detail = await read(path, asked)
    if (mine === openTurn) show(path, asked, detail)
  } catch (err) {
    if (mine !== openTurn) return
    notify.error(err, path === 'custom.css' ? "Couldn't load custom.css" : "Couldn't load template")
  }
}

// ── The open template, changed by somebody else ────────────────────────────────────────────────
/** What is stored now, where that is not what was opened, and something was typed. */
const changed = shallowRef<{
  now: TemplateDetail | null
  /** A Save was not made because of it. */
  stopped: boolean
  /** The theme has no such template any more. */
  gone?: boolean
} | null>(null)
/** Another editor for another text of the same template: its Undo must not bring back the one before. */
const edition = ref(0)
const textOf = (detail: TemplateDetail | null) => sameLines(detail?.source ?? '')

function openNew(now: TemplateDetail | null): void {
  if (textOf(now) !== sameLines(source.value)) edition.value++
  show(selectedPath.value!, from.value.theme, now)
}

/** @param turn of the list that this goes with: whatever reads or saves after it knows better */
async function readOpenAgain(turn: number): Promise<void> {
  const path = selectedPath.value
  const mine = from.value
  const isLate = () => turn !== listTurn || mine !== from.value || saving.value
  if (path === null || isLate()) return
  try {
    const now = await read(path, mine.theme)
    if (isLate()) return
    if (!isDirty() || textOf(now) === sameLines(source.value)) openNew(now)
    else changed.value = textOf(now) === sameLines(stored.value) ? null : { now, stopped: false }
  } catch (err) {
    if (isLate() || !(err instanceof ApiError) || err.status !== 404) return
    if (isDirty()) changed.value = { now: null, stopped: false, gone: true }
    else close()
  }
}

/**
 * Switcher items: never an empty string (SelectItem throws on '') — before the
 * first listing resolves there are simply no items yet.
 */
const themeItems = computed(() => {
  if (themes.value.length > 0) return themes.value
  return theme.value !== '' ? [theme.value] : []
})

/** Syntax mode by extension; twig is the default for everything else. */
const editorLanguage = computed<'twig' | 'css' | 'json' | 'javascript'>(() => {
  const p = selectedPath.value ?? ''
  if (p.endsWith('.css')) return 'css'
  if (p.endsWith('.json')) return 'json'
  if (p.endsWith('.js')) return 'javascript'
  return 'twig'
})

/**
 * Another browser says nothing of what it changed, so what is stored is looked at first.
 *
 * @param over the text that this one may take the place of
 */
async function save(over = stored.value) {
  const path = selectedPath.value
  if (path === null || isReadOnly.value) return
  const mine = from.value
  const text = source.value
  saving.value = true
  violations.value = []
  warnings.value = []
  try {
    // Where it cannot be read, it is saved all the same.
    const now = await read(path, mine.theme).catch(() => undefined)
    if (now !== undefined && ![over, text].some((known) => sameLines(known) === textOf(now))) {
      if (mine === from.value) changed.value = { now, stopped: true }
      else notify.error(new Error('It was changed since you opened it.'), `${path} was not saved`)
      return
    }
    const saved = await saveTemplate(path, text, mine.theme)
    if (mine === from.value) {
      changed.value = null
      warnings.value = saved.warnings ?? []
      origin.value = 'db'
      stored.value = text
      storedViolations.value = []
    }
    notify.success('Template saved — live now')
    // Which targets a block offers Custom on follows its template.
    void queryCache.invalidateQueries({ key: qk.blockTypes() })
    await loadList()
  } catch (err) {
    const errs = violationsFrom(err)
    if (mine === from.value && err instanceof ApiError && err.status === 422 && errs.length > 0) {
      violations.value = errs
    } else {
      notify.error(err, "Couldn't save template")
    }
  } finally {
    if (mine === from.value) saving.value = false
  }
}

async function removeOverride() {
  if (!selectedPath.value) return
  const mine = from.value
  try {
    await deleteTemplate(selectedPath.value, mine.theme)
    await reopen('Override removed — filesystem template is live', mine)
  } catch (err) {
    notify.error(err, "Couldn't delete the override")
  }
}

/** Something else of the template is live now: show it. */
async function reopen(what: string, mine = from.value) {
  notify.success(what)
  await loadList()
  if (selectedPath.value && mine === from.value) await open(selectedPath.value)
}

// Void handler for UButton's typed onClick — an inline assignment returns a value.
function openHistory(): void {
  historyOpen.value = true
}

// A link can name the file to open: the block type page links a block's template here, and a
// block template that does not exist yet comes back as a starter, which saving creates.
const route = useRoute()
onMounted(async () => {
  await tenant.ensureLoaded()
  await loadList()
  if (typeof route.query.path === 'string' && route.query.path !== '') {
    await open(route.query.path)
  }
})
</script>

<template>
  <UDashboardPanel id="templates">
    <template #header>
      <UDashboardNavbar title="Theme editor" />
    </template>

    <template #body>
      <div class="flex h-full min-h-0 gap-4" data-test="templates-page">
        <aside class="flex w-80 shrink-0 flex-col gap-2">
          <div class="flex items-center gap-2">
            <UIcon name="i-lucide-palette" class="size-4 shrink-0 text-muted" />
            <!-- Always rendered — with one theme it still shows WHERE switching
                 lives; more themes appear here as soon as themes/{name}/ exists. -->
            <USelect
              :model-value="theme || undefined"
              :items="themeItems"
              placeholder="Theme"
              class="w-full"
              size="sm"
              data-test="theme-select"
              @update:model-value="switchTheme($event as string)"
            />
            <UButton
              v-if="mayDuplicate"
              :disabled="theme === ''"
              size="sm"
              variant="ghost"
              color="neutral"
              icon="i-lucide-copy-plus"
              aria-label="Duplicate this theme"
              title="Duplicate this theme"
              data-test="clone-theme-open"
              @click="cloneOpen = true"
            />
          </div>
          <UInput
            v-model="query"
            icon="i-lucide-search"
            placeholder="Filter templates…"
            size="sm"
            data-test="template-search"
          />
          <div class="min-h-0 flex-1 space-y-1 overflow-y-auto pr-1">
            <!-- Site custom CSS (custom-css spec §5): pinned, always visible. -->
            <div class="border-b border-default pb-1">
              <p class="px-2 pb-0.5 text-xs font-semibold text-muted">Site</p>
              <button
                class="flex w-full items-center gap-2 rounded px-2 py-1 text-left text-sm hover:bg-elevated"
                :class="{ 'bg-elevated': selectedPath === 'custom.css' }"
                data-test="template-item-custom.css"
                @click="open('custom.css')"
              >
                <UIcon name="i-lucide-paintbrush" class="size-4 shrink-0 text-muted" />
                <span class="min-w-0 flex-1 truncate">custom.css</span>
                <UBadge size="xs" :color="customCssRow ? 'primary' : 'neutral'" variant="subtle">
                  {{ customCssRow ? 'db' : 'empty' }}
                </UBadge>
              </button>
            </div>
            <UCollapsible
              v-for="[family, rows] in groups"
              :key="family"
              :open="searching ? true : (openFolders[family] ?? family === 'root')"
              :unmount-on-hide="false"
              @update:open="openFolders[family] = $event"
            >
              <UButton
                class="w-full justify-between"
                color="neutral"
                variant="ghost"
                size="sm"
                :data-test="`template-group-${family}`"
              >
                <span class="flex min-w-0 items-center gap-2">
                  <UIcon
                    name="i-lucide-folder"
                    class="size-4 shrink-0 text-muted group-data-[state=open]:hidden"
                  />
                  <UIcon
                    name="i-lucide-folder-open"
                    class="hidden size-4 shrink-0 text-muted group-data-[state=open]:inline-block"
                  />
                  <span class="truncate font-medium">{{ family }}</span>
                  <span class="text-xs text-muted">{{ rows.length }}</span>
                </span>
                <UIcon
                  name="i-lucide-chevron-right"
                  class="size-4 shrink-0 text-muted transition-transform group-data-[state=open]:rotate-90"
                />
              </UButton>
              <template #content>
                <ul class="mt-0.5 space-y-0.5 pl-3">
                  <li v-for="t in rows" :key="t.path">
                    <button
                      class="flex w-full items-center gap-2 rounded px-2 py-1 text-left text-sm hover:bg-elevated"
                      :class="{ 'bg-elevated': t.path === selectedPath }"
                      :data-test="`template-item-${t.path}`"
                      :title="t.path"
                      @click="open(t.path)"
                    >
                      <UIcon name="i-lucide-file-code" class="size-4 shrink-0 text-muted" />
                      <span class="min-w-0 flex-1 truncate">{{ fileName(t.path, family) }}</span>
                      <UBadge
                        size="xs"
                        :color="t.origin === 'db' ? 'primary' : 'neutral'"
                        variant="subtle"
                      >
                        {{ t.readonly ? 'read-only' : t.origin }}
                      </UBadge>
                    </button>
                  </li>
                </ul>
              </template>
            </UCollapsible>
            <p v-if="groups.length === 0" class="px-2 py-4 text-sm text-muted">
              No templates match “{{ query }}”.
            </p>
          </div>
        </aside>

        <USeparator orientation="vertical" class="h-full" />

        <main
          v-if="selectedPath"
          class="flex min-w-0 flex-1 flex-col gap-3"
          data-test="template-detail"
        >
          <div class="flex items-center gap-2">
            <h2 class="min-w-0 flex-1 truncate font-mono text-sm">{{ selectedPath }}</h2>
            <UBadge
              v-if="isReadOnly"
              color="neutral"
              variant="subtle"
              icon="i-lucide-lock"
              data-test="readonly-badge"
            >
              Read-only
            </UBadge>
            <UButton
              v-if="!isReadOnly && origin === 'db'"
              data-test="history-button"
              variant="ghost"
              color="neutral"
              icon="i-lucide-history"
              label="History"
              @click="openHistory()"
            />
            <UButton
              v-if="!isReadOnly && origin === 'db'"
              data-test="delete-override"
              color="error"
              variant="ghost"
              icon="i-lucide-trash-2"
              label="Delete override"
              @click="removeOverride"
            />
            <UButton
              v-if="!isReadOnly"
              data-test="save-template"
              :loading="saving"
              icon="i-lucide-save"
              label="Save"
              @click="() => save()"
            />
          </div>

          <div
            v-if="changed"
            role="alert"
            class="flex flex-wrap items-center gap-2 text-sm text-warning"
            data-test="template-changed"
          >
            <span class="wrap-anywhere">{{
              changed.gone
                ? 'The theme was changed and has no such template any more: your text is based on an earlier version.'
                : changed.stopped
                  ? 'This template was changed since you opened it, so your text was not saved.'
                  : 'This template was changed since you opened it: your text is based on an earlier version.'
            }}</span>
            <template v-if="!changed.gone">
              <UButton
                v-if="changed.stopped"
                size="xs"
                color="neutral"
                variant="outline"
                label="Save anyway"
                :disabled="saving"
                data-test="save-anyway"
                @click="() => save(changed!.now?.source ?? '')"
              />
              <UButton
                size="xs"
                color="neutral"
                variant="outline"
                label="Open the new one"
                :disabled="saving"
                data-test="open-new"
                @click="() => openNew(changed!.now)"
              />
            </template>
          </div>

          <p
            v-if="goneTheme !== '' && from.theme === goneTheme"
            role="alert"
            class="text-sm text-error wrap-anywhere"
            data-test="theme-gone"
          >
            The theme “{{ goneTheme }}” was deleted, so this cannot be saved. Copy what you need,
            then choose another theme.
          </p>
          <p
            v-if="isReadOnly && readonlyReason"
            class="text-xs text-muted"
            data-test="readonly-note"
          >
            {{ readonlyReason }}
          </p>
          <p v-else-if="isReadOnly" class="text-xs text-muted" data-test="readonly-note">
            Read-only theme file — browse it for class names, then override them in
            <code>custom.css</code>.
          </p>
          <p
            v-else-if="selectedPath === 'custom.css'"
            class="text-xs text-muted"
            data-test="custom-css-note"
          >
            Loaded after the theme stylesheets on every page — target blocks via their
            <code>thallo-block-*</code> classes. Site styling for trusted operators; this is not a
            content-editing surface.
          </p>
          <p
            v-else-if="origin === 'package'"
            class="text-xs text-muted"
            data-test="package-origin-note"
          >
            Package template — saving creates a database override; the package file is never
            modified.
          </p>
          <p
            v-else-if="origin === 'starter'"
            class="text-xs text-muted"
            data-test="starter-origin-note"
          >
            New template — this block type has none yet. The starter already carries its style
            settings and slots; add the markup, then save to create it.
          </p>
          <p v-else-if="origin !== 'db'" class="text-xs text-muted" data-test="fs-origin-note">
            Filesystem template ({{ origin }}) — saving creates a database override that shadows it.
          </p>

          <!-- Only THIS region scrolls: the file header and notes above stay fixed. -->
          <div class="min-h-0 flex-1 space-y-3 overflow-y-auto">
            <!-- An editor for each template: Undo must not bring back the text of the one before. By mode
                 as well, which the editor reads only when it is mounted, as it does the language. -->
            <TemplateEditor
              :key="`${selectedPath}-${isReadOnly ? 'ro' : 'rw'}-${edition}`"
              v-model="source"
              :language="editorLanguage"
              :readonly="isReadOnly"
            />

            <p
              v-if="storedViolations.length"
              class="text-sm text-error"
              role="status"
              data-test="not-used"
            >
              The site may not be using this edit. Correct these lines and save:
            </p>
            <ul
              v-if="shownViolations.length"
              class="space-y-1 text-sm text-error"
              data-test="violations"
            >
              <li
                v-for="v in shownViolations"
                :key="`${v.line}-${v.message}`"
                data-test="violation"
              >
                Line {{ v.line }}: {{ v.message }}
              </li>
            </ul>

            <div
              v-if="warnings.length"
              class="space-y-1 text-sm text-warning"
              role="status"
              data-test="save-warnings"
            >
              <p>Saved. Custom values set in the editor will not show on these elements yet:</p>
              <ul class="list-disc pl-5">
                <li v-for="w in warnings" :key="w">{{ w }}</li>
              </ul>
            </div>
          </div>

          <HistoryPanel
            v-model:open="historyOpen"
            :theme="from.theme"
            :path="selectedPath"
            @restored="reopen('Version restored — live now')"
          />
        </main>
        <main v-else class="grid flex-1 place-items-center text-sm text-muted">
          Select a template to view or override it.
        </main>

        <DuplicateThemeDialog
          v-model:open="cloneOpen"
          :from="theme"
          @created="onDuplicated"
          @stale="onStale"
        />
      </div>
    </template>
  </UDashboardPanel>
</template>
