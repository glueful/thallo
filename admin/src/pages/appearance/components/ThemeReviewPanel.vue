<script setup lang="ts">
// What a change to the themes would do, before it is made: what the theme is, what is wrong with it, where
// it would be live, and what its owner has to agree to. Every text here may be the theme's own and is shown
// as text; the screenshot is the picture the server read and checked itself, never an address.
import { computed } from 'vue'
import type { ThemeProblem, ThemeReview } from '@/queries/themes'
import { hasProblems, isRefused, liveOn, notShown, place, workspaceName } from '@/utils/themeReview'
import ThemeFindings from './ThemeFindings.vue'

const props = defineProps<{ review: ThemeReview }>()
/** "I trust where this theme came from." Only asked for what comes from outside. */
const trust = defineModel<boolean>('trust', { default: false })
/** "Make it live on: …" */
const live = defineModel<boolean>('live', { default: false })

const isInstall = computed(() => props.review.action === 'install')
const check = computed(() => props.review.check)
const refused = computed(() => isRefused(props.review))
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
  // A copy has what its source has, and this did not stop that one.
  ...(isInstall.value || hasProblems(props.review)
    ? []
    : [
        {
          title: 'Problems the copy will have too',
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
    class="space-y-5 outline-none"
    data-test="theme-review"
  >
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
        <p class="text-sm text-muted">{{ counts }}</p>
      </div>
      <img
        v-if="picture"
        :src="picture"
        :alt="`Screenshot of ${review.card.title}`"
        class="aspect-[4/3] w-full shrink-0 rounded-md object-cover object-top ring ring-default sm:w-48"
        data-test="theme-screenshot"
      />
    </div>

    <!-- The folder's name. No name helps a theme that has problems of its own. -->
    <slot v-if="!hasProblems(review)" />

    <div
      v-if="hasProblems(review)"
      class="rounded-lg border border-error/40 bg-error/5 p-3 text-default"
      data-test="theme-problems"
    >
      <ThemeFindings
        :title="
          isInstall
            ? `This theme cannot be installed. ${count(problemCount, 'problem')} to correct first:`
            : `This theme cannot be copied. ${count(problemCount, 'problem')} to correct first:`
        "
        :rows="rows(check.problems)"
        :more="notShown(check.more, 'problems')"
      />
    </div>

    <div
      v-if="conflicts.length > 0"
      class="rounded-lg border p-3"
      :class="refused ? 'border-error/40 bg-error/5' : 'border-warning/40 bg-warning/5'"
      data-test="theme-conflicts"
    >
      <ThemeFindings
        :title="
          refused
            ? 'Changes saved under this name in the Theme editor do not work with this theme, and it would be live with them. Choose another name, or correct them first:'
            : 'Changes saved under this name in the Theme editor do not work with this theme. Correct them before you make it live there:'
        "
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
        “{{ review.destination }}” is in use already, so this theme would be live at once, without
        Save. Choose another name to look at it first.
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
      v-if="!refused && isInstall"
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

    <div v-if="overridden.length > 0" class="space-y-2" data-test="theme-overridden">
      <p class="text-sm text-default">
        Templates were changed under this name in the Theme editor before. Those changes are used in
        place of this theme’s own files:
      </p>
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

    <ThemeFindings
      v-if="review.notices.length > 0"
      title="About the copy:"
      :rows="texts(review.notices)"
      data-test="theme-copy-notices"
    />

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
