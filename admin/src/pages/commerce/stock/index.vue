<script setup lang="ts">
// Commerce → Stock history (stock history design, Store-wide page): every stock change across the
// store, filtered by UTC dates, reason or write-offs only, with a summary of all write-offs in the
// same dates.
//
// Access: /commerce/meta itself needs View commerce, so a user without it gets a 403 there (not
// `can_view: false`). Neither stock query is enabled until meta has loaded with `can_view`; a 403
// (or a defensive `can_view: false`) shows the permission message, any other meta failure a
// retryable error.
//
// Dates are inclusive UTC calendar days: "today" comes from the UTC clock, and a picked date is
// sent exactly as picked. The list and the summary always use the same from/to.
import { computed, ref } from 'vue'
import { ApiError } from '@/api/errors'
import { useCommerceMeta } from '@/queries/commerceMeta'
import { STOCK_ADJUST_REASONS } from '@/queries/commerceCatalog'
import {
  lastDaysUtc,
  stockReasonLabel,
  useStockHistory,
  useWriteOffSummary,
  type StockFilters,
} from '@/queries/commerceStock'
import StockHistoryList from '@/pages/commerce/components/StockHistoryList.vue'
import WriteOffSummary from './components/WriteOffSummary.vue'

const metaQuery = useCommerceMeta()
const access = computed<'loading' | 'ok' | 'denied' | 'error'>(() => {
  const meta = metaQuery.data.value
  if (meta) return meta.can_view ? 'ok' : 'denied'
  const error = metaQuery.error.value
  if (error instanceof ApiError && error.status === 403) return 'denied'
  if (error) return 'error'
  return 'loading'
})
const showCost = computed(() => metaQuery.data.value?.can_view_costs === true)

const initial = lastDaysUtc(30)
const from = ref(initial.from)
const to = ref(initial.to)
const ALL = '__all'
const reason = ref<string>(ALL)
const writeOffsOnly = ref(false)

const REASON_ITEMS = [
  { label: 'All reasons', value: ALL },
  ...['order', 'release', 'refund_restock'].map((r) => ({ label: stockReasonLabel(r), value: r })),
  ...STOCK_ADJUST_REASONS.map((r) => ({ label: r.label, value: r.value as string })),
]

const filters = computed<StockFilters>(() => ({
  from: from.value || undefined,
  to: to.value || undefined,
  reason: reason.value === ALL ? undefined : reason.value,
  write_off: writeOffsOnly.value,
}))
const enabled = () => access.value === 'ok'

const history = useStockHistory(filters, { enabled })
const summary = useWriteOffSummary(filters, { enabled })
</script>

<template>
  <UDashboardPanel id="commerce-stock">
    <template #header>
      <UDashboardNavbar title="Stock history" />
    </template>

    <template #body>
      <UAlert
        v-if="access === 'denied'"
        color="neutral"
        variant="subtle"
        icon="i-lucide-lock"
        title="You don’t have permission to view stock history."
        data-test="stock-page-denied"
      />
      <UAlert
        v-else-if="access === 'error'"
        color="error"
        variant="subtle"
        title="Couldn’t load commerce settings."
        data-test="stock-page-meta-error"
      >
        <template #actions>
          <UButton
            size="xs"
            label="Retry"
            data-test="stock-page-meta-retry"
            @click="metaQuery.refetch()"
          />
        </template>
      </UAlert>
      <div v-else-if="access === 'ok'" class="space-y-6">
        <div class="flex flex-wrap items-end gap-3">
          <UFormField label="From (UTC)">
            <UInput v-model="from" type="date" data-test="stock-from" />
          </UFormField>
          <UFormField label="To (UTC)">
            <UInput v-model="to" type="date" data-test="stock-to" />
          </UFormField>
          <UFormField label="Reason">
            <USelect v-model="reason" :items="REASON_ITEMS" class="w-52" data-test="stock-reason" />
          </UFormField>
          <USwitch
            v-model="writeOffsOnly"
            label="Write-offs only"
            class="pb-2"
            data-test="stock-write-offs-only"
          />
        </div>

        <UAlert
          v-if="summary.error.value"
          color="error"
          variant="subtle"
          title="Couldn’t load the write-offs summary."
          data-test="write-off-summary-error"
        >
          <template #actions>
            <UButton
              size="xs"
              label="Retry"
              data-test="write-off-summary-retry"
              @click="summary.refetch()"
            />
          </template>
        </UAlert>
        <WriteOffSummary v-else-if="summary.data.value" :summary="summary.data.value" />

        <UAlert
          v-if="history.error.value"
          color="error"
          variant="subtle"
          title="Couldn’t load the stock history."
          data-test="stock-history-error"
        >
          <template #actions>
            <UButton
              size="xs"
              label="Retry"
              data-test="stock-history-retry"
              @click="history.reload()"
            />
          </template>
        </UAlert>
        <StockHistoryList
          :rows="history.rows.value"
          :show-product="true"
          :show-cost="showCost"
          :has-more="history.hasMore.value"
          :loading="history.loading.value"
          :failed="history.error.value !== null"
          :load-more-failed="history.loadMoreFailed.value"
          @load-more="history.loadMore()"
        />
      </div>
    </template>
  </UDashboardPanel>
</template>

<route lang="yaml">
meta:
  requiresAuth: true
  requiresCapability: thallo.commerce
</route>
