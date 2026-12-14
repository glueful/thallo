<script setup lang="ts">
// What a change of theme would hide: the blocks, every place that has them, and the tick that agrees to it.
// It shows what it is given and says what was pressed; useContentLoss does the rest.
import { computed, nextTick, useId, useTemplateRef, watch } from 'vue'
import { useLocales } from '@/queries/locales'
import { placesIn, type ContentLoss, type ContentLossRow } from '@/queries/contentLoss'

const props = defineProps<{
  loss: ContentLoss
  /** What would hide it: "this theme", or "this version". */
  subject?: string
  /** How the content comes back, where that is not by choosing a theme. */
  later?: string
  /** The list cannot be used any more: only that is said. */
  old?: boolean
  /** What is different about this list, for whoever agreed to one before. */
  note?: string
  /** Why it did not go on. */
  problem?: string
  /** Whether there are more places than the rows. */
  more?: boolean
  loading?: boolean
}>()
/** "Hide these blocks from visitors." */
const hide = defineModel<boolean>('hide', { default: false })
const emit = defineEmits<{
  /** Try again what did not work. */
  again: []
  /** Show all places. */
  all: []
}>()

const root = useTemplateRef<HTMLElement>('root')
function focus(): void {
  root.value?.focus({ preventScroll: true })
  root.value?.scrollIntoView({ block: 'start' })
}
defineExpose({ focus })

/** A button that goes, or is switched off while it works, takes the focus with it. */
async function keepFocus(): Promise<void> {
  await nextTick()
  const now = document.activeElement
  if (now === null || now === document.body || now.matches(':disabled')) {
    root.value?.focus({ preventScroll: true })
  }
}
let hasAsked = false
function again(): void {
  emit('again')
  void keepFocus()
}
function all(): void {
  hasAsked = true
  emit('all')
}
watch(
  () => props.loading,
  (isLoading) => {
    if (isLoading || !hasAsked) return
    hasAsked = false
    void keepFocus()
  },
)

const id = useId()
const places = computed(() => placesIn(props.loss) - props.loss.rows_hidden)
const count = (number: number, what: string) => `${number} ${what}${number === 1 ? '' : 's'}`
const names = computed(() => Object.values(props.loss.blocks).map((name) => `“${name}”`))
const subject = computed(() => props.subject ?? 'this theme')
const headline = computed(() => {
  if (props.old) return 'This list is too old.'
  if (!props.loss.complete) {
    return props.problem
      ? 'Thallo could not look through all of your content.'
      : `Looking for content that ${subject.value} would hide…`
  }
  const said = subject.value.charAt(0).toUpperCase() + subject.value.slice(1)
  return names.value.length === 1
    ? `${said} does not show the ${names.value[0]} block.`
    : `${said} does not show these blocks: ${names.value.join(', ')}.`
})

const later = computed(
  () =>
    props.later ??
    `It shows again when you choose a theme that has ${names.value.length === 1 ? 'this block' : 'these blocks'}.`,
)

const isList = computed(() => props.loss.complete && !props.old)
const lists = computed(() => {
  if (!isList.value) return []
  const { totals, rows } = props.loss
  return [
    {
      title: `What visitors would not see (${totals.seen})`,
      rows: rows.filter((row) => row.seen),
    },
    {
      title: `Drafts and saved sections, not visible to visitors now (${totals.drafts + totals.saved_sections})`,
      rows: rows.filter((row) => !row.seen),
    },
  ]
    .filter((list) => list.rows.length > 0)
    .map(({ title, rows }) => ({ title, groups: byWorkspace(rows) }))
})

/** This workspace's first, then the others in the order they come. */
function byWorkspace(
  rows: ContentLossRow[],
): { workspace: string | null; rows: ContentLossRow[] }[] {
  const groups = new Map<string | null, ContentLossRow[]>([[null, []]])
  for (const row of rows) {
    groups.set(row.workspace, [...(groups.get(row.workspace) ?? []), row])
  }
  return [...groups]
    .filter(([, there]) => there.length > 0)
    .map(([workspace, there]) => ({ workspace, rows: there }))
}
const hasOthers = computed(() => props.loss.rows.some((row) => row.workspace !== null))

const { data: locales } = useLocales()
const languages = computed(() => (locales.value ?? []).filter((locale) => locale.enabled))
function language(row: ContentLossRow): string | null {
  if (row.locale === null) return null
  if (row.workspace !== null) return ownName(row.locale)
  if (languages.value.length < 2) return null
  return languages.value.find((locale) => locale.code === row.locale)?.name ?? row.locale
}

/** Of a language of another workspace, whose list is not here: "français". */
function ownName(code: string): string {
  try {
    return new Intl.DisplayNames([code], { type: 'language' }).of(code) ?? code
  } catch {
    return code
  }
}

function when(date: string): string {
  const at = new Date(date)
  return Number.isNaN(at.getTime())
    ? date
    : at.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
}
function kind(row: ContentLossRow): string | null {
  switch (row.source) {
    case 'entry_published':
      return 'Published'
    case 'entry_draft':
      return row.scheduled_for ? `Scheduled for ${when(row.scheduled_for)}` : 'Draft'
    case 'layout':
      return 'Layout'
    case 'saved_section':
      return 'Saved section'
    default:
      return null // the header and the footer: their title says it
  }
}
const about = (row: ContentLossRow) => [kind(row), language(row)].filter(Boolean).join(' · ')
</script>

<template>
  <div
    ref="root"
    role="group"
    :aria-label="`Content that ${subject} would hide`"
    :aria-describedby="`${id}-what`"
    tabindex="-1"
    class="scroll-mt-20 space-y-3 rounded-lg border border-warning/40 bg-warning/5 p-3 text-sm text-default focus-visible:outline-2 focus-visible:outline-warning"
    data-test="content-loss"
  >
    <div class="space-y-1">
      <!-- The same element throughout, so that a screen reader says what becomes of the search. -->
      <p :id="`${id}-what`" role="status" class="font-medium wrap-anywhere">{{ headline }}</p>
      <p v-if="note" role="status" class="font-medium wrap-anywhere" data-test="content-loss-note">
        {{ note }}
      </p>
      <p v-if="isList && loss.asks">
        {{ names.length === 1 ? 'It is' : 'They are' }} used in
        {{ count(loss.totals.seen, 'place') }} that visitors see now, or will see when a scheduled
        draft is published. The content is not deleted. {{ later }}
      </p>
    </div>

    <div v-if="!loss.complete && !problem" class="space-y-1.5">
      <div class="flex items-center gap-3">
        <UProgress
          :model-value="loss.progress"
          color="warning"
          aria-label="How much was looked through"
          class="flex-1"
        />
        <span class="w-10 text-right tabular-nums text-muted" aria-hidden="true"
          >{{ loss.progress }}%</span
        >
      </div>
      <p class="text-muted">
        Nothing has changed yet. On a large site this can take a while; please keep this page open.
      </p>
    </div>

    <!-- `relative`: the texts for screen readers would make a dialog around it scroll as a whole. -->
    <div
      v-if="lists.length > 0"
      role="region"
      aria-label="The places"
      :tabindex="loss.rows.length > 5 ? 0 : undefined"
      class="relative max-h-80 space-y-3 overflow-y-auto rounded focus-visible:outline-2 focus-visible:outline-primary"
    >
      <div v-for="(list, i) in lists" :key="list.title" class="space-y-1.5">
        <p :id="`${id}-list-${i}`" class="font-medium">{{ list.title }}</p>
        <div v-for="(group, g) in list.groups" :key="g" class="space-y-1.5 not-last:pb-2">
          <p
            v-if="hasOthers"
            :id="`${id}-list-${i}-${g}`"
            class="text-xs font-semibold text-muted wrap-anywhere"
            data-test="content-loss-workspace"
          >
            {{ group.workspace ?? 'This workspace' }}
          </p>
          <ul
            :aria-labelledby="`${id}-list-${i}${hasOthers ? ` ${id}-list-${i}-${g}` : ''}`"
            class="space-y-2"
          >
            <!-- By its place in the list, which only grows: two places can look the same. -->
            <li
              v-for="(row, at) in group.rows"
              :key="at"
              class="wrap-anywhere"
              data-test="content-loss-row"
            >
              <RouterLink
                v-if="row.link"
                :to="row.link"
                target="_blank"
                class="font-medium text-primary hover:underline"
                >{{ row.title ?? 'Untitled'
                }}<UIcon
                  name="i-lucide-external-link"
                  class="ms-1 inline-block size-3 align-baseline"
                  aria-hidden="true"
                /><span class="sr-only"> (opens in a new tab)</span></RouterLink
              >
              <span v-else class="font-medium">{{ row.title ?? 'Deleted meanwhile' }}</span>
              <span class="block text-xs text-muted">
                <template v-if="about(row)">{{ about(row) }} · </template>Hides
                {{ row.blocks.join(', ') }}
              </span>
            </li>
          </ul>
        </div>
      </div>
    </div>
    <p v-if="isList && loss.rows_hidden > 0" class="text-muted">
      {{
        loss.rows_hidden === 1
          ? '1 place is not listed'
          : `${loss.rows_hidden} places are not listed`
      }}, because you may not view that content.
    </p>

    <p v-if="problem" role="alert" class="text-error wrap-anywhere">{{ problem }}</p>
    <UButton
      v-if="!loss.complete && problem"
      size="xs"
      color="neutral"
      variant="outline"
      label="Try again"
      data-test="content-loss-again"
      @click="again"
    />
    <UButton
      v-if="more"
      size="xs"
      color="neutral"
      variant="outline"
      :label="`Show all (${places})`"
      :loading="loading"
      data-test="content-loss-all"
      @click="all"
    />

    <UCheckbox
      v-if="isList && loss.asks"
      v-model="hide"
      label="Hide these blocks from visitors"
      data-test="content-loss-tick"
    />
    <slot />
  </div>
</template>
