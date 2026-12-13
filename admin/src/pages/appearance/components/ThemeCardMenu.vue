<script setup lang="ts">
// What can be done with one theme, beside its card: a card is a radio button, and a button cannot hold
// another one.
import { useTemplateRef } from 'vue'
import type { ThemeCard } from '@/queries/templates'

const props = defineProps<{ card: ThemeCard }>()
const emit = defineEmits<{
  /** With the menu's button: the item that was chosen is gone, so a dialog gives the focus back to it. */
  download: [card: ThemeCard, from: HTMLElement | null]
}>()
const button = useTemplateRef<{ $el: HTMLElement }>('button')

const items = [
  {
    label: 'Download…',
    icon: 'i-lucide-download',
    onSelect: () => emit('download', props.card, button.value?.$el ?? null),
  },
]
</script>

<template>
  <UDropdownMenu :items="items" :content="{ align: 'end' }">
    <UButton
      ref="button"
      icon="i-lucide-ellipsis-vertical"
      color="neutral"
      variant="outline"
      size="xs"
      :aria-label="`More for ${card.title}`"
      :data-test="`theme-menu-${card.name}`"
    />
  </UDropdownMenu>
</template>
