<script setup lang="ts">
// What caused a stock movement, as a link where one is allowed (stock history design, References).
// Sales and releases record their ORDER; a refund restock records its REFUND, so the order is
// looked up through the refund endpoint on request and never built from the refund's uuid. A
// refund the user may not read stays plain "Refund"; a failed lookup says so and offers a retry.
// Once the lookup finds the order, the same click opens it (the link stays for later visits).
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import {
  movementReference,
  resolveRefundOrder,
  type ReferenceResolution,
  type StockMovement,
} from '@/queries/commerceStock'

const props = defineProps<{ movement: StockMovement }>()
const router = useRouter()

const reference = computed(() => movementReference(props.movement))
const resolution = ref<ReferenceResolution | null>(null)
const resolving = ref(false)

async function run(lookup: () => Promise<ReferenceResolution>): Promise<void> {
  resolving.value = true
  try {
    resolution.value = await lookup()
    if (resolution.value.state === 'order') {
      void router.push(`/commerce/orders/${resolution.value.orderUuid}`)
    }
  } finally {
    resolving.value = false
  }
}

function resolve(): void {
  const ref = reference.value
  if (ref.kind !== 'refund') return
  void run(() => resolveRefundOrder(ref.refundUuid))
}

function retry(): void {
  const current = resolution.value
  if (current?.state === 'failed') void run(current.retry)
}
</script>

<template>
  <RouterLink
    v-if="reference.kind === 'order'"
    :to="`/commerce/orders/${reference.orderUuid}`"
    class="text-primary hover:underline"
  >
    Order
  </RouterLink>
  <template v-else-if="reference.kind === 'refund'">
    <RouterLink
      v-if="resolution?.state === 'order'"
      :to="`/commerce/orders/${resolution.orderUuid}`"
      class="text-primary hover:underline"
    >
      Refund
    </RouterLink>
    <span v-else-if="resolution?.state === 'denied'">Refund</span>
    <span v-else-if="resolution?.state === 'failed'" class="inline-flex items-center gap-1">
      <span class="text-error">Couldn’t load this refund.</span>
      <UButton
        size="xs"
        variant="link"
        label="Retry"
        :loading="resolving"
        data-test="stock-reference-retry"
        @click="retry"
      />
    </span>
    <UButton
      v-else
      size="xs"
      variant="link"
      color="primary"
      class="p-0"
      label="Refund"
      :loading="resolving"
      data-test="stock-reference-refund"
      @click="resolve"
    />
  </template>
</template>
