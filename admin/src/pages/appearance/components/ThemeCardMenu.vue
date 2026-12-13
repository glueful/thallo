<script setup lang="ts">
// What can be done with one theme, beside its card: a card is a radio button, and a button cannot hold
// another one.
import { computed, useTemplateRef } from 'vue'
import type { ThemeCard } from '@/queries/templates'

const props = defineProps<{
  card: ThemeCard
  /** Whether this user may change the themes, and not only download one. */
  changeable?: boolean
  /** Whether the server can; the page says why not. */
  writable?: boolean
}>()
const emit = defineEmits<{
  /** With the menu's button: the item that was chosen is gone, so a dialog gives the focus back to it. */
  download: [card: ThemeCard, from: HTMLElement | null]
  change: [action: 'replace' | 'restore' | 'delete', card: ThemeCard, from: HTMLElement | null]
}>()
const button = useTemplateRef<{ $el: HTMLElement }>('button')
const from = () => button.value?.$el ?? null

const items = computed(() => {
  const change = (action: 'replace' | 'restore' | 'delete', label: string, icon: string) => ({
    label,
    icon,
    disabled: !props.writable,
    onSelect: () => emit('change', action, props.card, from()),
  })
  const download = {
    label: 'Download…',
    icon: 'i-lucide-download',
    onSelect: () => emit('download', props.card, from()),
  }
  // Thallo's own theme comes with Thallo: nobody can put another in its place.
  if (!props.changeable || props.card.name === 'default') return [[download]]
  return [
    [
      download,
      change('replace', 'Replace…', 'i-lucide-replace'),
      ...(props.card.has_previous
        ? [change('restore', 'Restore previous', 'i-lucide-undo-2')]
        : []),
    ],
    [{ ...change('delete', 'Delete…', 'i-lucide-trash-2'), color: 'error' as const }],
  ]
})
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
