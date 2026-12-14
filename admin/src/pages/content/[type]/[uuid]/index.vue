<script setup lang="ts">
import { computed, reactive, ref, watch, watchEffect } from 'vue'
import { useRoute } from 'vue-router'
import { useContentTypes } from '@/queries/contentTypes'
import { fieldLabel } from '@/utils/fieldLabel'
import { restoreDraft, useDraft, useSaveDraft } from '@/queries/drafts'
import { fetchPaletteReplacements } from '@/queries/paletteReplacements'
import { useStyleSchema } from '@/queries/styleSchema'
import { createPaletteReconciler, createReplacementLedger } from '@/editor/paletteReplacements'
import PaletteExpiredNotice from '@/editor/PaletteExpiredNotice.vue'
import { handlePaletteRefusal } from '@/editor/paletteRefusal'
import { useEntryLocales, useCreateLocaleDraft } from '@/queries/entries'
import { usePublish } from '@/queries/publish'
import { localeStatus } from './components/localeStatus'
import { useLocales } from '@/queries/locales'
import { runtimeConfig } from '@/runtime/config'
import type { FieldDef } from '@/fields/types'
import FieldEditor from '@/components/FieldEditor.vue'
import { ApiError, apiErrorCode, apiErrorDetails } from '@/api/errors'
import { publishFailureNotice } from '@/utils/publishNotice'
import { useNotify } from '@/composables/useNotify'
import PublishPanel from './components/PublishPanel.vue'
import SeoPanel from './components/SeoPanel.vue'
import VersionsPanel from './components/VersionsPanel.vue'
import WorkflowPanel from './components/WorkflowPanel.vue'
import { useCapabilitiesStore } from '@/stores/capabilities'
import { useVisibleEditorPanels, type EntryEditorPanelContext } from '@/registry/entryEditorPanels'
import { slugify } from '@/utils/slugify'
import LocaleSwitcher from './components/LocaleSwitcher.vue'
import LocaleRoutesModal from './components/LocaleRoutesModal.vue'
import BulkLocaleMenu from './components/BulkLocaleMenu.vue'
import { useUnsaved } from '@/composables/useUnsaved'

definePage({ meta: { requiresAuth: true } })

const route = useRoute()
const type = computed(() => String(route.params.type))
const uuid = computed(() => String(route.params.uuid))

const caps = useCapabilitiesStore()
const seoEnabled = computed(() => caps.isEnabled('thallo.seo'))
const workflowEnabled = computed(() => caps.isEnabled('thallo.workflow'))

// Sidebar tabs: Publishing is home; SEO joins when its pack is enabled. v-show keeps
// panel state (dirty slug, open schedule) alive across tab switches.
const sideTab = ref('publishing')

const { success, warning, error: notifyError } = useNotify()

// The locale being edited. Starts at the default but is driven by the header switcher; the draft,
// save mutation, and PublishPanel all follow it.
const locale = ref(String(route.query.locale ?? runtimeConfig.defaultLocale))

// Reactive context shared by every manifest-contributed editor panel (entryEditorPanels
// registry). `reactive()` unwraps the underlying refs, so reading `panelCtx.locale` etc.
// from inside a panel's `useGate`/`props` stays live across a locale/route change without
// the editor ever calling into the panel again.
const panelCtx: EntryEditorPanelContext = reactive({ uuid, locale, type })
const visiblePanels = useVisibleEditorPanels(panelCtx)

const sideTabItems = computed(() => [
  { label: 'Publishing', value: 'publishing' },
  ...(seoEnabled.value ? [{ label: 'SEO', value: 'seo' }] : []),
  { label: 'Versions', value: 'versions' },
  ...visiblePanels.value.map((p) => ({ label: p.label, value: p.id })),
])

// A contributed panel's gate can settle to 'hidden' AFTER it was selected (e.g. a capability
// toggles off mid-session). Built-in tabs are never affected — only reset away from a
// panel id that just dropped out of the visible list, so stale panel content never renders.
watch(visiblePanels, (panels) => {
  const builtIn =
    sideTab.value === 'publishing' || sideTab.value === 'seo' || sideTab.value === 'versions'
  if (!builtIn && !panels.some((p) => p.id === sideTab.value)) {
    sideTab.value = 'publishing'
  }
})

// The content-type schema drives the field editor.
const { data: contentTypes } = useContentTypes()
const contentType = computed(() => contentTypes.value?.find((c) => c.slug === type.value))
const hasBlocks = computed(() => (contentType.value?.schema ?? []).some((f) => f.type === 'blocks'))
const schema = computed<FieldDef[]>(() =>
  (contentType.value?.schema ?? []).map((f) => ({
    name: String(f.name ?? ''),
    label: fieldLabel({ name: String(f.name ?? ''), label: f.label }),
    type: (f.type ?? 'string') as FieldDef['type'],
    required: f.required ?? undefined,
    enum: f.enum ?? undefined,
    // Carry the widget hint through so `text` + `rich` renders the RichText (UEditor) editor,
    // matching the content-type preview — without this it falls back to a plain textarea.
    format: (f.format ?? undefined) as FieldDef['format'],
    // Target type for a reference field — drives the searchable picker.
    referenceType: f.reference_type ?? undefined,
    multiple: f.multiple ?? undefined,
    maxItems: f.max_items ?? undefined,
    referenceSlugField: f.reference_slug_field ?? undefined,
  })),
)

// ── Locales ───────────────────────────────────────────────────────────────────
const { data: allLocales } = useLocales()
const enabledLocales = computed(() => (allLocales.value ?? []).filter((l) => l.enabled))
const multiLocale = computed(() => enabledLocales.value.length > 1)
function localeLabel(code: string): string {
  const match = enabledLocales.value.find((l) => l.code === code)
  return match ? `${match.name} (${code})` : code
}

const { data: entryLocales } = useEntryLocales(uuid)
const entryLocaleCodes = computed(() => (entryLocales.value ?? []).map((l) => l.locale))
const localeCopyItems = computed(() =>
  entryLocaleCodes.value.map((code) => ({ label: localeLabel(code), value: code })),
)
const addableLocales = computed(() =>
  enabledLocales.value.filter((l) => !entryLocaleCodes.value.includes(l.code)),
)

// Land on a locale the entry actually has (it may have been authored in a non-default locale). Runs
// once on first load, then leaves the switcher under the user's control.
const localeInitialized = ref(false)
watchEffect(() => {
  if (localeInitialized.value) return
  const codes = entryLocaleCodes.value
  if (!codes.length) return
  if (!codes.includes(locale.value)) {
    locale.value = codes.includes(runtimeConfig.defaultLocale)
      ? runtimeConfig.defaultLocale
      : codes[0]!
  }
  localeInitialized.value = true
})

// Fields shared across locales (not per-locale) — editing them affects every locale.
const sharedFields = computed(() =>
  (contentType.value?.schema ?? []).filter((f) => !f.localized).map((f) => String(f.name)),
)
const showSharedNote = computed(
  () => sharedFields.value.length > 0 && locale.value !== runtimeConfig.defaultLocale,
)

// ── Create a locale version ─────────────────────────────────────────────────────
const createLocale = useCreateLocaleDraft()
const pendingLocale = ref('')
const copyEnabled = ref(true)
const copyFrom = ref('')

function openCreate(code: string) {
  pendingLocale.value = code
  copyEnabled.value = entryLocaleCodes.value.length > 0
  copyFrom.value = locale.value || entryLocaleCodes.value[0] || ''
}

async function confirmCreate() {
  const target = pendingLocale.value
  if (!target) return
  try {
    await createLocale.mutateAsync({
      uuid: uuid.value,
      locale: target,
      sourceLocale: copyEnabled.value ? copyFrom.value || undefined : undefined,
    })
    pendingLocale.value = ''
    locale.value = target
    success(`${localeLabel(target)} version created`)
  } catch (e) {
    notifyError(e, 'Couldn’t create the locale version')
  }
}

// ── Copy content into the current locale (overwrite) ───────────────────────────
const copySource = ref('')
const copySourceOptions = computed(() =>
  entryLocaleCodes.value
    .filter((c) => c !== locale.value)
    .map((c) => ({ label: localeLabel(c), value: c })),
)
function openCopyInto(source: string) {
  copySource.value = source
}
async function confirmCopyInto() {
  const source = copySource.value
  if (!source) return
  try {
    await createLocale.mutateAsync({
      uuid: uuid.value,
      locale: locale.value,
      sourceLocale: source,
      overwrite: true,
    })
    success(`Copied ${localeLabel(source)} content into ${localeLabel(locale.value)}`)
    copySource.value = ''
  } catch (e) {
    notifyError(e, 'Couldn’t copy content')
  }
}

// ── Draft ─────────────────────────────────────────────────────────────────────
const { data: draft, status: draftStatus } = useDraft(uuid, () => locale.value)

// Local editable copy, seeded from the loaded draft. lock_version is echoed back on save for
// optimistic concurrency. Re-seeds whenever the loaded draft changes (including on locale switch).
const fields = ref<Record<string, unknown>>({})
// Server-side validation messages from the last failed save, keyed by field name; cleared on
// the next successful save so a fixed field stops showing its error.
const fieldErrors = ref<Record<string, string>>({})
const lockVersion = ref(0)
/** The form as it was filled. Not the draft: PHP sends one without fields as a list. */
const filled = ref<string | null>(null)
/** The form holds edits the stored draft does not. */
const formDirty = computed(
  () => filled.value !== null && JSON.stringify(fields.value) !== filled.value,
)
useUnsaved('This entry', () => formDirty.value)
// The palette ledger (custom palette spec §5.3): the form has no op history, so a completed
// replacement's record maps the form model; a reload of the draft starts the ledger over.
const { data: styleSchema, refetch: refetchStyleSchema } = useStyleSchema()
const paletteLedger = createReplacementLedger(0)
const paletteExpired = ref(false)
const palette = createPaletteReconciler({
  history: null,
  currentFields: () => fields.value,
  replaceFields: (next) => {
    const isEdited = formDirty.value
    fields.value = next
    // The same was replaced in the stored draft: that is no edit.
    if (!isEdited) filled.value = JSON.stringify(next)
  },
  ledger: paletteLedger,
  fetchRange: fetchPaletteReplacements,
  onExpire: () => {
    paletteExpired.value = true
  },
})
watch(
  draft,
  (d) => {
    if (d) {
      fields.value = { ...d.fields }
      filled.value = JSON.stringify(fields.value)
      lockVersion.value = d.lock_version
      paletteLedger.reset(d.palette_generation)
      paletteExpired.value = false
      // The schema may have arrived first: its batch applies against the new baseline.
      const batch = styleSchema.value?.palette?.replacements
      if (batch) void palette.applyBatch(batch)
    }
  },
  { immediate: true },
)
watch(
  () => styleSchema.value?.palette?.replacements,
  (batch) => {
    if (batch && draft.value) void palette.applyBatch(batch)
  },
)

/** A reload starts the form over from the stored draft and a new ledger. */
function reloadPage(): void {
  window.location.reload()
}

// Restore to draft (Versions tab), on the server (custom palette spec §4.5): the server loads the
// version by id and stores it as the draft, keeping its brand colours trusted; it goes live only
// when published.
type RestoreRequest = { uuid: string; version: number | undefined; fields: Record<string, unknown> }
/**
 * The version waiting for the author's yes: a restore replaces the stored draft at once, and a draft
 * keeps no history of its own (unlike the Design view, there is no undo here).
 */
const pendingRestore = ref<RestoreRequest | null>(null)
const pendingRestoreName = computed(() =>
  pendingRestore.value?.version === undefined
    ? 'that version'
    : `Version ${pendingRestore.value.version}`,
)
function restoreVersionToDraft(v: RestoreRequest): void {
  pendingRestore.value = v
}
async function confirmRestore(): Promise<void> {
  const v = pendingRestore.value
  pendingRestore.value = null
  if (v) await restoreOnServer(v)
}

async function restoreOnServer(v: RestoreRequest) {
  const name = v.version === undefined ? 'That version' : `Version ${v.version}`
  try {
    const res = await restoreDraft(
      uuid.value,
      locale.value,
      v.uuid,
      lockVersion.value,
      paletteLedger.through,
    )
    await palette.restoreFromResponse(res, res.draft.fields, (restored) => {
      fields.value = { ...restored }
    })
    lockVersion.value = res.draft.lock_version
    if (paletteExpired.value) return
    success(`${name} is in your draft`, 'Publish to make it live.')
  } catch (e: unknown) {
    if (e instanceof ApiError && e.status === 409) {
      warning('This draft changed elsewhere', 'Reload to get the latest version before restoring.')
    } else {
      notifyError(e, 'Couldn’t restore that version')
    }
  }
}

const showRoutes = ref(false)

const save = useSaveDraft(uuid.value, () => locale.value, type.value)

// Navbar publish (moved from the panel — the panel keeps unpublish/schedule):
// publishing PINS THE SAVED DRAFT, so a dirty form saves first.
const publish = usePublish(uuid.value, () => locale.value, type.value)
const isPublished = computed(() => {
  const summary = (entryLocales.value ?? []).find((s) => s.locale === locale.value)
  return summary ? localeStatus(summary).key === 'published' : false
})
const publishPanel = ref<InstanceType<typeof PublishPanel> | null>(null)
async function onPublish() {
  // One action, one toast: the saves publishing implies stay silent; failures still report.
  if (!(await onSave({ quiet: true }))) return // never publish past a failed save
  // The route shown in the Publishing panel is part of what "publish" means: an unsaved slug
  // (the title suggestion on a new page) is saved first, or the page goes live with no URL.
  if (!((await publishPanel.value?.saveRouteIfDirty()) ?? true)) return
  try {
    await publish.mutateAsync('publish')
    success(isPublished.value ? 'Updated' : 'Published')
  } catch (e) {
    // A review-gated or forbidden publish is a state, not a fault — say what to do next.
    const notice = publishFailureNotice(e)
    if (notice) {
      warning(notice.title, notice.description)
      return
    }
    notifyError(e, 'Couldn’t publish')
  }
}

async function onSave({ quiet = false }: { quiet?: boolean } = {}): Promise<boolean> {
  try {
    const result = await save.mutateAsync({
      fields: fields.value,
      lock_version: lockVersion.value,
      palette_through: paletteLedger.through,
    })
    fieldErrors.value = {}
    // The stored colours the palette changed, and the replacements not yet seen (custom palette spec §4.5).
    if (result?.data) await palette.adoptPaletteResult(result.data)
    if (!quiet) success('Draft saved')
    return true
  } catch (e: unknown) {
    if (handlePaletteRefusal(e, { warning, refresh: refetchStyleSchema })) return false
    if (e instanceof ApiError && e.status === 422 && Object.keys(e.fieldErrors).length > 0) {
      // Required/invalid fields: mark them inline rather than reporting a failed save.
      fieldErrors.value = e.fieldErrors
      warning('Fix the highlighted fields', 'The draft was not saved.')
      return false
    }
    if (e instanceof ApiError && e.status === 409) {
      if (apiErrorCode(e) === 'BLOCK_MIGRATION_IN_PROGRESS') {
        const blockType = String(apiErrorDetails(e)?.block_type ?? 'a block type')
        warning(
          `Block type “${blockType}” is being migrated`,
          'Saving is blocked until the migration completes — try again shortly.',
        )
      } else {
        warning(
          'This draft changed elsewhere',
          'Reload to get the latest version before saving again.',
        )
      }
    } else {
      notifyError(e, 'Couldn’t save draft')
    }
    return false
  }
}
</script>

<template>
  <UDashboardPanel id="entry-editor">
    <template #header>
      <UDashboardNavbar>
        <template #leading>
          <UButton
            variant="ghost"
            color="neutral"
            icon="i-lucide-arrow-left"
            :to="`/content/${type}`"
            :aria-label="`Back to ${type}`"
          />
        </template>
        <template #title
          ><span class="capitalize">{{ type }}</span></template
        >
        <template #right>
          <LocaleSwitcher
            v-if="multiLocale"
            v-model="locale"
            :summaries="entryLocales ?? []"
            :enabled="enabledLocales"
            :addable="addableLocales"
            @create="openCreate"
          />
          <UDropdownMenu
            v-if="multiLocale && copySourceOptions.length"
            :items="
              copySourceOptions.map((o) => ({
                label: `From ${o.label}`,
                onSelect: () => openCopyInto(o.value),
              }))
            "
            :content="{ align: 'end' }"
          >
            <UButton
              icon="i-lucide-copy"
              color="neutral"
              variant="ghost"
              size="sm"
              aria-label="Copy content into this locale"
            />
          </UDropdownMenu>
          <UButton
            v-if="multiLocale"
            variant="ghost"
            color="neutral"
            icon="i-lucide-signpost"
            aria-label="Manage routes by locale"
            @click="
              () => {
                showRoutes = true
              }
            "
          />
          <BulkLocaleMenu
            v-if="multiLocale"
            :uuid="uuid"
            :type="type"
            :current-locale="locale"
            :summaries="entryLocales ?? []"
            :addable="addableLocales"
          />
          <!-- The Design view edits a blocks field; a type without one has nothing to design. -->
          <UButton
            v-if="hasBlocks"
            variant="outline"
            color="neutral"
            icon="i-lucide-layout-template"
            :to="`/content/${type}/${uuid}/design/${locale}`"
            data-test="design-link"
          >
            Design
          </UButton>
          <UButton
            variant="outline"
            color="neutral"
            icon="i-lucide-save"
            square
            aria-label="Save draft"
            title="Save draft"
            :loading="save.isLoading.value"
            data-test="save-draft"
            @click="
              () => {
                void onSave()
              }
            "
          />
          <UButton :loading="publish.isLoading.value" data-test="navbar-publish" @click="onPublish">
            {{ isPublished ? 'Update' : 'Publish' }}
          </UButton>
        </template>
      </UDashboardNavbar>
    </template>

    <template #body>
      <!-- On large screens the body fills the panel height and each pane scrolls on its own, so the
           page chrome stays put. On small screens it stacks and scrolls normally. -->
      <div class="flex w-full flex-col gap-6 lg:h-full lg:min-h-0 lg:flex-row">
        <!-- Entry content — the primary, wider pane -->
        <div class="min-w-0 lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:pe-1">
          <UCard :ui="{ root: 'ring-0' }">
            <PaletteExpiredNotice :show="paletteExpired" @reload="reloadPage" />
            <UModal
              :open="pendingRestore !== null"
              :title="`Replace your draft with ${pendingRestoreName}?`"
              @update:open="(open: boolean) => (open ? null : (pendingRestore = null))"
            >
              <template #body>
                <p class="text-sm">
                  The draft becomes {{ pendingRestoreName }}, and what the draft holds now
                  {{ formDirty ? '— including your unsaved changes —' : '' }} is replaced; drafts
                  keep no history. Nothing goes live until you publish.
                </p>
              </template>
              <template #footer>
                <div class="flex w-full justify-end gap-2">
                  <UButton
                    color="neutral"
                    variant="ghost"
                    data-test="restore-draft-cancel"
                    @click="pendingRestore = null"
                  >
                    Cancel
                  </UButton>
                  <UButton data-test="restore-draft-confirm" @click="confirmRestore">
                    Replace the draft
                  </UButton>
                </div>
              </template>
            </UModal>
            <UAlert
              v-if="showSharedNote"
              class="mb-4"
              color="neutral"
              variant="subtle"
              icon="i-lucide-link"
              title="Some fields are shared across locales"
              :description="`A new translation starts with a copy of these; after that each language keeps its own: ${sharedFields.join(', ')}.`"
            />
            <div v-if="draftStatus === 'pending'" class="space-y-3">
              <USkeleton v-for="n in 4" :key="n" class="h-10" />
            </div>
            <FieldEditor v-else v-model="fields" :schema="schema" :errors="fieldErrors" />
          </UCard>
        </div>

        <!-- Publishing — the narrower sidebar, its own scroll section. p-1 gives the card's ring room
             on every side: the scroll container would otherwise clip the outline (overflow-y-auto
             makes overflow-x compute to auto, and the top/bottom edges clip at the scroll extremes).
             Keyed by locale so the panel re-seeds its slug/publish state on a locale switch. -->
        <div class="lg:min-h-0 lg:w-96 lg:shrink-0 lg:overflow-y-auto lg:p-1">
          <UCard>
            <!-- The small size: at the default, Publishing, SEO, Versions and Commerce overrun the
                 sidebar's width by a few pixels and every label truncates to an ellipsis. -->
            <UTabs
              v-model="sideTab"
              variant="link"
              size="sm"
              :items="sideTabItems"
              :content="false"
              class="mb-4"
              data-test="editor-side-tabs"
            />
            <PublishPanel
              ref="publishPanel"
              v-show="sideTab === 'publishing'"
              :key="`${uuid}-${locale}`"
              :uuid="uuid"
              :locale="locale"
              :type="type"
              :suggested-slug="typeof fields.title === 'string' ? slugify(fields.title) : ''"
            >
              <!-- Review state shares the Publishing tab — one editorial surface. -->
              <WorkflowPanel
                v-if="workflowEnabled"
                :key="`wf-${uuid}-${locale}`"
                :uuid="uuid"
                :locale="locale"
                :enabled="workflowEnabled"
              />
            </PublishPanel>
            <template v-if="seoEnabled">
              <SeoPanel
                v-show="sideTab === 'seo'"
                :key="`seo-${uuid}-${locale}`"
                :uuid="uuid"
                :locale="locale"
                :enabled="seoEnabled"
              />
            </template>
            <VersionsPanel
              v-show="sideTab === 'versions'"
              :key="`versions-${uuid}-${locale}`"
              :uuid="uuid"
              :locale="locale"
              :type="type"
              @restore-draft="restoreVersionToDraft"
            />
            <component
              :is="panel.component"
              v-for="panel in visiblePanels"
              :key="`${panel.id}-${uuid}-${locale}`"
              v-show="sideTab === panel.id"
              v-bind="panel.props?.(panelCtx) ?? {}"
            />
          </UCard>
        </div>
      </div>
    </template>
  </UDashboardPanel>

  <UModal
    :open="pendingLocale !== ''"
    :title="`Create ${localeLabel(pendingLocale)} version`"
    @update:open="
      (v: boolean) => {
        if (!v) pendingLocale = ''
      }
    "
  >
    <template #body>
      <div class="space-y-4">
        <p class="text-sm text-muted">
          Add a <span class="text-default">{{ localeLabel(pendingLocale) }}</span> draft for this
          entry.
        </p>
        <UCheckbox
          v-if="entryLocaleCodes.length"
          v-model="copyEnabled"
          label="Copy content from an existing locale"
        />
        <UFormField v-if="copyEnabled && entryLocaleCodes.length" label="Copy from">
          <USelect v-model="copyFrom" :items="localeCopyItems" class="w-full" />
        </UFormField>
      </div>
    </template>
    <template #footer>
      <div class="flex w-full justify-end gap-2">
        <UButton
          color="neutral"
          variant="ghost"
          label="Cancel"
          :disabled="createLocale.isLoading.value"
          @click="
            () => {
              pendingLocale = ''
            }
          "
        />
        <UButton
          icon="i-lucide-plus"
          label="Create version"
          :loading="createLocale.isLoading.value"
          @click="confirmCreate"
        />
      </div>
    </template>
  </UModal>

  <UModal
    :open="copySource !== ''"
    title="Copy content into this locale"
    @update:open="
      (v: boolean) => {
        if (!v) copySource = ''
      }
    "
  >
    <template #body>
      <p class="text-sm text-muted">
        Replace the <span class="text-default">{{ localeLabel(locale) }}</span> draft with content
        from <span class="text-default">{{ localeLabel(copySource) }}</span
        >? Shared (non-localized) fields are copied from the source; the target's localized fields
        are cleared for re-translation. This overwrites the current draft.
      </p>
    </template>
    <template #footer>
      <div class="flex w-full justify-end gap-2">
        <UButton
          color="neutral"
          variant="ghost"
          label="Cancel"
          :disabled="createLocale.isLoading.value"
          @click="
            () => {
              copySource = ''
            }
          "
        />
        <UButton
          icon="i-lucide-copy"
          label="Copy content"
          :loading="createLocale.isLoading.value"
          @click="confirmCopyInto"
        />
      </div>
    </template>
  </UModal>

  <LocaleRoutesModal v-model:open="showRoutes" :uuid="uuid" :enabled="enabledLocales" />
</template>
