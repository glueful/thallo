<script setup lang="ts">
// Overlay control spec, Part 2, "Inspector": the colour a fade reaches — Transparent (the token
// color.transparent, an explicit clear that overrides a class's colour) or a palette colour. Not
// named "Clear", which is the row's own action: removing the block's declaration.
import { computed } from 'vue'
import type { StyleSchemaResult } from '@/queries/styleSchema'
import TokenScaleControl from './TokenScaleControl.vue'

const props = defineProps<{
  /** The token in force (`color.brand-2`, `color.transparent`), or null. */
  value: string | null
  names: string[]
  values: Record<string, string>
  palette?: StyleSchemaResult['palette']
  scopedSkin?: boolean
}>()
const emit = defineEmits<{ pick: [token: string] }>()

const TRANSPARENT = 'color.transparent'
const paletteNames = computed(() => props.names.filter((n) => n !== 'transparent'))
</script>

<template>
  <div class="space-y-2">
    <button
      type="button"
      class="inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-xs"
      :class="
        value === TRANSPARENT
          ? 'border-primary bg-primary/10 font-medium text-primary'
          : 'border-default text-muted hover:text-default'
      "
      :aria-pressed="value === TRANSPARENT ? 'true' : 'false'"
      data-test="overlay-fadeto-transparent"
      @click="emit('pick', TRANSPARENT)"
    >
      <span class="swatch-checker inline-block size-3 shrink-0 rounded-full ring-1 ring-default" />
      Transparent
    </button>
    <TokenScaleControl
      domain="color"
      :names="paletteNames"
      :values="values"
      :model-value="value === TRANSPARENT ? null : value"
      :palette="palette"
      :scoped-skin="scopedSkin"
      @update:model-value="(token) => emit('pick', token)"
    />
  </div>
</template>
