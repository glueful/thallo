<script setup lang="ts">
// A choice property's control (visual builder spec §3.4): the closed set as a segmented control,
// and — where the row takes a typed length and the context offers it — a Custom entry after it
// (custom style values spec §5).
import type { LiteralValue } from '@/style/types'
import type { CustomOffer } from '@/style/literal'
import CustomEntry from './CustomEntry.vue'

defineProps<{
  choices: string[]
  modelValue: string | null
  disabled?: boolean
  name?: string
  /** What a choice reads as, where the stored value is not the word for it (`80` → `80%`). */
  labels?: Record<string, string>
  /**
   * A note after a choice that stays choosable — Weight's "— not in this family" for a weight the
   * chosen typeface does not supply (block typeface spec §4.2).
   */
  marks?: Record<string, string>
  /** The row's Custom entry; absent where the row or the context offers none. */
  custom?: CustomOffer | null
}>()
const emit = defineEmits<{ 'update:modelValue': [value: string]; custom: [value: LiteralValue] }>()
</script>

<template>
  <div class="space-y-1">
    <div class="flex flex-wrap gap-1" role="group" :aria-label="name">
      <button
        v-for="choice in choices"
        :key="choice"
        type="button"
        class="rounded-md border px-2 py-1 text-xs capitalize"
        :class="
          choice === modelValue
            ? 'border-primary bg-primary/10 font-medium text-primary'
            : 'border-default text-muted hover:text-default'
        "
        :aria-pressed="choice === modelValue ? 'true' : 'false'"
        :disabled="disabled"
        :data-test="`choice-${choice}`"
        @click="emit('update:modelValue', choice)"
      >
        {{ labels?.[choice] ?? choice }}
        <span v-if="marks?.[choice]" class="normal-case text-muted" data-test="choice-mark">
          {{ marks[choice] }}
        </span>
      </button>
    </div>
    <CustomEntry
      v-if="custom"
      :offer="custom"
      :disabled="disabled"
      @pick="(v) => emit('custom', v)"
    />
  </div>
</template>
