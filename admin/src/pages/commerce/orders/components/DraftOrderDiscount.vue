<script setup lang="ts">
// The order discount on a draft (manual draft discounts design §4): applied after item discounts
// and any code, never to shipping. Saved on the draft itself through the draft edit queue.
import { computed } from 'vue'
import { useCommerceDraftMutations, type CommerceDraft } from '@/queries/commerceDrafts'
import { useCommerceMeta } from '@/queries/commerceMeta'
import { useMoney } from '@/composables/useMoney'
import { useDraftEditQueue } from '@/composables/useDraftEditQueue'
import { limitLabel, type ManualDiscountInput } from '@/queries/manualDiscounts'
import ManualDiscountEditor from './ManualDiscountEditor.vue'

const props = defineProps<{ draft: CommerceDraft }>()

const { update } = useCommerceDraftMutations()
const queue = useDraftEditQueue(() => props.draft.uuid)
const { data: meta } = useCommerceMeta()
const { format } = useMoney()

function money(minor: number): string {
  try {
    return format(minor)
  } catch {
    return '—'
  }
}

const limitBps = computed(() => meta.value?.manual_discount_max_bps ?? 10000)
const turnedOff = computed(() => (limitBps.value <= 0 ? limitLabel(limitBps.value) : null))

function save(input: ManualDiscountInput | null) {
  const uuid = props.draft.uuid
  const fallback = props.draft.draft_revision
  return queue.run(() =>
    update.mutateAsync({
      uuid,
      input: { manual_discount: input, expected_revision: queue.revision(fallback) },
    }),
  )
}
</script>

<template>
  <div class="flex flex-col gap-1" data-test="draft-order-discount">
    <p class="text-sm font-medium">Order discount</p>
    <p class="text-xs text-muted">
      Applied after item discounts and any discount code. Doesn't reduce shipping.
    </p>
    <p v-if="turnedOff" class="text-xs text-muted" data-test="manual-discount-off">
      {{ turnedOff }}
    </p>
    <ManualDiscountEditor
      :discount="draft.manual_discount"
      :exponent="meta?.currency_exponent ?? 2"
      :prices-include-tax="draft.prices_include_tax"
      :limit-bps="limitBps"
      :can-manage="meta?.can_manage === true"
      :money="money"
      add-label="Add order discount"
      :save="save"
    />
  </div>
</template>
