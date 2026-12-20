<script setup lang="ts">
// What a change to the themes would do, before it is made: what the theme is, what is wrong with it, where
// it would be live, and what its owner has to agree to. Every text here may be the theme's own and is shown
// as text; the screenshot is the picture the server read and checked itself, never an address.
import { computed, nextTick, useTemplateRef } from 'vue'
import ContentLossNotice from '@/components/ContentLossNotice.vue'
import type { ContentLossState } from '@/composables/useContentLoss'
import type { ThemeProblem, ThemeReview, ThemeReviewBlocks } from '@/queries/themes'
import {
  hasProblems,
  isRefused,
  liveOn,
  notShown,
  place,
  subjectOf,
  workspaceName,
} from '@/utils/themeReview'
import ThemeFindings from './ThemeFindings.vue'

const props = defineProps<{
  review: ThemeReview
  /** The content that visitors would lose, as it is known by now, and the tick for that. */
  contentLoss: ContentLossState
}>()
/** "I trust where this theme came from." Only asked for what comes from outside. */
const trust = defineModel<boolean>('trust', { default: false })
/** "Make it live on: …" */
const live = defineModel<boolean>('live', { default: false })

const asksForTrust = computed(() => ['install', 'replace'].includes(props.review.action))

/** What differs between the changes. The server says of which theme, and of a Delete what keeps it. */
const CORRECT_THERE = 'Correct them before you make it live there:'
const ofNew = {
  refusing:
    'Changes saved under this name in the Theme editor do not work with this theme, and it would be live ' +
    'with them. Choose another name, or correct them first:',
  conflicting: `Changes saved under this name in the Theme editor do not work with this theme. ${CORRECT_THERE}`,
  edited:
    'Templates were changed under this name in the Theme editor before. Those changes are used in place of ' +
    'this theme’s own files:',
}
const ofOther = (version: string) => ({
  refusing:
    `Changes made in the Theme editor do not work with ${version}, and it would be live with them. ` +
    'Correct them first:',
  conflicting: `Changes made in the Theme editor do not work with ${version}. ${CORRECT_THERE}`,
  edited: `Changes made in the Theme editor are kept. They are used in place of these files of ${version}:`,
  notices: 'Worth knowing first:',
})
const WORDS = {
  install: {
    ...ofNew,
    cannot: 'This theme cannot be installed.',
    has: '',
    notices: 'Worth knowing first:',
  },
  duplicate: {
    ...ofNew,
    cannot: 'This theme cannot be copied.',
    has: 'Problems the copy will have too',
    notices: 'About the copy:',
  },
  replace: { ...ofOther('the new version'), cannot: 'This version cannot be used.', has: '' },
  restore: {
    ...ofOther('the previous version'),
    cannot: 'The previous version cannot be used.',
    has: 'Problems it has',
  },
  delete: {
    ...ofOther(''),
    cannot: '',
    has: '',
    edited: 'Changes made in the Theme editor are switched off. Their history stays:',
    notices: 'What else happens:',
  },
}
const words = computed(() => WORDS[props.review.action])

/** How the content comes back; it is said of one block, or of several. */
const later = computed(() => {
  const isOne = Object.keys(props.contentLoss.loss.value?.blocks ?? {}).length === 1
  const again = isOne ? 'It shows again' : 'They show again'
  const { action, keeps_current } = props.review
  if (action === 'replace' && keeps_current) return `${again} if you restore the previous version.`
  if (action === 'restore' && keeps_current !== false) return `${again} if you restore again.`
  return `${again} when a theme that has ${isOne ? 'this block' : 'these blocks'} is used.`
})
/** The notice goes when its search ends so, and a screen reader would hear nothing of it. */
const losesNothing = computed(() => {
  const { loss, stage } = props.contentLoss
  return stage.value === null && loss.value?.complete === true
})
const lossNotice = useTemplateRef('lossNotice')
/** @returns false where there is no list */
async function focusLoss(): Promise<boolean> {
  await nextTick()
  lossNotice.value?.focus()
  return lossNotice.value !== null
}
defineExpose({ focusLoss })

const check = computed(() => props.review.check)
const refused = computed(() => isRefused(props.review))
/** What a Delete does besides is not said of one that is refused: nothing of it happens. */
const isKept = computed(() => props.review.in_use.length > 0)
const liveNames = computed(() => liveOn(props.review))

const picture = computed(() => {
  const given = props.review.screenshot ?? ''
  return /^data:image\/(?:png|jpeg|webp);base64,/.test(given) ? given : null
})

const count = (number: number, what: string) => `${number} ${what}${number === 1 ? '' : 's'}`
const counts = computed(() => {
  const { templates, stylesheets, fonts } = check.value.counts
  return [
    count(templates, 'template'),
    count(stylesheets, 'stylesheet'),
    count(fonts, 'font'),
  ].join(' · ')
})

const rows = (found: ThemeProblem[]) => found.map((p) => ({ place: place(p), text: p.message }))
const texts = (found: string[]) => found.map((text) => ({ text }))

type StarterPageLabel = NonNullable<ThemeReview['check']['parts']>['pages'][number]

/** A starter page by its label, with what it needs: one that needs an extension that is off appears when it goes on. */
const pageLine = (page: StarterPageLabel): string => {
  const needs = page.needs ?? []
  if (needs.length === 0) return page.label
  const off = needs.filter((need) => !need.enabled).map((need) => need.label)
  const named = needs.map((need) => need.label).join(', ')
  return off.length === 0
    ? `${page.label}: needs ${named}`
    : `${page.label}: needs ${named}. ${off.join(', ')} ${off.length === 1 ? 'is' : 'are'} off here, ` +
        'so it appears in the Templates library when switched on'
}
const scripts = computed(() =>
  check.value.scripts.map((s) =>
    s.what === 'script file' ? { place: s.file, text: '' } : { place: place(s), text: s.what },
  ),
)
const problemCount = computed(
  () => check.value.problems.length + notShown(check.value.more, 'problems'),
)
/** Where one refuses, the others only distract. */
const conflicts = computed(() => {
  const refusing = props.review.conflicts.filter((conflict) => conflict.refuses)
  return (refusing.length > 0 ? refusing : props.review.conflicts).map((conflict) => ({
    place: place(conflict),
    text: `${conflict.message} (in ${workspaceName(conflict.workspace)})`,
  }))
})
/** What the change does to the theme's blocks, by block. */
const blocks = computed(() => props.review.blocks)
/** "And 3 more." where the review left rows of that list out. */
const andMore = (rows: string[], key: keyof NonNullable<ThemeReviewBlocks['more']>) => {
  const more = blocks.value?.more?.[key] ?? 0
  return more > 0 ? [...rows, `And ${more} more.`] : rows
}
const inWorkspace = (workspace: string | null) => (workspace ? ` (in ${workspace})` : '')
const blockConflicts = computed(() =>
  texts(
    andMore(
      (blocks.value?.conflicts ?? []).map((c) => `${c.why} (in ${c.workspace})`),
      'conflicts',
    ),
  ),
)
const blockChanges = computed(() => {
  const found = blocks.value
  if (!found) return []
  const pages = (n: number) => `${n} published page${n === 1 ? ' has' : 's have'}`
  return [
    {
      title: 'New blocks',
      rows: texts(
        andMore(
          found.added.map((block) => `${block.label}${inWorkspace(block.workspace)}`),
          'added',
        ),
      ),
    },
    {
      title: 'Blocks that change',
      rows: texts(
        andMore(
          found.changed.flatMap((block) =>
            block.notices.length > 0
              ? block.notices.map((notice) => `${block.label}: ${notice}`)
              : [`${block.label}: updated`],
          ),
          'changed',
        ),
      ),
    },
    {
      title: 'Left out, because the site migrated them away',
      rows: texts(
        andMore(
          found.migrated_away.map(
            (one) => `${one.label} › ${one.field}${inWorkspace(one.workspace)}`,
          ),
          'migrated_away',
        ),
      ),
    },
    {
      title: 'To fill in the next time they are published',
      rows: texts(
        andMore(
          found.lacking.map(
            (one) =>
              `${pages(one.pages)} a ${one.label} without a field that is now required` +
              `${inWorkspace(one.workspace)}. They stay published.`,
          ),
          'lacking',
        ),
      ),
    },
  ].filter((list) => list.rows.length > 0)
})
const overridden = computed(() =>
  props.review.overridden.map((one) => ({
    name: workspaceName(one.workspace),
    files: one.files,
    more: one.more,
  })),
)
const others = computed(() => [
  {
    title: 'Worth knowing',
    rows: rows(check.value.notices),
    more: notShown(check.value.more, 'notices'),
  },
  {
    title: 'CSS to look at',
    rows: rows(check.value.warnings),
    more: notShown(check.value.more, 'warnings'),
  },
  // A copy has what its source has, and this did not stop that one. Nor the version that comes back.
  ...(words.value.has === '' || hasProblems(props.review)
    ? []
    : [
        {
          title: words.value.has,
          rows: rows(check.value.problems),
          more: notShown(check.value.more, 'problems'),
        },
      ]),
  { title: 'Left out, because a site uses its own', rows: texts(props.review.left_out), more: 0 },
])
</script>

<template>
  <div
    role="group"
    :aria-label="`Review of ${review.card.title}`"
    tabindex="-1"
    class="relative space-y-5 outline-none"
    data-test="theme-review"
  >
    <p role="status" class="sr-only" data-test="theme-loses-nothing">
      {{ losesNothing ? 'Visitors would lose no content.' : '' }}
    </p>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
      <div class="min-w-0 space-y-1">
        <p class="text-base font-semibold text-highlighted wrap-anywhere">
          {{ review.card.title }}
          <span v-if="review.card.version" class="font-normal text-muted">{{
            review.card.version
          }}</span>
        </p>
        <p v-if="review.card.author" class="text-sm text-muted wrap-anywhere">
          by {{ review.card.author }}
        </p>
        <p v-if="review.card.description" class="text-sm text-toned wrap-anywhere">
          {{ review.card.description }}
        </p>
        <p v-if="review.action !== 'delete'" class="text-sm text-muted">{{ counts }}</p>
      </div>
      <img
        v-if="picture"
        :src="picture"
        :alt="`Screenshot of ${review.card.title}`"
        class="aspect-[4/3] w-full shrink-0 rounded-md object-cover object-top ring ring-default sm:w-48"
        data-test="theme-screenshot"
      />
    </div>

    <ThemeFindings
      v-if="check.parts?.blocks.length"
      title="Blocks this theme adds"
      :rows="texts(check.parts.blocks.map((block) => block.label))"
    />
    <ThemeFindings
      v-if="check.parts?.pages.length"
      title="Starter pages"
      :rows="texts(check.parts.pages.map(pageLine))"
    />

    <!-- The folder's name, or what becomes of the theme. Neither helps one that has problems of its own. -->
    <slot v-if="!hasProblems(review)" />

    <div
      v-if="isKept"
      class="space-y-2 rounded-lg border border-error/40 bg-error/5 p-3 text-default"
      data-test="theme-in-use"
    >
      <ThemeFindings
        title="This theme is in use, so it cannot be deleted:"
        :rows="texts(review.in_use)"
      />
      <p class="text-sm">Once that has changed, you can delete it.</p>
    </div>

    <ThemeFindings
      v-if="!isKept && review.notices.length > 0"
      :title="words.notices"
      :rows="texts(review.notices)"
      data-test="theme-notices"
    />

    <div
      v-if="hasProblems(review)"
      class="rounded-lg border border-error/40 bg-error/5 p-3 text-default"
      data-test="theme-problems"
    >
      <ThemeFindings
        :title="`${words.cannot} ${count(problemCount, 'problem')} to correct first:`"
        :rows="rows(check.problems)"
        :more="notShown(check.more, 'problems')"
      />
    </div>

    <div
      v-if="blockConflicts.length > 0"
      class="rounded-lg border border-error/40 bg-error/5 p-3 text-default"
      data-test="theme-block-conflicts"
    >
      <ThemeFindings
        :title="`${words.cannot} Its blocks do not fit the ones the site has:`"
        :rows="blockConflicts"
      />
    </div>

    <div v-if="blockChanges.length > 0" class="space-y-2" data-test="theme-blocks">
      <ThemeFindings
        v-for="list in blockChanges"
        :key="list.title"
        :title="list.title"
        :rows="list.rows"
      />
    </div>

    <div
      v-if="conflicts.length > 0"
      class="rounded-lg border p-3"
      :class="refused ? 'border-error/40 bg-error/5' : 'border-warning/40 bg-warning/5'"
      data-test="theme-conflicts"
    >
      <ThemeFindings
        :title="refused ? words.refusing : words.conflicting"
        :rows="conflicts"
        :more="notShown(review.more, 'conflicts')"
      />
    </div>

    <div
      v-if="!refused && liveNames.length > 0"
      class="space-y-3 rounded-lg border border-warning/40 bg-warning/5 p-3"
      data-test="theme-live-box"
    >
      <p class="text-sm text-default wrap-anywhere">
        <template v-if="review.action === 'replace'"
          >This theme is live, so visitors see the new version at once, without Save. To look at it
          first, install the zip under another name with Upload theme.</template
        >
        <template v-else-if="review.action === 'restore'"
          >This theme is live, so visitors see the previous version at once, without Save.</template
        >
        <template v-else
          >“{{ review.destination }}” is in use already, so this theme would be live at once,
          without Save. Choose another name to look at it first.</template
        >
      </p>
      <UCheckbox v-model="live" data-test="theme-live-tick" :ui="{ label: 'wrap-anywhere' }">
        <template #label>
          <span class="block max-h-40 overflow-y-auto"
            >Make it live on: {{ liveNames.join(', ') }}</span
          >
        </template>
      </UCheckbox>
    </div>

    <div
      v-if="!refused && asksForTrust"
      class="space-y-3 rounded-lg border border-warning/40 bg-warning/5 p-3"
      data-test="theme-trust-box"
    >
      <p class="text-sm font-medium text-default">
        A theme can run code in your visitors’ browsers.
      </p>
      <ThemeFindings
        v-if="scripts.length > 0"
        title="This one does:"
        :rows="scripts"
        :more="notShown(check.more, 'scripts')"
        data-test="theme-scripts"
      />
      <p class="text-xs text-muted">
        {{
          scripts.length > 0
            ? 'This is what could be found. There may be more.'
            : 'None was found in this one, but that is no guarantee.'
        }}
      </p>
      <UCheckbox
        v-model="trust"
        label="I trust where this theme came from."
        data-test="theme-trust"
      />
    </div>

    <ContentLossNotice
      v-if="contentLoss.stage.value && contentLoss.loss.value"
      ref="lossNotice"
      v-model:hide="contentLoss.hide.value"
      :subject="subjectOf(review)"
      :later="later"
      :loss="contentLoss.loss.value"
      :old="contentLoss.stage.value === 'old'"
      :note="contentLoss.note.value"
      :problem="contentLoss.problem.value"
      :more="contentLoss.hasMore.value"
      :loading="contentLoss.isLoadingRows.value"
      @again="contentLoss.tryAgain"
      @all="contentLoss.showAll"
    />

    <div v-if="!isKept && overridden.length > 0" class="space-y-2" data-test="theme-overridden">
      <p class="text-sm text-default">{{ words.edited }}</p>
      <div class="max-h-72 space-y-2 overflow-y-auto">
        <ThemeFindings
          v-for="(one, i) in overridden"
          :key="i"
          :title="`In ${one.name}`"
          :rows="texts(one.files)"
          :more="one.more"
          folded
        />
        <p v-if="notShown(review.more, 'overridden')" class="text-sm text-muted">
          and {{ notShown(review.more, 'overridden') }} more workspaces
        </p>
      </div>
    </div>

    <div v-if="others.some((list) => list.rows.length > 0)" class="space-y-2">
      <template v-for="list in others" :key="list.title">
        <ThemeFindings
          v-if="list.rows.length > 0"
          :title="list.title"
          :rows="list.rows"
          :more="list.more"
          folded
        />
      </template>
    </div>
  </div>
</template>
