<script setup lang="ts">
// Overlay fade spec, "Inspector": the active width's fade over a checkerboard standing for the photo,
// its solid end marked Colour and its clear end Clear, so a direction cannot be read backwards.
import { computed } from 'vue'
import { clearEnd, solidEnd } from '@/style/overlayFade'

const props = defineProps<{ colour: string; opacity: number; angle: number; end: number }>()

const swatch = computed(() => ({
  backgroundImage: `linear-gradient(${props.angle}deg, color-mix(in srgb, ${props.colour} ${Math.round(props.opacity * 100)}%, transparent) 0%, transparent ${props.end}%), repeating-conic-gradient(#ccc 0% 25%, #fff 0% 50%)`,
  backgroundSize: 'auto, 12px 12px',
}))
const title = computed(
  () => `Solid at the ${solidEnd(props.angle)}, clear at the ${clearEnd(props.angle)}`,
)
</script>

<template>
  <div class="flex items-center gap-2" :title="title" data-test="overlay-fade-preview">
    <div
      class="relative size-16 shrink-0 overflow-hidden rounded border border-default"
      :style="swatch"
      aria-hidden="true"
      data-test="overlay-fade-swatch"
    />
    <p class="text-[11px] text-muted">
      <span class="font-medium text-default">Colour</span> at the {{ solidEnd(angle) }},
      <span class="font-medium text-default">Clear</span> at the {{ clearEnd(angle) }}
    </p>
  </div>
</template>
