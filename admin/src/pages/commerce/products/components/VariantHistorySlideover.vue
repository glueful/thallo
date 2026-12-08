<script setup lang="ts">
// One variant's stock history (stock history design, Product page): newest first, 24 at a time,
// with a "Write-offs only" switch. The unit cost column needs View costs. History loads only while
// the slideover is open.
import { computed, ref, watch } from 'vue'
import { useCommerceMeta } from '@/queries/commerceMeta'
import { useStockHistory } from '@/queries/commerceStock'
import StockHistoryList from '@/pages/commerce/components/StockHistoryList.vue'

const props = defineProps<{ open: boolean; variantUuid: string; title: string }>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()

const { data: meta } = useCommerceMeta()
const showCost = computed(() => meta.value?.can_view_costs === true)

const writeOffsOnly = ref(false)
watch(
  () => props.variantUuid,
  () => (writeOffsOnly.value = false),
)

const history = useStockHistory(
  () => ({ variant_uuid: props.variantUuid, write_off: writeOffsOnly.value }),
  { enabled: () => props.open && props.variantUuid !== '' },
)
</script>

<template>
  <USlideover
    :open="open"
    :title="`Stock history · ${title}`"
    :ui="{ content: 'sm:max-w-3xl' }"
    @update:open="(v: boolean) => emit('update:open', v)"
  >
    <template #body>
      <div class="space-y-4">
        <USwitch
          v-model="writeOffsOnly"
          label="Write-offs only"
          data-test="stock-history-write-offs"
        />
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
          :show-product="false"
          :show-cost="showCost"
          :has-more="history.hasMore.value"
          :loading="history.loading.value"
          :failed="history.error.value !== null"
          :load-more-failed="history.loadMoreFailed.value"
          @load-more="history.loadMore()"
        />
      </div>
    </template>
  </USlideover>
</template>
