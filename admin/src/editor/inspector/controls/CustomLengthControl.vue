<script setup lang="ts">
// A typed length (custom style values spec §5): a number and a unit from the row's own units. The
// value is written when it is committed (Enter or leaving the field, or a unit change) and only
// while it is valid; an invalid one says what is wrong, from the unit's bounds, and writes nothing.
// A line height's plain number is the unit `''`, shown as Unitless (custom type values design).
import { computed, ref, watch } from 'vue'
import type { LiteralUnits } from '@/style/schema'
import type { LiteralValue } from '@/style/types'
import { formatNumber, literalError, toLiteral } from '@/style/literal'

const props = defineProps<{
  /** The units the path takes, with their bounds (the row's `literal_units`). */
  units: LiteralUnits
  /** The literal in force here, or null. */
  modelValue: LiteralValue | null
  disabled?: boolean
  /** What the number field is called, for a screen reader. */
  label?: string
}>()
const emit = defineEmits<{ 'update:modelValue': [value: LiteralValue] }>()

const unitNames = computed(() => Object.keys(props.units))
const firstUnit = () => unitNames.value[0] ?? 'px'

// A number field's v-model hands back a number once something is typed; read it as text.
const raw = ref<string | number>('')
const text = () => String(raw.value ?? '')
const unit = ref(firstUnit())
/** Whether the author has committed a value yet: a fresh field says nothing about being empty. */
const touched = ref(false)

/** What was last written, so Enter then leaving the field writes once. */
let sent: LiteralValue | null = null

function sync(value: LiteralValue | null): void {
  sent = value
  raw.value = value === null ? '' : formatNumber(value.number)
  unit.value = value !== null && value.unit in props.units ? value.unit : firstUnit()
  touched.value = false
}
watch(() => props.modelValue, sync, { immediate: true })

const error = computed(() => (touched.value ? literalError(props.units, text(), unit.value) : null))

function commit(): void {
  touched.value = true
  if (literalError(props.units, text(), unit.value) !== null) return
  const next = toLiteral(text(), unit.value)
  if (sent !== null && sent.number === next.number && sent.unit === next.unit) return
  sent = next
  emit('update:modelValue', next)
}
function onUnit(): void {
  // A unit change commits only once there is a number to go with it.
  if (text().trim() === '') return
  commit()
}
</script>

<template>
  <div class="space-y-1" data-test="custom-length">
    <div class="flex items-center gap-1">
      <input
        v-model="raw"
        type="number"
        inputmode="decimal"
        step="any"
        class="w-20 rounded-md border border-default bg-default px-2 py-1 text-xs"
        :class="error ? 'border-error' : ''"
        :aria-label="label ?? 'Custom value'"
        :aria-invalid="error ? 'true' : 'false'"
        :disabled="disabled"
        data-test="custom-length-number"
        @change="commit"
        @keydown.enter.prevent="commit"
      />
      <select
        v-model="unit"
        class="rounded-md border border-default bg-default px-1 py-1 text-xs"
        aria-label="Unit"
        :disabled="disabled"
        data-test="custom-length-unit"
        @change="onUnit"
      >
        <option v-for="u in unitNames" :key="u" :value="u">{{ u === '' ? 'Unitless' : u }}</option>
      </select>
    </div>
    <p v-if="error" class="text-[11px] text-error" role="alert" data-test="custom-length-error">
      {{ error }}
    </p>
  </div>
</template>
