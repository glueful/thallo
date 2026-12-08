<script setup lang="ts">
// The rows of a stock history (stock history design): when (UTC), what moved (store-wide only),
// the change, the reason, the note, the unit cost (View costs only) and what caused it. Shared by
// the variant history slideover and the Stock history page; loading is the caller's job.
import { useMoney } from '@/composables/useMoney'
import { formatMovementTime, stockReasonLabel, type StockMovement } from '@/queries/commerceStock'
import StockReferenceLink from './StockReferenceLink.vue'

defineProps<{
  rows: StockMovement[]
  /** Store-wide: name the product and SKU of each row. */
  showProduct: boolean
  /** View costs: the unit cost column. */
  showCost: boolean
  hasMore: boolean
  loading: boolean
}>()
const emit = defineEmits<{ 'load-more': [] }>()

const { format } = useMoney()

/** "+10" / "−2" (a real minus sign). */
function change(delta: number): string {
  return delta > 0 ? `+${delta}` : delta < 0 ? `−${Math.abs(delta)}` : '0'
}

function unitCost(row: StockMovement): string {
  return row.unit_cost === null || row.unit_cost === undefined ? '—' : format(row.unit_cost)
}
</script>

<template>
  <div class="space-y-3">
    <div class="overflow-x-auto">
      <table class="w-full text-sm" data-test="stock-history-table">
        <thead class="text-left text-muted">
          <tr class="border-b border-default">
            <th class="py-2 pr-3 font-medium">When (UTC)</th>
            <th v-if="showProduct" class="py-2 pr-3 font-medium">Product</th>
            <th class="py-2 pr-3 text-right font-medium">Change</th>
            <th class="py-2 pr-3 font-medium">Reason</th>
            <th class="py-2 pr-3 font-medium">Note</th>
            <th
              v-if="showCost"
              class="py-2 pr-3 text-right font-medium"
              data-test="stock-history-cost"
            >
              Unit cost
            </th>
            <th class="py-2 font-medium">Source</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="row in rows"
            :key="row.uuid"
            class="border-b border-default last:border-0"
            data-test="stock-history-row"
          >
            <td class="py-2 pr-3 whitespace-nowrap tabular-nums">
              {{ formatMovementTime(row.created_at) }}
            </td>
            <td v-if="showProduct" class="py-2 pr-3">
              <RouterLink
                v-if="row.product_uuid"
                :to="`/commerce/products/${row.product_uuid}`"
                class="text-primary hover:underline"
              >
                {{ row.product_name }}
              </RouterLink>
              <span v-if="row.product_uuid && row.sku" class="ml-1 text-muted">{{ row.sku }}</span>
              <span v-if="!row.product_uuid" class="text-muted">Deleted variant</span>
            </td>
            <td
              class="py-2 pr-3 text-right tabular-nums"
              :class="row.delta < 0 ? 'text-error' : row.delta > 0 ? 'text-success' : ''"
            >
              {{ change(row.delta) }}
            </td>
            <td class="py-2 pr-3">{{ stockReasonLabel(row.reason) }}</td>
            <td class="py-2 pr-3 text-muted">{{ row.note ?? '' }}</td>
            <td
              v-if="showCost"
              class="py-2 pr-3 text-right tabular-nums"
              data-test="stock-history-unit-cost"
            >
              {{ unitCost(row) }}
            </td>
            <td class="py-2"><StockReferenceLink :movement="row" /></td>
          </tr>
        </tbody>
      </table>
    </div>
    <p
      v-if="!loading && rows.length === 0"
      class="text-sm text-muted"
      data-test="stock-history-empty"
    >
      No stock changes match.
    </p>
    <UButton
      v-if="hasMore"
      size="xs"
      color="neutral"
      variant="subtle"
      label="Load more"
      :loading="loading"
      data-test="stock-history-more"
      @click="emit('load-more')"
    />
  </div>
</template>
