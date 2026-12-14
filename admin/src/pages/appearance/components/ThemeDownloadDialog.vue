<script setup lang="ts">
// Download a theme: with or without what was changed in the Theme editor. What is left out of the zip, and
// what another site would refuse, is said first; it is the owner's theme, so they can have it all the same.
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import type { ThemeCard } from '@/queries/templates'
import {
  checkThemeDownload,
  downloadTheme,
  themeRefusal,
  type ThemeDownloadCheck,
} from '@/queries/themes'
import { notShown, place } from '@/utils/themeReview'
import { focusBack } from '../focusBack'
import ThemeFindings from './ThemeFindings.vue'

const props = defineProps<{
  open: boolean
  card: ThemeCard
  /** What gets the focus back. */
  from?: HTMLElement | null
}>()
const emit = defineEmits<{ 'update:open': [open: boolean] }>()

const withChanges = ref(true)
const check = ref<ThemeDownloadCheck | null>(null)
const checkFailed = ref(false)
const checking = ref(false)
const downloading = ref(false)
const error = ref('')
/** Of what was asked last; whatever else answers is dropped. */
let current: AbortController | null = null

function stop(): void {
  current?.abort()
  current = null
  checking.value = downloading.value = false
}

async function look(): Promise<void> {
  stop()
  const mine = (current = new AbortController())
  check.value = null
  checkFailed.value = false
  error.value = ''
  checking.value = true
  try {
    const found = await checkThemeDownload(props.card.name, withChanges.value, mine.signal)
    if (current === mine) check.value = found
  } catch {
    if (current === mine) checkFailed.value = true
  } finally {
    if (current === mine) checking.value = false
  }
}
watch(
  // By their values: the card is another object whenever the list was read again.
  [() => props.open, () => props.card.name, withChanges] as const,
  ([open]) => (open ? void look() : stop()),
  { immediate: true },
)
onBeforeUnmount(stop)

async function download(): Promise<void> {
  if (checking.value || downloading.value) return
  const mine = (current = new AbortController())
  downloading.value = true
  error.value = ''
  try {
    await downloadTheme(props.card.name, withChanges.value, mine.signal)
    if (current === mine) emit('update:open', false)
  } catch (e) {
    if (current === mine) {
      error.value = themeRefusal(e).message || 'The connection was lost. Try again.'
    }
  } finally {
    if (current === mine) downloading.value = false
  }
}

const hasProblems = computed(() => (check.value?.problems.length ?? 0) > 0)
</script>

<template>
  <UModal
    :open="open"
    :title="`Download ${card.title}`"
    :content="{ onCloseAutoFocus: (event: Event) => focusBack(event, from) }"
    :ui="{ content: 'sm:max-w-xl', title: 'line-clamp-2 pe-8 wrap-anywhere' }"
    @update:open="(value: boolean) => emit('update:open', value)"
  >
    <template #body>
      <div class="space-y-4">
        <UCheckbox
          v-model="withChanges"
          label="With the changes made in the Theme editor"
          description="Without them, you get the files as they are on the server."
          :disabled="downloading"
          data-test="theme-download-overrides"
        />
        <p role="status" class="text-sm text-muted">
          <template v-if="checking">Checking what goes into the zip…</template>
          <template v-else-if="checkFailed"
            >The theme could not be checked. You can download it all the same.</template
          >
          <template v-else-if="check && !hasProblems"
            >Another Thallo site can install this zip.</template
          >
        </p>
        <div
          v-if="check && hasProblems"
          class="rounded-lg border border-warning/40 bg-warning/5 p-3 text-default"
          data-test="theme-download-problems"
        >
          <ThemeFindings
            title="Another site would refuse this zip. You can download it all the same."
            :rows="check.problems.map((p) => ({ place: place(p), text: p.message }))"
            :more="notShown(check.more, 'problems')"
          />
        </div>
        <ThemeFindings
          v-if="check && check.left_out.length > 0"
          title="Not in the zip:"
          :rows="check.left_out.map((text) => ({ text }))"
          :more="notShown(check.more, 'left_out')"
          data-test="theme-left-out"
        />
        <p v-if="error" role="alert" class="text-sm text-error wrap-anywhere">{{ error }}</p>
      </div>
    </template>
    <template #footer>
      <div class="flex w-full justify-end gap-2">
        <UButton
          color="neutral"
          variant="ghost"
          label="Cancel"
          @click="emit('update:open', false)"
        />
        <UButton
          icon="i-lucide-download"
          :label="hasProblems ? 'Download anyway' : 'Download'"
          :loading="downloading"
          :disabled="checking"
          data-test="theme-download"
          @click="download"
        />
      </div>
    </template>
  </UModal>
</template>
