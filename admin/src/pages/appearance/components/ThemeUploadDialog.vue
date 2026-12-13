<script setup lang="ts">
// Upload theme: a zip is sent and checked, its review says what it is and what installing it would do, and
// one button installs what that review showed. Until then nothing of it is on the site. Closing throws the
// waiting upload away (the zip is still the owner's), except where an answer to Install got lost: then the
// theme may be there, so the list of themes is read again instead.
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, useTemplateRef, watch } from 'vue'
import {
  discardThemeUpload,
  installTheme,
  reviewThemeUpload,
  themeRefusal,
  uploadTheme,
  type ThemeManagement,
  type ThemeUpload,
} from '@/queries/themes'
import type { ThemeCard } from '@/queries/templates'
import { useThemeConfirmation } from '@/composables/useThemeConfirmation'
import { isRefused, liveOn, megabytes } from '@/utils/themeReview'
import CopyButton from '@/components/CopyButton.vue'
import ThemeReviewPanel from './ThemeReviewPanel.vue'

const props = defineProps<{
  open: boolean
  manage: ThemeManagement
  /** Reads the themes again and answers with them. */
  reload: () => Promise<ThemeCard[]>
}>()
const emit = defineEmits<{
  'update:open': [open: boolean]
  installed: [theme: { name: string; title: string; live: boolean }]
}>()

/** How long typing has to rest before the name is asked about: each review counts, and ten are kept. */
const PAUSE = 600

const file = ref<File | null>(null)
const fileName = ref('')
const sending = shallowRef<ThemeUpload | null>(null)
const percent = ref(0)
const failure = ref<{ text: string; list: string[]; terminal: boolean } | null>(null)

/** The upload that waits on the server. */
const upload = ref('')
const name = ref('')
const nameError = ref('')
const asking = ref(false)
/** The last review did not come, for another reason than the name. */
const askFailed = ref('')
const panel = useTemplateRef('panel')
const trust = ref(false)
const {
  review,
  live,
  message,
  list,
  confirming,
  unsure,
  mayBeConfirmed,
  show,
  say,
  confirm,
  reset,
} = useThemeConfirmation(() => void props.reload().catch(() => undefined))

const step = computed(() => (review.value ? 'review' : sending.value ? 'sending' : 'choose'))
const refused = computed(() => review.value !== null && isRefused(review.value))
/** Whether the review on the screen is of the name in the field. */
const isOfName = computed(
  () =>
    !asking.value &&
    askFailed.value === '' &&
    nameError.value === '' &&
    review.value?.destination === name.value.trim(),
)
const mayInstall = computed(() => isOfName.value && mayBeConfirmed.value && trust.value)
/** What is still to be ticked, where that is all. The boxes may be out of sight on a small screen. */
const toTick = computed(() => {
  if (!review.value?.installable || !isOfName.value || confirming.value || mayInstall.value)
    return ''
  const isLiveMissing = liveOn(review.value).length > 0 && !live.value
  return isLiveMissing && !trust.value
    ? 'Tick both boxes above to install it.'
    : `Tick “${trust.value ? 'Make it live on' : 'I trust where this theme came from'}” above to install it.`
})
const title = computed(() => (review.value ? 'Install a new theme' : 'Upload a theme'))
const limit = computed(() => (props.manage.max_bytes ? megabytes(props.manage.max_bytes) : null))

function fail(text: string, more: { list?: string[]; terminal?: boolean } = {}): void {
  failure.value = { text, list: more.list ?? [], terminal: more.terminal ?? false }
}

// ── Sending ────────────────────────────────────────────────────────────────────────────────────
watch(file, (chosen) => {
  if (!chosen) return
  file.value = null
  void start(chosen)
})

async function start(chosen: File): Promise<void> {
  if (sending.value) return
  failure.value = null
  const most = props.manage.max_bytes ?? 0
  if (!/\.zip$/i.test(chosen.name)) {
    fail(`“${chosen.name}” is not a zip. Choose the .zip file of a theme.`)
    return
  }
  if (most > 0 && chosen.size > most) {
    fail(
      `“${chosen.name}” is too large: ${megabytes(chosen.size, Math.ceil)}. This server takes ` +
        `${megabytes(most)} at most.`,
      { terminal: true },
    )
    return
  }
  fileName.value = chosen.name
  percent.value = 0
  const mine = uploadTheme(chosen, (sent) => (percent.value = sent))
  sending.value = mine
  try {
    const got = await mine.done
    if (sending.value !== mine) return // closed meanwhile; cancel() sees to what was uploaded
    upload.value = got.upload
    name.value = got.review.destination
    trust.value = false
    show(got.review)
    await nextTick()
    ;(panel.value?.$el as HTMLElement | undefined)?.focus() // what had it is gone
  } catch (error) {
    if (sending.value !== mine) return
    const said = themeRefusal(error)
    if (said.reason !== null || (said.message !== '' && said.status !== 413)) {
      fail(said.message, { list: said.list })
    } else if (said.status === 413) {
      // Not the site, which would say more: the web server in front of it.
      fail(
        `The web server refused “${chosen.name}” as too large (${megabytes(chosen.size, Math.ceil)}), ` +
          `before it reached the site${limit.value ? `, which takes ${limit.value} at most` : ''}. ` +
          'Whoever runs the server can allow larger uploads.',
        { terminal: true },
      )
    } else {
      fail(
        said.status === 0
          ? 'The connection was lost, and nothing was installed. Try again.'
          : 'The server did not finish checking the theme, and nothing was installed. Try again.',
      )
    }
  } finally {
    if (sending.value === mine) sending.value = null
  }
}

// ── The name ───────────────────────────────────────────────────────────────────────────────────
let timer: ReturnType<typeof setTimeout> | undefined
let asked: AbortController | null = null

/** Whatever was asked or is about to be does not count any more. */
function stopAsking(): void {
  clearTimeout(timer)
  asked?.abort()
  asked = null
  asking.value = false
  nameError.value = ''
  askFailed.value = ''
}

function onName(typed: string): void {
  name.value = typed
  stopAsking()
  say()
  const wanted = typed.trim()
  if (wanted === review.value?.destination) return
  live.value = false
  if (wanted === '') return
  asking.value = true
  timer = setTimeout(() => void ask(), PAUSE)
}

/** Enter does not wait for the pause. */
function askNow(): void {
  if (asking.value && asked === null) {
    clearTimeout(timer)
    void ask()
  }
}

/** Asks for a review of the upload under the name in the field; false when there is none to show. */
async function ask(why = ''): Promise<boolean> {
  stopAsking()
  const mine = (asked = new AbortController())
  asking.value = true
  try {
    const next = await reviewThemeUpload(upload.value, name.value.trim(), mine.signal)
    if (asked !== mine) return false
    show(next, why)
    return true
  } catch (error) {
    if (asked !== mine) return false
    const said = themeRefusal(error)
    if (said.reason === 'gone') {
      await startAgain(said.message)
    } else if (said.reason === 'invalid') {
      nameError.value = said.message
    } else {
      askFailed.value = said.message || 'The server did not answer.'
    }
    return false
  } finally {
    if (asked === mine) {
      asked = null
      asking.value = false
    }
  }
}

// ── Installing ─────────────────────────────────────────────────────────────────────────────────
/** The name that was confirmed last: the theme may be there under it. */
let confirmed = ''

async function install(): Promise<void> {
  if (!mayInstall.value) return
  const { destination, card } = review.value!
  const isLive = liveOn(review.value!).length > 0
  confirmed = destination
  const made = await confirm(installTheme)
  if (made === 'changed') {
    trust.value = false
    name.value = review.value!.destination
  } else if (made === 'again') {
    trust.value = false
    await ask('This review was out of date. Here is a new one: look at it, and install.')
  } else if (made !== null) {
    upload.value = '' // it is the theme now
    unsure.value = false
    emit('installed', { name: made.theme, title: card.title, live: isLive })
    leave()
  }
}

/** There is nothing left to install from: either it has been installed, or it has to be sent again. */
async function startAgain(why: string): Promise<void> {
  const was = confirmed
  upload.value = ''
  const cards = await props.reload().catch(() => [])
  clear()
  if (was !== '' && cards.some((card) => card.name === was)) {
    fail(`The upload is no longer there, but “${was}” is among your themes: it was installed.`)
  } else {
    fail(why)
  }
}

// ── Closing ────────────────────────────────────────────────────────────────────────────────────
/** Back to choosing a file. What waits on the server is thrown away. */
function clear(): void {
  stopAsking()
  sending.value?.cancel()
  sending.value = null
  if (unsure.value) void props.reload().catch(() => undefined)
  // What is being installed is needed until that is done; the page can be left meanwhile.
  else if (upload.value !== '' && !confirming.value) void discardThemeUpload(upload.value)
  upload.value = ''
  name.value = ''
  confirmed = ''
  trust.value = false
  failure.value = null
  reset()
}

function leave(): void {
  clear()
  emit('update:open', false)
}

function onOpen(open: boolean): void {
  // What is being installed can no longer be stopped, and its answer is wanted.
  if (!open && !confirming.value) leave()
}
onBeforeUnmount(clear)

/** A click beside the dialog is easily made, and the check of a large theme takes a while. */
const content = {
  onInteractOutside: (event: Event) => step.value !== 'choose' && event.preventDefault(),
}
</script>

<template>
  <UModal
    :open="open"
    :title="title"
    :dismissible="!confirming"
    :close="{ disabled: confirming }"
    :content="content"
    :ui="{ content: 'sm:max-w-2xl' }"
    @update:open="onOpen"
  >
    <template #body>
      <div v-if="step === 'choose'" class="space-y-4">
        <div
          v-if="failure"
          role="alert"
          class="space-y-2 rounded-lg border border-error/40 bg-error/5 p-3 text-sm text-default"
          data-test="theme-upload-error"
        >
          <p class="wrap-anywhere">{{ failure.text }}</p>
          <ul v-if="failure.list.length" class="max-h-56 list-disc overflow-y-auto pl-5">
            <li v-for="(row, i) in failure.list" :key="i" class="wrap-anywhere">{{ row }}</li>
          </ul>
          <div v-if="failure.terminal && manage.command" class="flex flex-wrap items-center gap-1">
            <span>Or install it from a terminal:</span>
            <code class="rounded bg-elevated px-1.5 py-0.5 text-xs wrap-anywhere">{{
              manage.command
            }}</code>
            <CopyButton :value="manage.command" label="Copy the command" />
          </div>
        </div>
        <p class="text-sm text-muted">
          The zip is checked first. You see what is in it, and nothing is installed until you say
          so.
        </p>
        <UFileUpload
          v-model="file"
          accept=".zip"
          reset
          :preview="false"
          icon="i-lucide-upload"
          label="Drop the zip of a theme here, or click to choose it"
          :description="limit ? `.zip, ${limit} at most` : '.zip'"
          class="min-h-44 w-full"
          data-test="theme-file"
        />
      </div>

      <div v-else-if="step === 'sending'" class="space-y-3 py-6">
        <p role="status" class="text-sm text-default wrap-anywhere" data-test="theme-upload-status">
          <template v-if="percent < 100">Sending {{ fileName }}: {{ percent }}%</template>
          <template v-else
            >Checking {{ fileName }}. With a large theme this can take half a minute.</template
          >
        </p>
        <UProgress :model-value="percent < 100 ? percent : null" aria-hidden="true" />
      </div>

      <ThemeReviewPanel
        v-else-if="review"
        ref="panel"
        v-model:trust="trust"
        v-model:live="live"
        :review="review"
        :aria-busy="asking"
      >
        <UFormField
          label="Folder name"
          description="The theme’s name on the server. Small letters, numbers, dashes and underscores."
          :error="nameError || (isOfName && review.taken) || undefined"
          :help="asking ? 'Checking this name…' : undefined"
        >
          <UInput
            :model-value="name"
            :disabled="confirming"
            :loading="asking"
            autocomplete="off"
            autocapitalize="none"
            spellcheck="false"
            class="w-full"
            data-test="theme-name"
            @update:model-value="onName(String($event))"
            @keydown.enter.prevent="askNow"
          />
        </UFormField>
        <div
          v-if="askFailed"
          role="alert"
          class="flex flex-wrap items-center gap-2 text-sm text-error"
        >
          <span class="wrap-anywhere">This name could not be checked. {{ askFailed }}</span>
          <UButton
            size="xs"
            color="neutral"
            variant="outline"
            label="Check again"
            data-test="theme-review-again"
            @click="() => void ask()"
          />
        </div>
      </ThemeReviewPanel>
    </template>

    <template #footer>
      <div class="w-full space-y-3">
        <div
          v-if="message"
          role="alert"
          class="text-sm text-error"
          data-test="theme-confirm-message"
        >
          <p class="wrap-anywhere">{{ message }}</p>
          <ul v-if="list.length" class="mt-1 max-h-40 list-disc overflow-y-auto pl-5">
            <li v-for="(row, i) in list" :key="i" class="wrap-anywhere">{{ row }}</li>
          </ul>
        </div>
        <p v-if="toTick" id="theme-install-why-not" class="text-right text-sm text-muted">
          {{ toTick }}
        </p>
        <div class="flex flex-wrap justify-end gap-2">
          <UButton
            color="neutral"
            variant="ghost"
            label="Cancel"
            :disabled="confirming"
            data-test="theme-upload-cancel"
            @click="leave"
          />
          <UButton
            v-if="step === 'review'"
            color="neutral"
            :variant="refused ? 'solid' : 'ghost'"
            label="Choose another zip"
            :disabled="confirming"
            data-test="theme-upload-another"
            @click="clear"
          />
          <UButton
            v-if="review && !refused"
            icon="i-lucide-download"
            :label="liveOn(review).length > 0 ? 'Install and make live' : 'Install'"
            :loading="confirming"
            :disabled="!mayInstall"
            :aria-describedby="toTick ? 'theme-install-why-not' : undefined"
            data-test="theme-install"
            @click="install"
          />
        </div>
      </div>
    </template>
  </UModal>
</template>
