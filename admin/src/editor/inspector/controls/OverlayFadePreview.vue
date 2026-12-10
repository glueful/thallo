<script setup lang="ts">
// Overlay fade spec, "Inspector", and overlay control spec, Part 2: the active width's fade over a
// checkerboard standing for the photo — From at its opacity from Fade starts at, Fade to (or clear)
// at its own at Fade ends at — each end named on its side, so a direction cannot be read backwards.
import { computed } from 'vue'
import { clearEnd, effectiveStops, solidEnd } from '@/style/overlayFade'

const props = defineProps<{
  from: string
  fromName: string
  fromOpacity: number
  /** Fade to's colour; null is clear. */
  to: string | null
  toName: string | null
  toOpacity: number
  angle: number
  start: number
  end: number
}>()

const mix = (colour: string, opacity: number) =>
  `color-mix(in srgb, ${colour} ${Math.round(opacity * 100)}%, transparent)`
const swatch = computed(() => {
  const stops = effectiveStops(props.start, props.end)
  const to = props.to === null ? 'transparent' : mix(props.to, props.toOpacity)
  return {
    backgroundImage: `linear-gradient(${props.angle}deg, ${mix(props.from, props.fromOpacity)} ${stops.start}%, ${to} ${stops.end}%), repeating-conic-gradient(#ccc 0% 25%, #fff 0% 50%)`,
    backgroundSize: 'auto, 12px 12px',
  }
})
const toLabel = computed(() => props.toName ?? 'Clear')
const title = computed(
  () =>
    `${props.fromName} at the ${solidEnd(props.angle)}, ${props.toName ?? 'clear'} at the ${clearEnd(props.angle)}`,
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
      <span class="font-medium text-default">{{ fromName }}</span> at the {{ solidEnd(angle) }},
      <span class="font-medium text-default">{{ toLabel }}</span> at the {{ clearEnd(angle) }}
    </p>
  </div>
</template>
