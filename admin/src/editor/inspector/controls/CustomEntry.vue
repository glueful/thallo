<script setup lang="ts">
// The Custom entry after a row's presets (custom style values spec §5): pressed while a literal is
// in force, opening the number-and-unit control. Where the block's template cannot draw a custom
// value it is disabled with the reason, and a stored literal is named as not applied.
import { computed, ref, watch } from 'vue'
import type { LiteralValue } from '@/style/types'
import { formatLiteral, type CustomOffer } from '@/style/literal'
import CustomLengthControl from './CustomLengthControl.vue'

const props = defineProps<{ offer: CustomOffer; disabled?: boolean }>()
const emit = defineEmits<{ pick: [value: LiteralValue] }>()

const unavailable = computed(() => props.offer.unavailable !== null)
const open = ref(props.offer.value !== null && !unavailable.value)
watch(
  () => props.offer.value,
  (v) => {
    if (v !== null && !unavailable.value) open.value = true
  },
)
const pressed = computed(() => props.offer.value !== null && !unavailable.value)
</script>

<template>
  <div class="space-y-1">
    <button
      type="button"
      class="rounded-md border px-2 py-1 text-xs"
      :class="
        pressed || open
          ? 'border-primary bg-primary/10 font-medium text-primary'
          : 'border-default text-muted hover:text-default'
      "
      :aria-pressed="pressed ? 'true' : 'false'"
      :aria-expanded="open ? 'true' : 'false'"
      :disabled="disabled || unavailable"
      :title="offer.unavailable ?? undefined"
      data-test="custom-entry"
      @click="open = !open"
    >
      Custom
    </button>
    <CustomLengthControl
      v-if="open && !unavailable"
      :units="offer.units"
      :model-value="offer.value"
      :disabled="disabled"
      @update:model-value="(v) => emit('pick', v)"
    />
    <p v-if="unavailable" class="text-[11px] text-muted" data-test="custom-unavailable">
      {{ offer.unavailable }}
    </p>
    <p
      v-if="unavailable && offer.value !== null"
      class="text-[11px] text-warning"
      data-test="custom-not-applied"
    >
      Custom {{ formatLiteral(offer.value) }} — not applied
    </p>
  </div>
</template>
