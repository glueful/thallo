<script setup lang="ts">
// Upload theme: a zip is sent and checked, its review says what it is and what installing it would do, and
// one button installs what that review showed. Until then nothing of it is on the site. Closing throws the
// waiting upload away (the zip is still the owner's), except where an answer to Install got lost: then the
// theme may be there, so the list of themes is read again instead.
// With `replaces` it is Replace of that theme: the same, but there is no name to choose, and the review is of
// putting the upload in that theme's place. The confirmation names that theme too, so it is never another.
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, useTemplateRef, watch } from 'vue'
import {
  discardThemeUpload,
  installTheme,
  replaceTheme,
  reviewThemeReplacement,
  reviewThemeUpload,
  themeRefusal,
  uploadTheme,
  type ThemeManagement,
  type ThemeUpload,
} from '@/queries/themes'
import type { ThemeCard } from '@/queries/templates'
import { useThemeConfirmation } from '@/composables/useThemeConfirmation'
import { isRefused, liveOn, megabytes } from '@/utils/themeReview'
import { focusBack, keepFocus } from '../focusBack'
import CopyButton from '@/components/CopyButton.vue'
import ThemeConfirmMessage from './ThemeConfirmMessage.vue'
import ThemeReviewPanel from './ThemeReviewPanel.vue'

const props = defineProps<{
  open: boolean
  manage: ThemeManagement
  /** Reads the themes again and answers with them. */
  reload: () => Promise<ThemeCard[]>
  /** The theme that the upload takes the place of; without it, the upload is a new theme. */
  replaces?: ThemeCard
  /** What gets the focus back. */
  from?: HTMLElement | null
}>()
const emit = defineEmits<{
  'update:open': [open: boolean]
  installed: [theme: { name: string; title: string; live: boolean }]
  replaced: [how: { live: boolean }]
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
/** What the theme in the zip is called, where that is not the theme it is to replace. */
const otherName = ref('')
const panel = useTemplateRef('panel')
const trust = ref(false)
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
  beginLoss,
  whyNot,
  show,
  say,
  confirm,
  reset,
} = useThemeConfirmation({
  onTaken: () => void props.reload().catch(() => undefined),
  renew: () => void askAnew(),
  goOn: (hide) => void make({ hide }),
  button: () => label.value,
})

const step = computed(() => {
  if (review.value) return 'review'
  if (sending.value || asking.value) return 'sending'
  return askFailed.value !== '' ? 'unreviewed' : 'choose'
})
const refused = computed(() => review.value !== null && isRefused(review.value))
/** Whether the review on the screen is of the name in the field. */
const isOfName = computed(
  () =>
    !asking.value &&
    askFailed.value === '' &&
    nameError.value === '' &&
    (props.replaces !== undefined || review.value?.destination === name.value.trim()),
)
const mayInstall = computed(() => isOfName.value && mayBeConfirmed.value && trust.value)
/** Why the button is off. What it is about may be out of sight on a small screen. */
const missing = computed(() =>
  isOfName.value ? whyNot(props.replaces ? 'replace it' : 'install it', trust.value) : '',
)
const title = computed(() => {
  if (props.replaces) return `Replace ${props.replaces.title}`
  return review.value ? 'Install a new theme' : 'Upload a theme'
})
/** Where the version of now is not there any more, a notice says what is kept; the other ones do not touch it. */
const isKept = computed(
  () => review.value?.notices.every((notice) => notice.includes(' is not active now ')) === true,
)
const label = computed(() => {
  const isLive = review.value !== null && liveOn(review.value).length > 0
  if (props.replaces) return isLive ? 'Replace live theme' : 'Replace theme'
  return isLive ? 'Install and make live' : 'Install'
})
/** What does the same from a terminal. */
const command = computed(() =>
  props.replaces
    ? props.manage.command?.replace(
        'render:theme:install',
        `render:theme:replace ${props.replaces.name}`,
      )
    : props.manage.command,
)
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
    trust.value = false
    if (props.replaces) {
      // The server reviews an upload as a new theme first, which says what the zip calls itself.
      const { destination } = got.review
      otherName.value = destination === props.replaces.name.toLowerCase() ? '' : destination
      sending.value = null // it has arrived: closing has nothing to stop but the question
      if (!(await ask())) return
    } else {
      name.value = got.review.destination
      show(got.review)
    }
    await nextTick()
    focusReview()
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

/** What had the focus is gone. What is above the review, that this is another theme's zip, stays in sight. */
function focusReview(): void {
  ;(panel.value?.$el as HTMLElement | undefined)?.focus({ preventScroll: true })
}

async function checkAgain(): Promise<void> {
  if (!(await ask())) return
  await nextTick()
  focusReview()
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
  if (wanted === review.value?.destination) {
    if (contentLoss.loss.value === null) beginLoss() // it ended with the other name
    return
  }
  live.value = false
  contentLoss.clear()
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

/** Asks for a review of the upload under the name in the field, or in the theme's place; false: none came. */
async function ask(why = ''): Promise<boolean> {
  stopAsking()
  const mine = (asked = new AbortController())
  asking.value = true
  try {
    const next = props.replaces
      ? await reviewThemeReplacement(props.replaces.name, upload.value, mine.signal)
      : await reviewThemeUpload(upload.value, name.value.trim(), mine.signal)
    if (asked !== mine) return false
    show(next, why)
    return true
  } catch (error) {
    if (asked !== mine) return false
    contentLoss.clear()
    const said = themeRefusal(error)
    if (said.reason === 'gone') {
      upload.value = ''
      await startAgain(said.message)
    } else if (said.reason === 'invalid' && props.replaces) {
      await startAgain(said.message) // the theme it was for is not there any more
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
const button = useTemplateRef<{ $el: HTMLElement }>('button')

/** The review on the screen is of no use any more. */
async function askAnew(): Promise<boolean> {
  trust.value = false
  return ask(
    props.replaces
      ? 'This review was out of date. Here is a new one: look at it, and confirm it.'
      : 'This review was out of date. Here is a new one: look at it, and install.',
  )
}

async function install(): Promise<void> {
  if (mayInstall.value) await make()
}

/** @param goesOn after a press, by itself */
async function make(goesOn?: { hide: string | null }): Promise<void> {
  const { destination, card } = review.value!
  const { replaces } = props
  const isLive = liveOn(review.value!).length > 0
  confirmed = destination
  const made = await confirm(
    replaces ? (token, live, hide) => replaceTheme(replaces.name, token, live, hide) : installTheme,
    goesOn,
  )
  if (made === 'changed') {
    trust.value = false
    name.value = review.value!.destination
  } else if (made === 'again') {
    await askAnew()
  } else if (made !== null) {
    upload.value = '' // it is the theme now
    unsure.value = false
    if (replaces) emit('replaced', { live: isLive })
    else emit('installed', { name: made.theme, title: card.title, live: isLive })
    leave()
    return
  }
  const isListed = made === 'changed' || contentLoss.stage.value === 'searching'
  if (isListed && (await panel.value?.focusLoss())) return
  await keepFocus(button.value?.$el)
}

/** There is nothing left to confirm: either it has been done, or the zip has to be sent again. */
async function startAgain(why: string): Promise<void> {
  const was = confirmed
  const { replaces } = props
  const cards = await props.reload().catch(() => [])
  clear()
  const now = replaces && cards.find((card) => card.name === replaces.name)
  if (was !== '' && now && now.revision !== replaces.revision) {
    fail(
      `The upload is no longer there, but “${replaces.title}” has changed since, so it may have been ` +
        'replaced already. Look at it before you send the zip again.',
    )
  } else if (!replaces && was !== '' && cards.some((card) => card.name === was)) {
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
  otherName.value = ''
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
  onCloseAutoFocus: (event: Event) => focusBack(event, props.from),
}
</script>

<template>
  <UModal
    :open="open"
    :title="title"
    :dismissible="!confirming"
    :close="{ disabled: confirming }"
    :content="content"
    :ui="{ content: 'sm:max-w-2xl', title: 'line-clamp-2 pe-8 wrap-anywhere' }"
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
          <div v-if="failure.terminal && command" class="flex flex-wrap items-center gap-1">
            <span>Or {{ replaces ? 'replace' : 'install' }} it from a terminal:</span>
            <code class="rounded bg-elevated px-1.5 py-0.5 text-xs wrap-anywhere">{{
              command
            }}</code>
            <CopyButton :value="command" label="Copy the command" />
          </div>
        </div>
        <p class="text-sm text-muted">
          The zip is checked first. You see what is in it, and nothing is
          {{ replaces ? 'replaced' : 'installed' }} until you say so.
        </p>
        <UFileUpload
          v-model="file"
          accept=".zip"
          reset
          :preview="false"
          icon="i-lucide-upload"
          :label="
            replaces
              ? 'Drop the zip of the new version here, or click to choose it'
              : 'Drop the zip of a theme here, or click to choose it'
          "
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

      <div
        v-else-if="step === 'unreviewed'"
        role="alert"
        class="flex flex-wrap items-center gap-2 text-sm text-error"
      >
        <span class="wrap-anywhere">{{ fileName }} could not be checked. {{ askFailed }}</span>
        <UButton
          size="xs"
          color="neutral"
          variant="outline"
          label="Check again"
          data-test="theme-review-again"
          @click="checkAgain"
        />
      </div>

      <div
        v-if="review && otherName"
        role="alert"
        class="mb-5 rounded-lg border border-warning/40 bg-warning/5 p-3 text-sm text-default wrap-anywhere"
        data-test="theme-other-zip"
      >
        This zip calls its theme “{{ otherName }}”, and you are replacing “{{ replaces?.name }}”.
        Make sure that it is the zip you want.
      </div>
      <ThemeReviewPanel
        v-if="review"
        ref="panel"
        v-model:trust="trust"
        v-model:live="live"
        :review="review"
        :content-loss="contentLoss"
        :aria-busy="asking"
      >
        <p
          v-if="replaces && review.installable && !isDone && isKept"
          class="text-sm text-default wrap-anywhere"
          data-test="theme-keeps"
        >
          This takes the place of the version you have now{{
            replaces.version ? `, ${replaces.version}` : ''
          }}. That one is kept, and “Restore previous” in the theme’s menu brings it back. Only one
          previous version is kept.
        </p>
        <UFormField
          v-if="!replaces"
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
          <span class="wrap-anywhere"
            >{{ replaces ? 'It' : 'This name' }} could not be checked. {{ askFailed }}</span
          >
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
        <ThemeConfirmMessage :message="message" :list="list" :done="isDone" />
        <p v-if="missing" id="theme-install-why-not" class="text-right text-sm text-muted">
          {{ missing }}
        </p>
        <div class="flex flex-wrap justify-end gap-2">
          <UButton
            color="neutral"
            variant="ghost"
            :label="isDone ? 'Close' : 'Cancel'"
            :disabled="confirming"
            data-test="theme-upload-cancel"
            @click="leave"
          />
          <UButton
            v-if="step === 'review' || step === 'unreviewed'"
            color="neutral"
            :variant="refused ? 'solid' : 'ghost'"
            label="Choose another zip"
            :disabled="confirming"
            data-test="theme-upload-another"
            @click="clear"
          />
          <UButton
            v-if="review && !refused && !isDone"
            ref="button"
            :icon="replaces ? 'i-lucide-replace' : 'i-lucide-download'"
            :label="label"
            :loading="confirming"
            :disabled="!mayInstall"
            :aria-describedby="missing ? 'theme-install-why-not' : undefined"
            data-test="theme-install"
            @click="install"
          />
        </div>
      </div>
    </template>
  </UModal>
</template>
