<script setup lang="ts">
// The totals breakdown (manual draft discounts design §4), shared by the draft, the order and
// the invoice. The rows marked added sum to the total; included tax is listed but not added; the
// savings line — every discount including a free-shipping waiver already out of Shipping — sits
// below the total and is never part of the arithmetic.
import { computed } from 'vue'
import { taxRowLabel } from '@/utils/taxRow'
import { totalsBreakdown, type TotalsRowKey } from '@/queries/manualDiscounts'

const props = defineProps<{
  totals: {
    subtotal: number
    discount_total: number
    shipping_total: number
    tax_total: number
    grand_total: number
    prices_include_tax: boolean
    lines: Array<{ discount_amount: number }>
  }
  money: (minor: number) => string
  /** data-test prefix: each row is `<prefix>-total-<key>` (subtotal, merchandise-discounts,
   * shipping, tax, tax-included), then `<prefix>-total-grand` and `<prefix>-totals-savings`. Rows
   * carry `data-totals-row` and `data-added`. */
  prefix: string
  totalLabel?: string
}>()

const LABELS: Record<TotalsRowKey, string> = {
  subtotal: 'Subtotal',
  merchandise_discounts: 'Merchandise discounts',
  shipping: 'Shipping',
  tax: taxRowLabel(false),
  tax_included: taxRowLabel(true),
}

const breakdown = computed(() =>
  totalsBreakdown({
    subtotal: props.totals.subtotal,
    merchandiseDiscounts: props.totals.lines.reduce((sum, l) => sum + l.discount_amount, 0),
    shipping_total: props.totals.shipping_total,
    tax_total: props.totals.tax_total,
    discount_total: props.totals.discount_total,
    grand_total: props.totals.grand_total,
    pricesIncludeTax: props.totals.prices_include_tax,
  }),
)

const savingsText = computed(() => {
  const s = breakdown.value.savings
  return s
    ? `Total savings: ${props.money(s.total)}, including free shipping of ${props.money(s.freeShipping)}`
    : ''
})

function testId(key: TotalsRowKey): string {
  return `${props.prefix}-total-${key.replace('_', '-')}`
}

function signed(amount: number): string {
  return amount < 0 ? `−${props.money(-amount)}` : props.money(amount)
}
</script>

<template>
  <div class="flex flex-col gap-1">
    <dl class="flex flex-col gap-1 text-sm">
      <div
        v-for="row in breakdown.rows"
        :key="row.key"
        :data-test="testId(row.key)"
        data-totals-row
        :data-added="String(row.added)"
        :class="['flex justify-between gap-4', row.added ? 'text-default' : 'text-muted']"
      >
        <dt>{{ LABELS[row.key] }}</dt>
        <dd class="tabular-nums" data-test="totals-amount">{{ signed(row.amount) }}</dd>
      </div>
      <div
        class="flex justify-between gap-4 border-t border-default pt-1 font-semibold text-default"
        :data-test="`${prefix}-total-grand`"
      >
        <dt>{{ totalLabel ?? 'Total' }}</dt>
        <dd class="tabular-nums">{{ money(breakdown.total) }}</dd>
      </div>
    </dl>
    <p v-if="breakdown.savings" class="text-xs text-muted" :data-test="`${prefix}-totals-savings`">
      {{ savingsText }}
    </p>
  </div>
</template>
