<script setup lang="ts">
// Overlay control spec, Part 2, "Inspector": the colour an overlay starts from — White, Black (the
// tones Light and Dark) or a palette colour (the tone Colour and Overlay colour). The row writes
// them; this only says which was picked.
import { computed } from 'vue'
import type { StyleSchemaResult } from '@/queries/styleSchema'
import TokenScaleControl from './TokenScaleControl.vue'

const props = defineProps<{
  /** The overlay's tone in force at this width: light, dark, color, none or null. */
  tone: string | null
  /** Overlay colour's token (`color.brand-2`), shown pressed while the tone is Colour. */
  colour: string | null
  names: string[]
  values: Record<string, string>
  palette?: StyleSchemaResult['palette']
  scopedSkin?: boolean
}>()
const emit = defineEmits<{ pick: [from: 'white' | 'black' | string] }>()

// White and Black are their own choices (the tones), so the palette leaves them out, and Transparent.
const OWN = new Set(['white', 'black', 'transparent'])
const paletteNames = computed(() => props.names.filter((n) => !OWN.has(n)))
const TONE_BUTTONS = [
  { key: 'white', tone: 'light', label: 'White', fill: '#fff' },
  { key: 'black', tone: 'dark', label: 'Black', fill: '#000' },
] as const
</script>

<template>
  <div class="space-y-2">
    <div class="flex flex-wrap gap-1" role="group" aria-label="From">
      <button
        v-for="b in TONE_BUTTONS"
        :key="b.key"
        type="button"
        class="inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-xs"
        :class="
          tone === b.tone
            ? 'border-primary bg-primary/10 font-medium text-primary'
            : 'border-default text-muted hover:text-default'
        "
        :aria-pressed="tone === b.tone ? 'true' : 'false'"
        :data-test="`overlay-from-${b.key}`"
        @click="emit('pick', b.key)"
      >
        <span
          class="inline-block size-3 shrink-0 rounded-full ring-1 ring-default"
          :style="{ background: b.fill }"
        />
        {{ b.label }}
      </button>
    </div>
    <TokenScaleControl
      domain="color"
      :names="paletteNames"
      :values="values"
      :model-value="tone === 'color' ? colour : null"
      :palette="palette"
      :scoped-skin="scopedSkin"
      @update:model-value="(token) => emit('pick', token)"
    />
  </div>
</template>
