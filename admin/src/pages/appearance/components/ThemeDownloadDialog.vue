<script setup lang="ts">
// Download a theme: with or without what was changed in the Theme editor. What is left out of the zip, and
// what another site would refuse, is said first; it is the owner's theme, so they can have it all the same.
//
// For the theme in effect, and for somebody who may read the workspace's content, there is a second step:
// **Blocks and pages**. What is ticked is reviewed first: the server makes every file of the zip, and says
// what became of each thing of this site that went into it. The zip is what was reviewed. If anything
// changed since, there is none, and the review is made again. With nothing ticked, the zip is today's.
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import type { ThemeCard } from '@/queries/templates'
import {
  checkThemeDownload,
  downloadExport,
  downloadTheme,
  exportContent,
  reviewExport,
  themeRefusal,
  type ExportContent,
  type ExportablePage,
  type ExportReview,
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
const errorList = ref<string[]>([])
/** Of what was asked last; whatever else answers is dropped. */
let current: AbortController | null = null

const content = ref<ExportContent | null>(null)
/** By `{uuid} {locale}`: the page file each chosen page becomes. */
const pages = reactive(new Map<string, { name: string; label: string }>())
const blocks = reactive(new Set<string>())
const withoutPictures = reactive(new Set<string>())
const review = ref<ExportReview | null>(null)
const reviewing = ref(false)
/** Every picture a review named, so that one left out can be put back. */
const pictures = reactive(new Map<string, ExportReview['pictures'][number]>())
/** By block: the files that use it, as the last review said. Known again after any change of the choice. */
const usedBy = reactive(new Map<string, string[]>())
let contentAsked: AbortController | null = null

const mayChoose = computed(() => content.value?.may_choose === true && content.value.in_effect)
const isChosen = computed(() => pages.size > 0 || blocks.size > 0)
const keyOf = (page: ExportablePage) => `${page.uuid} ${page.locale}`

function stop(): void {
  current?.abort()
  current = null
  checking.value = downloading.value = reviewing.value = false
}

async function look(): Promise<void> {
  stop()
  const mine = (current = new AbortController())
  check.value = null
  checkFailed.value = false
  error.value = ''
  errorList.value = []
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

/** What may be chosen; nothing where the request may not, or the theme is not in effect. */
async function choices(): Promise<void> {
  contentAsked?.abort()
  const mine = (contentAsked = new AbortController())
  content.value = null
  pages.clear()
  blocks.clear()
  withoutPictures.clear()
  pictures.clear()
  usedBy.clear()
  review.value = null
  try {
    const found = await exportContent(props.card.name, mine.signal)
    if (
      contentAsked === mine &&
      typeof found === 'object' &&
      found !== null &&
      !Array.isArray(found)
    ) {
      content.value = found
    }
  } catch {
    // Without the list there is nothing to choose: the theme downloads as it is.
  }
}

watch(
  // By their values: the card is another object whenever the list was read again.
  [() => props.open, () => props.card.name, withChanges] as const,
  ([open]) => (open ? void look() : stop()),
  { immediate: true },
)
watch(
  [() => props.open, () => props.card.name] as const,
  ([open]) => (open ? void choices() : contentAsked?.abort()),
  { immediate: true },
)
// What was reviewed is not what is chosen any more.
watch(
  [withChanges, () => [...pages.entries()], () => [...blocks], () => [...withoutPictures]],
  () => {
    review.value = null
  },
  { deep: true },
)
onBeforeUnmount(() => {
  stop()
  contentAsked?.abort()
})

/** A page file's name, from the page's title: small letters, numbers, hyphens. */
function nameFor(page: ExportablePage): string {
  const base =
    (page.title ?? '')
      .normalize('NFKD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '')
      .slice(0, 40) || 'page'
  const named = base === 'default' ? 'default-page' : base
  const taken = new Set([...pages.values()].map((file) => file.name))
  let name = page.locale === 'en' ? named : `${named}-${page.locale.toLowerCase()}`
  for (let i = 2; taken.has(name); i++) name = `${named}-${i}`
  return name
}

function togglePage(page: ExportablePage, on: boolean): void {
  if (on) return void pages.set(keyOf(page), { name: nameFor(page), label: page.title ?? 'Page' })
  const file = `pages/${pages.get(keyOf(page))?.name}.json`
  pages.delete(keyOf(page))
  // Its pictures go with it, unless another file shows them too. A Map may lose entries as it is read.
  for (const picture of pictures.values()) {
    if (picture.files.every((one) => one === file)) {
      pictures.delete(picture.uuid)
      withoutPictures.delete(picture.uuid)
    }
  }
}

function toggleBlock(slug: string, on: boolean): void {
  if (on) blocks.add(slug)
  else blocks.delete(slug)
}

function togglePicture(uuid: string, leftOut: boolean): void {
  if (leftOut) withoutPictures.add(uuid)
  else withoutPictures.delete(uuid)
}

function choice() {
  return {
    pages: (content.value?.pages ?? [])
      .filter((page) => pages.has(keyOf(page)))
      .map((page) => ({ uuid: page.uuid, locale: page.locale, ...pages.get(keyOf(page))! })),
    blocks: [...blocks],
    overrides: withChanges.value,
    without_pictures: [...withoutPictures],
  }
}

async function reviewChoice(): Promise<void> {
  stop()
  const mine = (current = new AbortController())
  reviewing.value = true
  review.value = null
  error.value = ''
  errorList.value = []
  const asked = choice()
  try {
    const found = await reviewExport(props.card.name, asked, mine.signal)
    // A review of what is no longer chosen is not shown.
    if (current === mine && JSON.stringify(asked) === JSON.stringify(choice())) {
      review.value = found
      for (const picture of found.pictures) pictures.set(picture.uuid, picture)
      usedBy.clear()
      for (const block of found.blocks) {
        if (block.used_by.length > 0) usedBy.set(block.slug, block.used_by)
      }
    }
  } catch (e) {
    if (current === mine) refused(e)
  } finally {
    if (current === mine) reviewing.value = false
  }
}

function refused(e: unknown): void {
  const said = themeRefusal(e)
  error.value = said.message || 'The connection was lost. Try again.'
  errorList.value = said.list
}

async function download(): Promise<void> {
  if (checking.value || downloading.value || reviewing.value) return
  if (isChosen.value && review.value === null) return reviewChoice()
  const mine = (current = new AbortController())
  downloading.value = true
  error.value = ''
  errorList.value = []
  try {
    if (review.value !== null)
      await downloadExport(props.card.name, review.value.token, mine.signal)
    else await downloadTheme(props.card.name, withChanges.value, mine.signal)
    if (current === mine) emit('update:open', false)
  } catch (e) {
    if (current !== mine) return
    const said = themeRefusal(e)
    downloading.value = false
    if (said.status === 409 && said.reason === 'changed') {
      // Nothing was sent: what is chosen is reviewed again, and said so.
      await reviewChoice()
      if (review.value !== null) {
        error.value =
          'Something changed since the review, so nothing was downloaded. Here is a new review.'
        errorList.value = said.list
      } else if (error.value !== '') {
        // The new review was refused: that is what the owner needs to know.
        error.value = `Something changed since the review, so nothing was downloaded. ${error.value}`
      }
      return
    }
    // The review is over an hour old, or the theme is gone: it cannot be downloaded again.
    if (said.status === 404) review.value = null
    refused(e)
  } finally {
    if (current === mine) downloading.value = false
  }
}

const hasProblems = computed(() => {
  const problems = review.value?.problems ?? check.value?.problems ?? []
  return problems.length > 0
})
const shownCheck = computed(() =>
  review.value
    ? {
        problems: review.value.problems,
        left_out: review.value.left_out,
        more: review.value.more,
      }
    : check.value,
)
/**
 * Blocks that go because a page or another block uses them: ticked, and cannot be left out. Known from the last
 * review, for the files still chosen; before the first, the review says.
 */
const usedBlocks = computed(() => {
  const files = new Set([...pages.values()].map((page) => `pages/${page.name}.json`))
  for (const slug of blocks) files.add(`blocks/${slug}.json`)
  const used = new Map<string, string[]>()
  // A used block's file may use another: until nothing more is added.
  for (let more = true; more; ) {
    more = false
    for (const [slug, by] of usedBy) {
      const still = by.filter((file) => files.has(file))
      if (still.length > 0 && !used.has(slug)) {
        used.set(slug, still)
        files.add(`blocks/${slug}.json`)
        more = true
      }
    }
  }
  return used
})
const offeredBlocks = computed(() => {
  const offered = [...(content.value?.blocks ?? [])]
  for (const block of review.value?.blocks ?? []) {
    if (!offered.some((one) => one.slug === block.slug)) offered.push(block)
  }
  return offered
})

function bytes(size: number): string {
  if (size < 1024) return `${size} bytes`
  if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`
  return `${(size / 1024 / 1024).toFixed(1)} MB`
}
const tooLarge = computed(() =>
  review.value ? review.value.size.zip > review.value.size.limit : false,
)
const buttonLabel = computed(() => {
  if (isChosen.value && review.value === null) return 'Review'
  return hasProblems.value ? 'Download anyway' : 'Download'
})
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
        <section
          v-if="mayChoose && content"
          class="space-y-3 rounded-lg border border-default p-3"
          aria-labelledby="theme-export-heading"
          data-test="theme-export"
        >
          <div>
            <p id="theme-export-heading" class="text-sm font-medium">Blocks and pages</p>
            <p class="text-sm text-muted">
              Put this site’s own blocks and pages into the zip, as starter pages of the theme.
              Nothing is changed on the server.
            </p>
          </div>
          <fieldset v-if="content.pages.length > 0" class="space-y-2">
            <legend class="text-sm font-medium">Pages</legend>
            <div
              v-for="page in content.pages"
              :key="keyOf(page)"
              class="space-y-1.5"
              data-test="theme-export-page"
            >
              <UCheckbox
                :model-value="pages.has(keyOf(page))"
                :label="`${page.title ?? 'Untitled'} (${page.locale})`"
                :description="
                  page.draft ? 'Its draft: it was never published.' : 'As it is published.'
                "
                :disabled="downloading || reviewing"
                @update:model-value="
                  (on: boolean | 'indeterminate') => togglePage(page, on === true)
                "
              />
              <div v-if="pages.has(keyOf(page))" class="grid grid-cols-2 gap-2 ps-6">
                <UFormField label="Name of its file" size="sm">
                  <UInput
                    v-model="pages.get(keyOf(page))!.name"
                    size="sm"
                    class="w-full"
                    :disabled="downloading || reviewing"
                    data-test="theme-export-page-name"
                  />
                </UFormField>
                <UFormField label="Label in the library" size="sm">
                  <UInput
                    v-model="pages.get(keyOf(page))!.label"
                    size="sm"
                    class="w-full"
                    :disabled="downloading || reviewing"
                    data-test="theme-export-page-label"
                  />
                </UFormField>
              </div>
            </div>
            <p v-if="content.more > 0" class="text-sm text-muted">
              And {{ content.more }} more pages, older than these.
            </p>
          </fieldset>
          <fieldset v-if="offeredBlocks.length > 0" class="space-y-1.5">
            <legend class="text-sm font-medium">Blocks</legend>
            <div v-for="block in offeredBlocks" :key="block.slug" data-test="theme-export-block">
              <UCheckbox
                :model-value="blocks.has(block.slug) || usedBlocks.has(block.slug)"
                :label="block.label"
                :description="
                  usedBlocks.has(block.slug)
                    ? `Goes with ${usedBlocks.get(block.slug)!.join(', ')}, which uses it.`
                    : undefined
                "
                :disabled="downloading || reviewing || usedBlocks.has(block.slug)"
                @update:model-value="
                  (on: boolean | 'indeterminate') => toggleBlock(block.slug, on === true)
                "
              />
            </div>
          </fieldset>
          <p v-if="pages.size > 0 && !review" class="text-sm text-muted">
            The blocks a chosen page uses go with it: the review lists them.
          </p>
          <p v-if="isChosen" class="text-sm text-warning" data-test="theme-export-reminder">
            The words and pictures of these pages go to whoever gets the zip.
          </p>
        </section>
        <fieldset v-if="isChosen && pictures.size > 0" class="space-y-1.5">
          <legend class="text-sm font-medium">Pictures</legend>
          <div
            v-for="picture in pictures.values()"
            :key="picture.uuid"
            data-test="theme-export-picture"
          >
            <UCheckbox
              :model-value="withoutPictures.has(picture.uuid)"
              :label="`Leave out ${picture.path.replace(/^assets\//, '')} (${bytes(picture.size)})`"
              :description="`In ${picture.files.join(', ')}. Left out, it is a placeholder to fill in.`"
              :disabled="downloading || reviewing"
              @update:model-value="
                (on: boolean | 'indeterminate') => togglePicture(picture.uuid, on === true)
              "
            />
          </div>
        </fieldset>
        <template v-if="review">
          <div class="space-y-2" data-test="theme-export-review">
            <p
              class="text-sm"
              :class="tooLarge ? 'text-warning' : 'text-muted'"
              data-test="theme-export-size"
            >
              The zip is {{ bytes(review.size.zip) }}; another site takes
              {{ bytes(review.size.limit) }} at most.
              <template v-if="tooLarge">Leave pictures out to make it smaller.</template>
            </p>
            <ThemeFindings
              v-if="review.notes.length > 0"
              title="What becomes of what is only this site’s:"
              :rows="
                review.notes.map((n) => ({
                  place: `${n.file} ${n.place}`,
                  text: `${n.what} ${n.becomes}`,
                }))
              "
              :more="notShown(review.more, 'notes')"
              folded
              data-test="theme-export-notes"
            />
          </div>
        </template>
        <p role="status" class="text-sm text-muted">
          <template v-if="checking || reviewing">Checking what goes into the zip…</template>
          <template v-else-if="isChosen && !review"
            >Review what goes into the zip before you download it.</template
          >
          <template v-else-if="checkFailed && !review"
            >The theme could not be checked. You can download it all the same.</template
          >
          <template v-else-if="shownCheck && !hasProblems"
            >Another Thallo site can install this zip.</template
          >
        </p>
        <div
          v-if="shownCheck && hasProblems"
          class="rounded-lg border border-warning/40 bg-warning/5 p-3 text-default"
          data-test="theme-download-problems"
        >
          <ThemeFindings
            title="Another site would refuse this zip. You can download it all the same."
            :rows="shownCheck.problems.map((p) => ({ place: place(p), text: p.message }))"
            :more="notShown(shownCheck.more, 'problems')"
          />
        </div>
        <ThemeFindings
          v-if="shownCheck && shownCheck.left_out.length > 0"
          title="Not in the zip:"
          :rows="shownCheck.left_out.map((text) => ({ text }))"
          :more="notShown(shownCheck.more, 'left_out')"
          data-test="theme-left-out"
        />
        <div v-if="error" role="alert" class="space-y-1 text-sm text-error wrap-anywhere">
          <p>{{ error }}</p>
          <ul
            v-if="errorList.length > 0"
            class="list-disc ps-5"
            data-test="theme-export-error-list"
          >
            <li v-for="row in errorList" :key="row">{{ row }}</li>
          </ul>
        </div>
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
          :icon="isChosen && !review ? 'i-lucide-list-checks' : 'i-lucide-download'"
          :label="buttonLabel"
          :loading="downloading || reviewing"
          :disabled="checking"
          data-test="theme-download"
          @click="download"
        />
      </div>
    </template>
  </UModal>
</template>
