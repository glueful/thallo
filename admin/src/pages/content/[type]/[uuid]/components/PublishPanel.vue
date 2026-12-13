<script setup lang="ts">
import { homepageButtonState } from '@/utils/homepageButton'
import { computed, ref, watch } from 'vue'
import { useRoutes, useSaveRoute } from '@/queries/routes'
import { usePublish } from '@/queries/publish'
import { usePreview, useThemePreview, buildPreviewUrl } from '@/queries/preview'
import { useGeneralSettings, useGeneralSettingsMutations } from '@/queries/generalSettings'
import { useSchedules, useScheduleMutations } from '@/queries/schedules'
import { useEntryLocales } from '@/queries/entries'
import { useCapabilitiesStore } from '@/stores/capabilities'
import { runtimeConfig } from '@/runtime/config'
import { useNotify } from '@/composables/useNotify'
import { localeStatus } from './localeStatus'
import { useUnsaved } from '@/composables/useUnsaved'

const props = defineProps<{
  uuid: string
  locale: string
  type: string
  /** Slugified entry title — seeds the route input until a route exists or the user edits it. */
  suggestedSlug?: string
}>()
const { success, warning, error: notifyError } = useNotify()

// ── Publication status (the panel's headline state) ─────────────────────────
// Same query key the LocaleSwitcher uses — Pinia Colada dedupes, no extra request.
const { data: entryLocales } = useEntryLocales(() => props.uuid)
const status = computed(() => {
  const summary = (entryLocales.value ?? []).find((s) => s.locale === props.locale)
  return summary ? localeStatus(summary) : null
})
const isPublished = computed(() => status.value?.key === 'published')

// ── Route / slug ──────────────────────────────────────────────────────────
const { data: routes } = useRoutes(() => props.uuid)
const slug = ref('')
const savedSlug = ref('')
const slugTouched = ref(false)
watch(
  routes,
  (r) => {
    const match = r?.find((x) => x.locale === props.locale)
    if (match) {
      slug.value = match.slug
      savedSlug.value = match.slug
    }
  },
  { immediate: true },
)
// No saved route and the user hasn't typed -> the input follows the entry
// title (slugified); one manual keystroke or a real route stops the sync.
// Not before the routes are known: publishing saves the suggestion, over the address there is.
watch(
  [() => props.suggestedSlug, routes],
  ([suggested, known]) => {
    if (known && !slugTouched.value && savedSlug.value === '' && suggested) slug.value = suggested
  },
  { immediate: true },
)
// The save affordance only appears when the slug is actually dirty — routes are
// otherwise not a separate "workflow" competing with Publish.
const slugDirty = computed(() => slug.value !== savedSlug.value)
// The suggestion is nobody's edit.
useUnsaved('Slug', () => slugTouched.value && slugDirty.value)
const saveRoute = useSaveRoute(props.uuid, props.locale)
async function onSaveRoute() {
  try {
    await saveRoute.mutateAsync(slug.value)
    savedSlug.value = slug.value
    success('Route saved')
  } catch (e) {
    notifyError(e, 'Couldn’t save route')
  }
}

// ── Publish / unpublish (state-aware: one primary action at a time) ────────
/**
 * The editor's navbar Publish pins the SAVED draft — and the route this panel shows. A slug
 * still unsaved in the input (the title-derived suggestion on a new page, or an edit) is
 * saved first, so the page never goes live without a URL. Returns false when the save failed
 * (already reported), so the caller stops short of publishing.
 */
async function saveRouteIfDirty(): Promise<boolean> {
  if (!slugDirty.value || slug.value.trim() === '') return true
  try {
    await saveRoute.mutateAsync(slug.value)
    savedSlug.value = slug.value
    return true
  } catch (e) {
    notifyError(e, 'Couldn’t save route')
    return false
  }
}
defineExpose({ saveRouteIfDirty })

const publish = usePublish(props.uuid, props.locale, props.type)
async function onPublish(action: 'publish' | 'unpublish') {
  try {
    await publish.mutateAsync(action)
    success(action === 'publish' ? 'Published' : 'Unpublished')
  } catch (e) {
    notifyError(e, action === 'publish' ? 'Couldn’t publish' : 'Couldn’t unpublish')
  }
}

// ── Preview ─────────────────────────────────────────────────────────────────
// Two preview paths for two deployment models — each button renders ONLY when
// its prerequisite exists (both visible = a genuine hybrid deployment):
// - external preview needs a configured Site preview URL (headless frontend);
// - theme preview needs the render pack (rendered delivery).
const caps = useCapabilitiesStore()
const hasExternalPreview = computed(() =>
  Boolean(generalSettings.value?.site_preview_url || runtimeConfig.sitePreviewUrl),
)
const hasThemePreview = computed(() => caps.isEnabled('thallo.render'))
const preview = usePreview(props.uuid, props.locale)
async function onPreview() {
  try {
    const url = buildPreviewUrl(await preview.mutateAsync())
    if (url) window.open(url, '_blank', 'noopener')
    else warning('No preview URL is configured')
  } catch (e) {
    notifyError(e, 'Preview failed')
  }
}

// ── Preview in theme ─────────────────────────────────────────────────────────
// Shown while Rendered delivery is on; mints on click. theme_url is still
// SERVER-decided (null = rendered delivery turned off since the page loaded), so
// the SPA never builds a theme URL itself.
const themePreview = useThemePreview(props.uuid, props.locale)
async function onThemePreview() {
  try {
    const { themeUrl } = await themePreview.mutateAsync()
    if (themeUrl) window.open(themeUrl, '_blank', 'noopener')
    else warning('Theme preview unavailable — rendered delivery is disabled')
  } catch (e) {
    notifyError(e, 'Preview failed')
  }
}

// ── Homepage (homepage-setting spec §1): the natural finish to the page-
// building flow — design, preview, publish, set home. Write-time validation
// lives server-side (published + publicly delivered); the button is disabled
// with a hint until the entry is published.
const { data: generalSettings } = useGeneralSettings()
const { save: saveSettings } = useGeneralSettingsMutations()
const isHomepage = computed(() => generalSettings.value?.homepage_entry === props.uuid)
// The server refuses a published locale with no saved route, and the list cannot show that —
// gate the button on both so the request is never sent for a page it would refuse.
const homepageButton = computed(() =>
  homepageButtonState({ published: isPublished.value, hasRoute: savedSlug.value !== '' }),
)
async function onSetHomepage() {
  try {
    await saveSettings.mutateAsync({ homepage_entry: props.uuid })
    success('Set as homepage', 'This page now renders at /.')
  } catch (e) {
    notifyError(e, 'Couldn’t set as homepage')
  }
}

// ── Schedule (behind a disclosure — it's the rare path) ─────────────────────
const { data: schedules } = useSchedules(() => props.uuid)
const scheduleOpen = ref(false)
const runAt = ref('')
// What the schedule does when it comes due: publish the draft, or take the entry down.
const scheduleAction = ref<'publish' | 'unpublish'>('publish')
const { create: createSchedule, cancel: cancelSchedule } = useScheduleMutations(
  props.uuid,
  props.locale,
)
async function onSchedule() {
  if (!runAt.value) return
  try {
    await createSchedule.mutateAsync({
      action: scheduleAction.value,
      run_at: new Date(runAt.value).toISOString(),
    })
    runAt.value = ''
    scheduleOpen.value = false
    success(scheduleAction.value === 'publish' ? 'Publish scheduled' : 'Unpublish scheduled')
    scheduleAction.value = 'publish'
  } catch (e) {
    notifyError(e, 'Couldn’t schedule')
  }
}
async function onCancelSchedule(scheduleUuid: string) {
  try {
    await cancelSchedule.mutateAsync(scheduleUuid)
    success('Schedule canceled')
  } catch (e) {
    notifyError(e, 'Couldn’t cancel schedule')
  }
}
const localeSchedules = computed(() =>
  (schedules.value?.schedules ?? []).filter((s) => !s.locale || s.locale === props.locale),
)
// Every schedule waits on the scheduler's cron tick; say so while one is pending and it is not.
const schedulerDown = computed(
  () =>
    schedules.value?.schedulerTicking === false &&
    localeSchedules.value.some((s) => (s.status ?? 'pending') === 'pending'),
)

// Void handler for UButton's typed onClick — an inline toggle returns a value.
function toggleSchedule(): void {
  scheduleOpen.value = !scheduleOpen.value
}
</script>

<template>
  <!-- A tab SECTION, not a card: the editor sidebar's tabbed card provides the chrome;
       the tab label provides the "Publishing" title. -->
  <div data-test="publish-panel">
    <div class="mb-5 flex items-center gap-2">
      <UBadge
        v-if="status"
        :color="status.color"
        :icon="status.icon"
        variant="subtle"
        data-test="publish-status"
      >
        {{ status.label }}
      </UBadge>
      <UBadge
        v-if="isHomepage"
        color="primary"
        variant="subtle"
        icon="i-lucide-house"
        data-test="homepage-badge"
      >
        Home
      </UBadge>
      <span class="flex-1" />
      <UTooltip v-if="hasExternalPreview" text="Preview draft">
        <UButton
          color="neutral"
          variant="ghost"
          icon="i-lucide-eye"
          aria-label="Preview draft"
          data-test="preview"
          :loading="preview.isLoading.value"
          @click="onPreview"
        />
      </UTooltip>
      <UTooltip v-if="hasThemePreview" text="Preview in theme">
        <UButton
          color="neutral"
          variant="ghost"
          icon="i-lucide-panels-top-left"
          aria-label="Preview in theme"
          data-testid="theme-preview"
          :loading="themePreview.isLoading.value"
          @click="onThemePreview"
        />
      </UTooltip>
      <UTooltip v-if="!isHomepage" :text="homepageButton.tooltip">
        <UButton
          color="neutral"
          variant="ghost"
          icon="i-lucide-house"
          aria-label="Set as homepage"
          data-test="set-homepage"
          :disabled="!homepageButton.enabled"
          :loading="saveSettings.isLoading.value"
          @click="onSetHomepage"
        />
      </UTooltip>
    </div>

    <div class="space-y-5">
      <UFormField label="Slug">
        <div class="flex items-center gap-2">
          <UInput
            v-model="slug"
            placeholder="my-page"
            class="flex-1"
            @update:model-value="slugTouched = true"
          />
          <UButton
            v-if="slugDirty"
            variant="subtle"
            data-test="save-route"
            :loading="saveRoute.isLoading.value"
            @click="onSaveRoute"
          >
            Save route
          </UButton>
        </div>
      </UFormField>

      <div class="flex items-center gap-2">
        <!-- The primary Publish/Update action lives in the NAVBAR (next to
             Save draft); the panel keeps the destructive/secondary controls. -->
        <UButton
          v-if="isPublished"
          color="neutral"
          variant="subtle"
          data-test="unpublish"
          :loading="publish.isLoading.value"
          @click="onPublish('unpublish')"
        >
          Unpublish
        </UButton>
        <UButton
          color="neutral"
          variant="ghost"
          icon="i-lucide-clock"
          square
          aria-label="Schedule publish or unpublish"
          data-test="schedule-toggle"
          @click="toggleSchedule()"
        />
      </div>

      <div v-if="scheduleOpen || localeSchedules.length" class="space-y-2">
        <UFieldGroup v-if="scheduleOpen" size="sm">
          <UButton
            v-for="opt in [
              { label: 'Publish', value: 'publish' as const },
              { label: 'Unpublish', value: 'unpublish' as const },
            ]"
            :key="opt.value"
            color="neutral"
            :variant="scheduleAction === opt.value ? 'solid' : 'outline'"
            :aria-pressed="scheduleAction === opt.value"
            :data-test="`schedule-action-${opt.value}`"
            @click="scheduleAction = opt.value"
          >
            {{ opt.label }}
          </UButton>
        </UFieldGroup>
        <div v-if="scheduleOpen" class="flex items-end gap-2">
          <UFormField
            :label="scheduleAction === 'publish' ? 'Publish at' : 'Unpublish at'"
            class="flex-1"
          >
            <UInput v-model="runAt" type="datetime-local" class="w-full" />
          </UFormField>
          <UButton
            variant="subtle"
            data-test="schedule-confirm"
            :disabled="!runAt"
            :loading="createSchedule.isLoading.value"
            @click="onSchedule"
          >
            Schedule
          </UButton>
        </div>
        <p v-if="schedulerDown" class="text-xs text-warning" data-test="scheduler-not-running">
          The scheduler is not running, so this will not happen on time. An administrator needs to
          add its cron entry (Utilities › Health shows the line).
        </p>
        <ul v-if="localeSchedules.length" class="space-y-1">
          <li
            v-for="s in localeSchedules"
            :key="s.uuid"
            class="flex items-center justify-between text-sm"
          >
            <span class="text-muted">
              {{ s.action }} · {{ s.run_at }}
              <UBadge size="sm" variant="subtle">{{ s.status ?? 'pending' }}</UBadge>
              <span
                v-if="s.status === 'failed' && typeof s.failure_reason === 'string'"
                class="block text-xs text-error"
                data-test="schedule-failure"
              >
                {{ s.failure_reason }}
              </span>
            </span>
            <UButton
              color="error"
              variant="ghost"
              size="xs"
              icon="i-lucide-x"
              @click="onCancelSchedule(s.uuid)"
            />
          </li>
        </ul>
      </div>

      <!-- Review/workflow lives INSIDE the publishing tab (one editorial surface, not
           two) but stays its own component — the parent slots it in when the pack is
           enabled. -->
      <template v-if="$slots.default">
        <slot />
      </template>
    </div>
  </div>
</template>
