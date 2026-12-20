<script setup lang="ts">
// Restore previous, and Delete: a change to a theme that is there, with nothing to upload. The server says
// first what it would do, and the button confirms what that review showed. Replace is ThemeUploadDialog's.
import { computed, nextTick, onBeforeUnmount, ref, useTemplateRef, watch } from 'vue'
import type { ThemeCard } from '@/queries/templates'
import {
  deleteTheme,
  restoreTheme,
  reviewThemeAction,
  themeRefusal,
  type ChangedThemes,
  type DeletedTheme,
} from '@/queries/themes'
import { useThemeConfirmation } from '@/composables/useThemeConfirmation'
import { isRefused, liveOn } from '@/utils/themeReview'
import { focusBack, keepFocus } from '../focusBack'
import ThemeConfirmMessage from './ThemeConfirmMessage.vue'
import ThemeDownloadDialog from './ThemeDownloadDialog.vue'
import ThemeReviewPanel from './ThemeReviewPanel.vue'

const props = defineProps<{
  open: boolean
  action: 'restore' | 'delete'
  card: ThemeCard
  /** What gets the focus back. */
  from?: HTMLElement | null
  /** Reads the themes again. */
  reload: () => Promise<unknown>
}>()
const emit = defineEmits<{
  'update:open': [open: boolean]
  /** `left`: why some files of a deleted theme are on the server still. */
  done: [what: { live: boolean; left: string | null }]
}>()

const isDelete = computed(() => props.action === 'delete')
const readAgain = () => void props.reload().catch(() => undefined)
const {
  review,
  live,
  message,
  list,
  confirming,
  unsure,
  isDone,
  mayBeConfirmed,
  contentLoss,
  whyNot,
  show,
  confirm,
  reset,
} = useThemeConfirmation({
  onTaken: readAgain,
  renew: () =>
    void look('This review was out of date. Here is a new one: look at it, and confirm it.'),
  goOn: (hide) => void make({ hide }),
  button: () => label.value,
})
const panel = useTemplateRef('panel')

// ── The review ─────────────────────────────────────────────────────────────────────────────────
/** No review came. `again`: it may come the next time. */
const failure = ref<{ text: string; again: boolean } | null>(null)
let asked: AbortController | null = null

function stop(): void {
  asked?.abort()
  asked = null
}

async function look(why = ''): Promise<void> {
  stop()
  const mine = (asked = new AbortController())
  const isFirst = review.value === null
  failure.value = null
  try {
    const next = await reviewThemeAction(props.action, props.card.name, mine.signal)
    show(next, why)
    if (isFirst) {
      await nextTick()
      ;(panel.value?.$el as HTMLElement | undefined)?.focus()
    }
  } catch (error) {
    if (mine.signal.aborted) return
    const said = themeRefusal(error)
    show(null)
    failure.value = {
      text: said.message || 'The server did not answer, and nothing was changed.',
      again: said.reason !== 'invalid',
    }
    // There is no such theme, or nothing to go back to: the list that offered it is out of date.
    if (said.reason === 'invalid') readAgain()
  }
}

// ── Confirming it ──────────────────────────────────────────────────────────────────────────────
const isLive = computed(() => review.value !== null && liveOn(review.value).length > 0)
const missing = computed(() => whyNot('restore it'))
/** Said for as long as the dialog is open: the theme is gone, and some of its files are not. */
const left = ref('')
/** It fades out, and its button is still there. */
let isOver = false
const button = useTemplateRef<{ $el: HTMLElement }>('button')

async function submit(): Promise<void> {
  if (!isOver) await make()
}

/** @param goesOn after a press, by itself */
async function make(goesOn?: { hide: string | null }): Promise<void> {
  const wasLive = isLive.value
  const made = await confirm<ChangedThemes | DeletedTheme>(
    (token, live, hide) =>
      isDelete.value
        ? deleteTheme(props.card.name, token)
        : restoreTheme(props.card.name, token, live, hide),
    goesOn,
  )
  if (made === 'again') {
    // It may have been done, so the page shows how things are, and this what doing it now would do.
    readAgain()
    await look(message.value)
  } else if (made !== null && made !== 'changed' && made !== 'listed') {
    unsure.value = false
    left.value = ('left_behind' in made && made.left_behind) || ''
    emit('done', { live: wasLive, left: left.value || null })
    if (left.value === '') {
      close()
      return
    }
    show(null)
  }
  const isListed = made === 'changed' || made === 'listed'
  if (isListed && (await panel.value?.focusLoss())) return
  await keepFocus(button.value?.$el)
}

// ── Closing ────────────────────────────────────────────────────────────────────────────────────
/** What it says stays until it is opened again: it can be read while it fades out. */
function end(): void {
  stop()
  contentLoss.end()
  if (unsure.value) readAgain()
  unsure.value = false
  downloading.value = false
}
function close(): void {
  isOver = true
  end()
  emit('update:open', false)
}
function onOpen(open: boolean): void {
  // What is being done can no longer be stopped, and its answer is wanted.
  if (!open && !confirming.value) close()
}

// ── Download first ─────────────────────────────────────────────────────────────────────────────
const downloading = ref(false)
const downloadButton = useTemplateRef<{ $el: HTMLElement }>('downloadButton')

watch(
  // By their values: the card is another object whenever the list was read again.
  [() => props.open, () => props.action, () => props.card.name] as const,
  ([open]) => {
    end()
    if (!open) return
    isOver = false
    failure.value = null
    left.value = ''
    reset()
    void look()
  },
  { immediate: true },
)
onBeforeUnmount(end)

const title = computed(() =>
  left.value !== ''
    ? `${props.card.title} is deleted`
    : `${isDelete.value ? 'Delete' : 'Restore'} ${props.card.title}`,
)
const label = computed(() =>
  isDelete.value
    ? 'Delete theme'
    : isLive.value
      ? 'Restore live theme'
      : 'Restore previous version',
)
</script>

<template>
  <UModal
    :open="open"
    :title="title"
    :dismissible="!confirming"
    :close="{ disabled: confirming }"
    :content="{ onCloseAutoFocus: (event: Event) => focusBack(event, from) }"
    :ui="{ content: 'sm:max-w-2xl', title: 'line-clamp-2 pe-8 wrap-anywhere' }"
    @update:open="onOpen"
  >
    <template #body>
      <p
        v-if="left"
        role="status"
        class="text-sm text-default wrap-anywhere"
        data-test="theme-left-behind"
      >
        The theme is deleted, and nobody can choose it any more. {{ left }}
      </p>
      <div
        v-else-if="failure"
        role="alert"
        class="flex flex-wrap items-center gap-2 text-sm text-error"
        data-test="theme-action-error"
      >
        <span class="wrap-anywhere">{{ failure.text }}</span>
        <UButton
          v-if="failure.again"
          size="xs"
          color="neutral"
          variant="outline"
          label="Try again"
          data-test="theme-review-again"
          @click="() => void look()"
        />
      </div>
      <!-- What the review said would happen has happened. -->
      <ThemeConfirmMessage v-else-if="isDone" :message="message" :list="list" done />
      <ThemeReviewPanel
        v-else-if="review"
        ref="panel"
        v-model:live="live"
        :review="review"
        :content-loss="contentLoss"
      >
        <div v-if="isDelete && !isRefused(review)" class="space-y-3">
          <p class="text-sm text-default">
            This deletes the theme for good, with every version of it. It cannot be undone.
          </p>
          <UButton
            ref="downloadButton"
            icon="i-lucide-download"
            color="neutral"
            variant="outline"
            label="Download it first…"
            :disabled="confirming"
            data-test="theme-delete-download"
            @click="downloading = true"
          />
        </div>
        <p v-else-if="!isDelete && review.installable" class="text-sm text-default wrap-anywhere">
          This is the version you had before{{ card.version ? ` ${card.version}` : '' }}.
          <template v-if="review.keeps_current !== false"
            >The one you have now is kept, so “Restore previous” can undo this as well.</template
          >
        </p>
      </ThemeReviewPanel>
      <p v-else role="status" class="py-6 text-sm text-muted">
        {{ isDelete ? 'Looking where this theme is in use…' : 'Checking the previous version…' }}
      </p>
      <ThemeDownloadDialog
        v-if="isDelete"
        v-model:open="downloading"
        :card="card"
        :from="downloadButton?.$el"
      />
    </template>

    <template #footer>
      <div class="w-full space-y-3">
        <ThemeConfirmMessage v-if="!isDone" :message="message" :list="list" />
        <p v-if="missing" id="theme-action-why-not" class="text-right text-sm text-muted">
          {{ missing }}
        </p>
        <div class="flex flex-wrap justify-end gap-2">
          <UButton
            color="neutral"
            variant="ghost"
            :label="review && !isRefused(review) && !isDone ? 'Cancel' : 'Close'"
            :disabled="confirming"
            data-test="theme-action-cancel"
            @click="close"
          />
          <UButton
            v-if="review && !isRefused(review) && !isDone"
            ref="button"
            :icon="isDelete ? 'i-lucide-trash-2' : 'i-lucide-undo-2'"
            :color="isDelete ? 'error' : 'primary'"
            :label="label"
            :loading="confirming"
            :disabled="!mayBeConfirmed"
            :aria-describedby="missing ? 'theme-action-why-not' : undefined"
            data-test="theme-action"
            @click="submit"
          />
        </div>
      </div>
    </template>
  </UModal>
</template>
