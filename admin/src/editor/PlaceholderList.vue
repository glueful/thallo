<script setup lang="ts">
// What a starter page leaves for the site to fill in (theme blocks and pages design: "After
// inserting, the editor lists the page's placeholders and takes the author to each"). Each row
// takes the author to its block and field; a filled one is marked done. Not stored: it goes when
// the page is left, or when the author closes it.
import { computed } from 'vue'

export interface PlaceholderItem {
  key: string
  label: string
  kind: string
  done: boolean
}

const props = defineProps<{ items: PlaceholderItem[] }>()
const emit = defineEmits<{ go: [key: string]; close: [] }>()

const KIND_ICONS: Record<string, string> = {
  link: 'i-lucide-link',
  image: 'i-lucide-image',
  file: 'i-lucide-file',
  product: 'i-lucide-shopping-bag',
  category: 'i-lucide-folder',
  reference: 'i-lucide-file-symlink',
  font: 'i-lucide-type',
}
const left = computed(() => props.items.filter((i) => !i.done).length)
</script>

<template>
  <section
    v-if="items.length > 0"
    class="rounded-md border border-default bg-default p-3 text-sm"
    aria-labelledby="placeholder-list-title"
    data-test="placeholder-list"
  >
    <div class="mb-2 flex items-center justify-between gap-2">
      <h3 id="placeholder-list-title" class="font-medium">
        To fill in
        <span class="font-normal text-muted" role="status" data-test="placeholder-left">
          {{ left === 0 ? '— all done' : `— ${left} left` }}
        </span>
      </h3>
      <UButton
        size="xs"
        variant="ghost"
        color="neutral"
        icon="i-lucide-x"
        aria-label="Close the list of what to fill in"
        data-test="placeholder-close"
        @click="emit('close')"
      />
    </div>
    <ul class="space-y-1">
      <li v-for="item in items" :key="item.key">
        <button
          type="button"
          class="flex w-full items-center gap-2 rounded px-2 py-1 text-left hover:bg-elevated focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
          :data-test="`placeholder-${item.key}`"
          :data-done="item.done ? 'true' : undefined"
          @click="emit('go', item.key)"
        >
          <UIcon
            :name="
              item.done ? 'i-lucide-circle-check' : (KIND_ICONS[item.kind] ?? 'i-lucide-circle')
            "
            class="size-4 shrink-0"
            :class="item.done ? 'text-success' : 'text-muted'"
            aria-hidden="true"
          />
          <span :class="item.done ? 'text-muted line-through' : ''">{{ item.label }}</span>
          <span class="sr-only">{{ item.done ? '(done)' : '' }}</span>
        </button>
      </li>
    </ul>
  </section>
</template>
