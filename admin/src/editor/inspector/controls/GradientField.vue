<script setup lang="ts">
// The gradient settings under Background (gradient backgrounds spec, "Inspector"): Fade to and its
// opacity, From's opacity, the direction, and the blend's two stops over a preview strip. None of
// them varies by screen size, so every write is at breakpoint null. Each control writes only the
// setting it moved: a stop inherited from a class stays inherited when the other handle moves.
import { computed, ref, watch } from 'vue'
import type { StylePropertyRow, StyleSchemaResult } from '@/queries/styleSchema'
import type { StyleClassRef, StyleValue } from '@/style/types'
import { resolve } from '@/style/resolver'
import { drawnState, type Beneath, type StopSource } from '@/style/gradient'
import { CUSTOM_NEEDS_TEMPLATE, isLiteral } from '@/style/literal'
import TokenScaleControl from './TokenScaleControl.vue'
import IconChoiceControl from './IconChoiceControl.vue'
import CustomEntry from './CustomEntry.vue'

const props = defineProps<{
  /** The gradient rows this block offers, in schema order. */
  rows: StylePropertyRow[]
  style: Record<string, unknown>
  classes: StyleClassRef[]
  classNames?: Record<string, string>
  vocabulary: { domains: Record<string, string[]>; values: Record<string, string> }
  palette?: StyleSchemaResult['palette']
  scopedSkin?: boolean
  /** The block's template cannot draw a gradient: every control is off, with the reason. */
  disabled?: boolean
  /** A sibling multi-selection: every selected block's style, `style` being the anchor's. */
  styles?: Record<string, unknown>[]
  /** A part: the targets it is drawn over, one stack per element, highest first. */
  beneath?: Beneath[][]
  /** The colour the theme paints the element when no From is chosen, as the stage measures it. */
  restingFill?: string | null
  /** The Background row is in this tab: From's Change can take focus there. */
  canEditFrom?: boolean
}>()
const emit = defineEmits<{
  set: [path: string, breakpoint: null, value: StyleValue | null]
  /** Change on the From line: the host moves focus to the Background row. */
  'edit-from': []
}>()

const DIRECTIONS = ['down', 'across', 'diagonal', 'radial']
const DIRECTION_ICONS: Record<string, string> = {
  down: 'i-lucide-arrow-down',
  across: 'i-lucide-arrow-right',
  diagonal: 'i-lucide-arrow-down-right',
  radial: 'i-lucide-circle-dot',
}
const DIRECTION_LABELS: Record<string, string> = {
  down: 'Down',
  across: 'Across',
  diagonal: 'Diagonal',
  radial: 'Radial',
}

const row = (path: string) => props.rows.find((r) => r.path === path)
const has = (path: string) => row(path) !== undefined

/** The value in force for one setting, through the block's classes. */
function inForce(path: string): StyleValue | null {
  const def = row(path)
  if (!def) return null
  const out = resolve(path, props.classes, props.style, {
    path,
    group: def.group,
    responsive: false,
    tokenDomain: def.token_domain,
    choices: def.choices,
    kinds: def.kinds,
  }) as Record<'base', { value: StyleValue | null }>
  return out.base.value
}
const percent = (path: string, fallback: number): number => {
  const v = inForce(path)
  return isLiteral(v) ? v.number : fallback
}

/** The block's own Fade to is a brand colour since removed: what shows instead. */
const removedNote = computed(() => {
  const anchor = states.value[0]!
  if (!anchor.removedTo) return null
  return anchor.active
    ? "This block's Fade to colour was removed from the palette; the colour it inherits shows instead."
    : "This block's Fade to colour was removed from the palette; no gradient draws."
})
/** What the From line names: the Background in force, else what the page draws without one. */
const fromName = computed(() => {
  const token = state.value.from
  if (token !== null) {
    return props.palette?.labels[token] ?? token.replace(/^color\./, '')
  }
  return props.restingFill ? "The theme's colour" : 'None — transparent'
})
const fromSwatch = computed(() =>
  state.value.from !== null ? swatch(state.value.from) : (props.restingFill ?? 'transparent'),
)
/** Every block the field writes to: the selection, else the one block. */
const all = computed(() => props.styles ?? [props.style])
const states = computed(() =>
  all.value.map((s) => drawnState(s, props.classes, props.palette, props.beneath)),
)
/** What the field shows: the first block that draws a gradient, else the anchor. */
const state = computed(() => states.value.find((s) => s.active) ?? states.value[0]!)
/** The selected blocks' gradients are not all the same. */
const mixed = computed(() => {
  const key = (s: (typeof states.value)[number]) =>
    JSON.stringify([s.active, s.to, s.stops.start, s.stops.end])
  return states.value.some((s) => key(s) !== key(states.value[0]!))
})
/** Each block's own gradient record: what the ✕ and Clear remove. */
const owns = computed(() =>
  all.value.map((st) => {
    const g = st.gradient
    return typeof g === 'object' && g !== null ? (g as Record<string, unknown>) : {}
  }),
)
const ownTo = computed(() => owns.value.some((o) => 'to' in o))
/** The rows any of the blocks sets itself, in schema order. */
const ownRows = computed(() =>
  props.rows.filter((r) => owns.value.some((o) => r.path.slice('gradient.'.length) in o)),
)
/** The stops the blocks state themselves: the other handle may not cross one (the server refuses). */
function ownStops(key: 'from_stop' | 'to_stop'): number[] {
  return owns.value.flatMap((o) =>
    isLiteral(o[key]) ? [(o[key] as { number: number }).number] : [],
  )
}

const fromOpacity = computed(() => percent('gradient.from_opacity', 100))
const toOpacity = computed(() => percent('gradient.to_opacity', 100))
const direction = computed(() => inForce('gradient.direction'))
const directionChoice = computed(() =>
  direction.value?.type === 'choice' ? direction.value.value : null,
)
const angleOffer = computed(() => {
  const units = row('gradient.direction')?.literal_units
  if (!units) return null
  return {
    units,
    value: isLiteral(direction.value) ? direction.value : null,
    unavailable: props.disabled ? CUSTOM_NEEDS_TEMPLATE : null,
  }
})

// The handles follow the stored stops, and the strip follows a handle while it is dragged.
const start = ref(state.value.stops.start)
const end = ref(state.value.stops.end)
watch(
  () => [state.value.stops.start, state.value.stops.end] as const,
  ([s, e]) => {
    start.value = s
    end.value = e
  },
)

const pct = (n: number): StyleValue => ({ type: 'literal', number: n, unit: '%' })
const clamp = (n: number) => Math.min(100, Math.max(0, Math.round(n)))
function write(path: string, n: number): void {
  let value = clamp(n)
  // Within one record a blend end may not come before its start: a handle stops at the other one
  // where a block states it (every selected block takes the one value). Over a stop it inherits,
  // the pair may cross (drawn at the start).
  if (path === 'gradient.to_stop') value = Math.max(value, ...ownStops('from_stop'))
  if (path === 'gradient.from_stop') value = Math.min(value, ...ownStops('to_stop'))
  emit('set', path, null, pct(value))
}
function committed(path: string, event: Event): void {
  write(path, Number((event.target as HTMLInputElement).value))
}
/** Arrow keys step 1, with Shift 10; the native step is replaced so each press writes once. */
function stepped(path: string, current: number, event: KeyboardEvent): void {
  const sign = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1 }[event.key]
  if (sign === undefined) return
  event.preventDefault()
  write(path, current + sign * (event.shiftKey ? 10 : 1))
}

function sourceLabel(source: StopSource, from?: string): string {
  if (source === 'own') return 'set here'
  if (source === 'default') return 'default'
  if (source === 'beneath') return `from ${from ?? 'the part beneath'}`
  return 'from a class'
}

function resetAll(): void {
  for (const r of props.rows) emit('set', r.path, null, { type: 'reset' })
}
/** Clear the group: remove the block's own values, so it inherits every setting again. */
function clearAll(): void {
  for (const r of ownRows.value) emit('set', r.path, null, null)
}
/** Handles at one point: the one that can still move away from the other lies on top. */
const startOnTop = computed(() => start.value === end.value && start.value >= 50)

/** The swatch a colour token shows in the strip. */
function swatch(token: string | null): string {
  if (token === null) return 'transparent'
  return props.palette?.swatches?.[token] ?? props.vocabulary.values[token] ?? '#888888'
}
const strip = computed(() => {
  // From as the page draws it: the colour in force, else the one the theme paints there.
  const from = `color-mix(in srgb, ${fromSwatch.value} ${fromOpacity.value}%, transparent)`
  const to = `color-mix(in srgb, ${swatch(state.value.to)} ${toOpacity.value}%, transparent)`
  return {
    backgroundImage: `linear-gradient(90deg, ${from} ${start.value}%, ${to} ${end.value}%), repeating-conic-gradient(#ccc 0% 25%, #fff 0% 50%)`,
    backgroundSize: 'auto, 12px 12px',
  }
})
</script>

<template>
  <div class="space-y-3 rounded-md border border-default p-2" data-test="gradient-field">
    <div class="flex items-center justify-between gap-2">
      <span class="text-xs font-medium">Gradient</span>
      <div class="flex gap-2">
        <button
          v-if="ownRows.length > 0"
          type="button"
          class="text-[11px] text-muted hover:text-default disabled:opacity-50"
          :disabled="disabled"
          title="Remove this block's own gradient settings, so it inherits them again"
          data-test="gradient-clear-all"
          @click="clearAll()"
        >
          Clear
        </button>
        <button
          type="button"
          class="text-[11px] text-muted hover:text-default disabled:opacity-50"
          :disabled="disabled"
          title="Turn off every gradient setting, including any a style class supplies"
          data-test="gradient-reset"
          @click="resetAll()"
        >
          Reset
        </button>
      </div>
    </div>
    <p class="text-[11px] text-muted">Fades the Background into a second colour.</p>
    <div class="space-y-1" data-test="gradient-from">
      <div class="flex items-center justify-between gap-2">
        <span class="flex min-w-0 items-center gap-1.5 text-xs">
          <span class="font-medium">From</span>
          <span
            class="size-3.5 shrink-0 rounded-full border border-default"
            :style="{ background: fromSwatch }"
            aria-hidden="true"
          />
          <span class="truncate text-muted">{{ fromName }}</span>
        </span>
        <button
          v-if="canEditFrom"
          type="button"
          class="text-[11px] text-muted hover:text-default"
          title="Choose the Background this gradient starts from"
          data-test="gradient-from-change"
          @click="emit('edit-from')"
        >
          Change
        </button>
      </div>
      <div
        v-if="state.active"
        class="h-2 rounded-full border border-default"
        :style="strip"
        aria-hidden="true"
        data-test="gradient-preview"
      />
    </div>
    <p v-if="mixed" class="text-[11px] text-muted" data-test="gradient-mixed">
      The selected blocks' gradients differ; this shows the first that has one.
    </p>
    <p v-if="disabled" class="text-[11px] text-muted" data-test="gradient-needs-template">
      {{ CUSTOM_NEEDS_TEMPLATE }}
    </p>

    <div v-if="has('gradient.to')" class="space-y-1.5" data-test="style-field-gradient.to">
      <div class="flex items-center justify-between gap-2">
        <span class="text-xs font-medium">Fade to</span>
        <div class="flex gap-2 text-[11px]">
          <button
            type="button"
            class="text-muted hover:text-default disabled:opacity-50"
            :disabled="disabled"
            title="No gradient, even where a style class sets one"
            data-test="gradient-none"
            @click="emit('set', 'gradient.to', null, { type: 'reset' })"
          >
            None
          </button>
          <button
            v-if="ownTo"
            type="button"
            class="text-muted hover:text-default disabled:opacity-50"
            :disabled="disabled"
            aria-label="Clear Fade to"
            title="Clear this block's Fade to"
            data-test="gradient-clear"
            @click="emit('set', 'gradient.to', null, null)"
          >
            ✕
          </button>
        </div>
      </div>
      <TokenScaleControl
        domain="color"
        :names="vocabulary.domains.color ?? []"
        :values="vocabulary.values"
        :model-value="state.to"
        :palette="palette"
        :scoped-skin="scopedSkin"
        :disabled="disabled"
        @update:model-value="(t) => emit('set', 'gradient.to', null, { type: 'token', value: t })"
        @clear="emit('set', 'gradient.to', null, null)"
      />
      <p v-if="removedNote" class="text-[11px] text-warning" data-test="gradient-to-removed">
        {{ removedNote }}
      </p>
    </div>

    <div
      v-for="o in [
        { path: 'gradient.from_opacity', label: 'From opacity', value: fromOpacity, test: 'from' },
        { path: 'gradient.to_opacity', label: 'Fade to opacity', value: toOpacity, test: 'to' },
      ].filter((x) => state.active && has(x.path))"
      :key="o.path"
      class="flex items-center gap-2"
      :data-test="`style-field-${o.path}`"
    >
      <label class="w-24 shrink-0 text-xs font-medium" :for="`gradient-${o.test}-opacity`">
        {{ o.label }}
      </label>
      <input
        :id="`gradient-${o.test}-opacity`"
        type="range"
        min="0"
        max="100"
        step="1"
        class="min-w-0 flex-1"
        :value="o.value"
        :disabled="disabled"
        :data-test="`gradient-${o.test}-opacity`"
        @change="committed(o.path, $event)"
        @keydown="stepped(o.path, o.value, $event)"
      />
      <span class="w-9 text-right text-[11px] tabular-nums text-muted">{{ o.value }}%</span>
    </div>

    <div
      v-if="state.active && has('gradient.direction')"
      class="space-y-1.5"
      data-test="style-field-gradient.direction"
    >
      <span class="text-xs font-medium">Direction</span>
      <div class="flex flex-wrap items-start gap-1">
        <IconChoiceControl
          :choices="DIRECTIONS"
          :icons="DIRECTION_ICONS"
          :labels="DIRECTION_LABELS"
          :model-value="directionChoice"
          :default-value="'down'"
          :disabled="disabled"
          name="Direction"
          @update:model-value="
            (c) => emit('set', 'gradient.direction', null, { type: 'choice', value: c })
          "
        />
        <CustomEntry
          v-if="angleOffer"
          :offer="angleOffer"
          :disabled="disabled"
          @pick="(v) => emit('set', 'gradient.direction', null, v)"
        />
      </div>
    </div>

    <div
      v-if="state.active && (has('gradient.from_stop') || has('gradient.to_stop'))"
      class="space-y-1.5"
      data-test="gradient-blend"
    >
      <span class="text-xs font-medium">Blend</span>
      <div class="relative h-6">
        <div
          class="absolute inset-x-0 top-1 h-4 rounded"
          :style="strip"
          data-test="gradient-strip"
        />
        <input
          v-if="has('gradient.from_stop')"
          type="range"
          min="0"
          max="100"
          step="1"
          class="gradient-handle absolute inset-0 w-full"
          :class="startOnTop ? 'z-10' : ''"
          aria-label="Blend start"
          :value="start"
          :disabled="disabled"
          data-test="gradient-start"
          @input="start = Number(($event.target as HTMLInputElement).value)"
          @change="committed('gradient.from_stop', $event)"
          @keydown="stepped('gradient.from_stop', state.stops.start, $event)"
        />
        <input
          v-if="has('gradient.to_stop')"
          type="range"
          min="0"
          max="100"
          step="1"
          class="gradient-handle absolute inset-0 w-full"
          aria-label="Blend end"
          :value="end"
          :disabled="disabled"
          data-test="gradient-end"
          @input="end = Number(($event.target as HTMLInputElement).value)"
          @change="committed('gradient.to_stop', $event)"
          @keydown="stepped('gradient.to_stop', state.stops.end, $event)"
        />
      </div>
      <div class="flex justify-between gap-2 text-[11px] text-muted">
        <span v-if="has('gradient.from_stop')" data-test="style-field-gradient.from_stop">
          Start {{ state.stops.start }}% ·
          {{ sourceLabel(state.stops.startSource, state.stops.startFrom) }}
        </span>
        <span
          v-if="has('gradient.to_stop')"
          class="text-right"
          data-test="style-field-gradient.to_stop"
        >
          End {{ state.stops.end }}% · {{ sourceLabel(state.stops.endSource, state.stops.endFrom) }}
          <span v-if="state.crossed" class="block text-warning" data-test="gradient-crossed"
            >Drawn at {{ state.stops.start }}% — before the start</span
          >
        </span>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* Two range inputs share one track: only their thumbs take the pointer. */
.gradient-handle {
  appearance: none;
  background: transparent;
  pointer-events: none;
}
.gradient-handle::-webkit-slider-thumb {
  pointer-events: auto;
}
.gradient-handle::-moz-range-thumb {
  pointer-events: auto;
}
</style>
