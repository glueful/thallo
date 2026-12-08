<script setup lang="ts">
// "All write-offs in this period" (stock history design, Store-wide page): one line per write-off
// reason that wrote something off, and the total. With View costs, the value in one of three
// readings: the value (a known zero included), "at least" when some units had no recorded cost,
// or "Value unknown" when none did. Without View costs there is no value column at all.
import { computed } from 'vue'
import { useMoney } from '@/composables/useMoney'
import {
  stockReasonLabel,
  writeOffValue,
  type WriteOffLine,
  type WriteOffSummary,
} from '@/queries/commerceStock'

const props = defineProps<{ summary: WriteOffSummary }>()

const { format } = useMoney()

const lines = computed(() => props.summary.reasons.filter((r) => r.quantity > 0))
const showValue = computed(() => writeOffValue(props.summary.total).state !== 'hidden')

function units(n: number): string {
  return `${n} ${n === 1 ? 'unit' : 'units'}`
}

function missingNote(n: number): string {
  return `${units(n)} had no recorded cost`
}

function value(line: WriteOffLine): { text: string; note: string | null } {
  const v = writeOffValue(line)
  switch (v.state) {
    case 'known':
      return { text: format(v.minor), note: null }
    case 'at_least':
      return { text: `at least ${format(v.minor)}`, note: missingNote(v.missing) }
    case 'unknown':
      return { text: 'Value unknown', note: missingNote(v.missing) }
    default:
      return { text: '', note: null }
  }
}
</script>

<template>
  <section class="space-y-2" data-test="write-off-summary">
    <h2 class="text-sm font-semibold text-highlighted">All write-offs in this period</h2>
    <p v-if="lines.length === 0" class="text-sm text-muted" data-test="write-off-none">
      No write-offs in this period
    </p>
    <div v-else class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="text-left text-muted">
          <tr class="border-b border-default">
            <th class="py-2 pr-3 font-medium">Reason</th>
            <th class="py-2 pr-3 text-right font-medium">Changes</th>
            <th class="py-2 pr-3 text-right font-medium">Units</th>
            <th
              v-if="showValue"
              class="py-2 text-right font-medium"
              data-test="write-off-value-heading"
            >
              Value
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="line in lines"
            :key="line.reason"
            class="border-b border-default"
            :data-test="`write-off-${line.reason}`"
          >
            <td class="py-2 pr-3">{{ stockReasonLabel(line.reason) }}</td>
            <td class="py-2 pr-3 text-right tabular-nums">{{ line.movement_count }}</td>
            <td class="py-2 pr-3 text-right tabular-nums">{{ line.quantity }}</td>
            <td v-if="showValue" class="py-2 text-right tabular-nums">
              <div>{{ value(line).text }}</div>
              <div v-if="value(line).note" class="text-xs text-muted">{{ value(line).note }}</div>
            </td>
          </tr>
          <tr class="font-medium" data-test="write-off-total">
            <td class="py-2 pr-3">Total</td>
            <td class="py-2 pr-3 text-right tabular-nums">{{ summary.total.movement_count }}</td>
            <td class="py-2 pr-3 text-right tabular-nums">{{ summary.total.quantity }}</td>
            <td v-if="showValue" class="py-2 text-right tabular-nums">
              <div>{{ value(summary.total).text }}</div>
              <div v-if="value(summary.total).note" class="text-xs font-normal text-muted">
                {{ value(summary.total).note }}
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
