<script setup lang="ts">
// One list of what a review found: where, and what. It can have hundreds of rows, so it scrolls in its own
// box, which the keyboard can reach too. `folded` lists are opened by whoever wants to read them.
import { useId } from 'vue'

defineProps<{
  title: string
  rows: { place?: string; text: string }[]
  /** How many more there are than the rows. */
  more?: number
  folded?: boolean
}>()
const heading = useId()
</script>

<template>
  <UCollapsible :default-open="!folded" :disabled="!folded">
    <button
      v-if="folded"
      type="button"
      class="group flex w-full items-center gap-1.5 rounded text-left text-sm font-medium text-default focus-visible:outline-2 focus-visible:outline-primary"
    >
      <UIcon
        name="i-lucide-chevron-right"
        class="size-4 shrink-0 text-muted transition-transform group-data-[state=open]:rotate-90"
      />
      <span :id="heading" class="min-w-0">{{ title }} ({{ rows.length + (more ?? 0) }})</span>
    </button>
    <p v-else :id="heading" class="text-sm font-medium">{{ title }}</p>
    <template #content>
      <div
        role="region"
        :aria-labelledby="heading"
        :tabindex="rows.length > 5 ? 0 : undefined"
        class="mt-1.5 max-h-60 overflow-y-auto rounded text-sm focus-visible:outline-2 focus-visible:outline-primary"
        :class="folded ? 'pl-5.5' : ''"
      >
        <ul class="space-y-1">
          <li v-for="(row, i) in rows" :key="i" class="wrap-anywhere">
            <span v-if="row.place" class="font-mono text-xs">{{ row.place }}</span>
            {{ row.text }}
          </li>
          <li v-if="more" class="text-muted">and {{ more }} more</li>
        </ul>
      </div>
    </template>
  </UCollapsible>
</template>
