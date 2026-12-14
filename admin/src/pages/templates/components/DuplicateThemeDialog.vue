<script setup lang="ts">
// Duplicate a theme: its files are copied on the server under a new name. The server reviews the copy
// first. With nothing in the way that is not seen: one button, one step. Where the name is in use, or
// something of the copy would surprise, the review is shown and the same button confirms it.
import { computed, nextTick, onBeforeUnmount, ref, useTemplateRef, watch } from 'vue'
import { copyTheme, reviewThemeCopy, themeRefusal, type ThemeReview } from '@/queries/themes'
import { useThemeConfirmation } from '@/composables/useThemeConfirmation'
import { isRefused, liveOn } from '@/utils/themeReview'
import { keepFocus } from '@/pages/appearance/focusBack'
import ThemeReviewPanel from '@/pages/appearance/components/ThemeReviewPanel.vue'

const props = defineProps<{
  open: boolean
  /** The theme that is copied. */
  from: string
}>()
const emit = defineEmits<{
  'update:open': [open: boolean]
  created: [made: { theme: string; themes: string[]; live: boolean }]
  /** There may be a theme that is not in the list: an answer got lost, or the name was just taken. */
  stale: []
}>()

const name = ref('')
const looking = ref(false)
/** Whether the review is on the screen. */
const isShown = ref(false)
const {
  review,
  live,
  message,
  list,
  confirming,
  unsure,
  mayBeConfirmed,
  contentLoss,
  whyNot,
  show,
  say,
  confirm,
  reset,
} = useThemeConfirmation({
  onTaken: () => emit('stale'),
  renew: () => void lookAgain(),
  goOn: (hide) => void make({ hide }),
  button: () => label.value,
})

const busy = computed(() => looking.value || confirming.value)
const isLive = computed(() => review.value !== null && liveOn(review.value).length > 0)
const label = computed(() =>
  isShown.value && isLive.value ? 'Create theme and make it live' : 'Create theme',
)
/** Why the button is off, where content would be hidden. */
const missing = computed(() =>
  isShown.value && contentLoss.stage.value !== null ? whyNot('create it') : '',
)
const maySubmit = computed(
  () => name.value.trim() !== '' && (review.value === null || mayBeConfirmed.value),
)

let asked = 0
/** The review is of one name and one theme. */
function startOver(): void {
  asked++
  looking.value = false
  isShown.value = false
  if (unsure.value) emit('stale')
  reset()
}
onBeforeUnmount(startOver)
watch(
  () => props.from,
  () => startOver(),
)

function onName(typed: string): void {
  name.value = typed
  if (review.value === null || typed.trim() !== review.value.destination) startOver()
}

const hasSomethingInTheWay = (of: ThemeReview) =>
  !of.installable ||
  liveOn(of).length > 0 ||
  of.conflicts.length > 0 ||
  of.overridden.length > 0 ||
  Boolean(of.disappears) ||
  of.notices.length > 0

/** False when there is none: the dialog was closed, or it says why. */
async function look(why = ''): Promise<boolean> {
  const mine = ++asked
  looking.value = true
  say()
  try {
    const next = await reviewThemeCopy(props.from, name.value.trim())
    if (mine !== asked) return false
    show(next, why)
    return true
  } catch (error) {
    if (mine !== asked) return false
    show(null)
    isShown.value = false
    const refused = themeRefusal(error)
    say(
      refused.message || 'The connection was lost, and nothing was copied. Try again.',
      refused.list,
    )
    return false
  } finally {
    if (mine === asked) looking.value = false
  }
}

async function lookAgain(): Promise<void> {
  const isMine = await look('Something changed meanwhile. Look at this again, and confirm it.')
  if (isMine) isShown.value = true // another name may have a review on the screen by now
}

const panel = useTemplateRef('panel')
const button = useTemplateRef<{ $el: HTMLElement }>('button')
async function submit(): Promise<void> {
  if (busy.value || !maySubmit.value) return
  if (review.value === null) {
    if (!(await look())) return
    if (hasSomethingInTheWay(review.value!)) {
      isShown.value = true
      return
    }
  }
  await make()
}

/** @param goesOn after a press, by itself */
async function make(goesOn?: { hide: string | null }): Promise<void> {
  const wasLive = isLive.value
  const made = await confirm(copyTheme, goesOn)
  if (made === 'again') {
    await lookAgain()
  } else if (made !== null && made !== 'changed' && made !== 'listed') {
    unsure.value = false
    name.value = ''
    startOver()
    emit('update:open', false)
    emit('created', { ...made, live: wasLive })
    return
  }
  const isListed = made === 'changed' || made === 'listed'
  if (isListed) {
    isShown.value = true
    await nextTick() // the review may not have been on the screen
  }
  if (isListed && (await panel.value?.focusLoss())) return
  await keepFocus(button.value?.$el)
}

function onOpen(open: boolean): void {
  if (open || confirming.value) return
  startOver()
  emit('update:open', false)
}
</script>

<template>
  <UModal
    :open="open"
    title="Duplicate theme"
    :dismissible="!confirming"
    :close="{ disabled: confirming }"
    :ui="isShown ? { content: 'sm:max-w-2xl' } : {}"
    @update:open="onOpen"
  >
    <template #body>
      <div class="space-y-3">
        <p class="text-sm text-muted">
          Copies “{{ from }}” (templates, assets, theme.json) into a new
          <code>themes/{name}</code> directory you can edit independently.
        </p>
        <UFormField
          label="New theme name"
          description="Lowercase letters/digits, dashes or underscores."
          :error="(isShown && review?.taken) || undefined"
        >
          <UInput
            :model-value="name"
            :disabled="confirming"
            placeholder="my-theme"
            class="w-full"
            data-test="clone-theme-name"
            @update:model-value="onName(String($event))"
            @keyup.enter="submit"
          />
        </UFormField>
        <ThemeReviewPanel
          v-if="isShown && review"
          ref="panel"
          v-model:live="live"
          :review="review"
          :content-loss="contentLoss"
        />
        <div v-if="message" role="alert" class="text-sm text-error" data-test="clone-theme-message">
          <p class="wrap-anywhere">{{ message }}</p>
          <ul v-if="list.length" class="mt-1 max-h-40 list-disc overflow-y-auto pl-5">
            <li v-for="(row, i) in list" :key="i" class="wrap-anywhere">{{ row }}</li>
          </ul>
        </div>
        <!-- With a list above them, the buttons stay in sight. -->
        <div
          class="space-y-3"
          :class="
            isShown && contentLoss.stage.value !== null
              ? 'sticky -bottom-4 -mb-4 bg-default py-4 sm:-bottom-6 sm:-mb-6 sm:pb-6'
              : ''
          "
        >
          <p v-if="missing" id="clone-theme-why-not" class="text-right text-sm text-muted">
            {{ missing }}
          </p>
          <div class="flex justify-end gap-2">
            <UButton
              variant="ghost"
              color="neutral"
              label="Cancel"
              :disabled="confirming"
              data-test="clone-theme-cancel"
              @click="onOpen(false)"
            />
            <UButton
              v-if="!(isShown && review && isRefused(review))"
              ref="button"
              :loading="busy"
              :disabled="!maySubmit"
              icon="i-lucide-copy-plus"
              :label="label"
              :aria-describedby="missing ? 'clone-theme-why-not' : undefined"
              data-test="clone-theme-submit"
              @click="submit"
            />
          </div>
        </div>
      </div>
    </template>
  </UModal>
</template>
