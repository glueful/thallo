<script setup lang="ts">
// Cost plan Task 7 (spec §7): scan items into a walk-in draft. A barcode scanner types the code
// and presses Enter; the box clears at once so the next scan can follow while this one is added,
// and focus comes back here after every outcome. All the sending lives in useDraftEditQueue.
import { nextTick, ref, watch } from 'vue'
import { useDraftEditQueue } from '@/composables/useDraftEditQueue'
import { useMoney } from '@/composables/useMoney'
import type { VariantLookupItem } from '@/queries/commerceDrafts'

const props = defineProps<{
  draftUuid: string
}>()

const queue = useDraftEditQueue(() => props.draftUuid)
const { format } = useMoney()

const code = ref('')
const inputRef = ref<{ inputRef?: HTMLInputElement } | null>(null)

function focusInput(): void {
  void nextTick(() => inputRef.value?.inputRef?.focus())
}

function submit(): void {
  const value = code.value
  code.value = ''
  queue.enqueueScan(value)
}

function pick(variantUuid: string | null): void {
  queue.pick(variantUuid)
  focusInput()
}

function options(item: VariantLookupItem): string {
  return Object.entries(item.option_values)
    .map(([name, value]) => `${name}: ${String(value)}`)
    .join(', ')
}

function money(minor: number): string {
  try {
    return format(minor)
  } catch {
    return '—'
  }
}

const cardRef = ref<{ $el?: HTMLElement } | null>(null)

// Back to the box after each outcome, but only when focus is still with it — or went nowhere
// (a button that disappeared). Someone typing in another field keeps their place.
watch(
  () => queue.settled.value,
  () => {
    if (queue.choice.value) return
    const active = document.activeElement
    const card = cardRef.value?.$el
    if (!active || active === document.body || (card && card.contains(active))) focusInput()
  },
)
</script>

<template>
  <UCard ref="cardRef" data-test="draft-scan-card">
    <div class="flex flex-col gap-3">
      <UFormField label="Scan or enter a barcode or SKU">
        <UInput
          ref="inputRef"
          v-model="code"
          icon="i-lucide-scan-barcode"
          autocomplete="off"
          class="w-full"
          :loading="queue.scansPending.value > 0"
          data-test="draft-scan-input"
          @keydown.enter.prevent="submit"
        />
      </UFormField>

      <p
        v-if="queue.scansPending.value > 0"
        class="text-sm text-muted"
        aria-live="polite"
        data-test="draft-scan-pending"
      >
        Processing {{ queue.scansPending.value }}…
      </p>

      <div
        v-if="queue.choice.value"
        class="rounded-md border border-default p-3 text-sm"
        data-test="draft-scan-choice"
      >
        <p class="mb-2 font-medium">
          {{ queue.choice.value.items.length }} products have the code
          {{ queue.choice.value.code }}. Which one?
        </p>
        <p class="mb-2 text-muted">Other changes to this order wait until you pick.</p>
        <ul class="flex flex-col gap-1">
          <li v-for="item in queue.choice.value.items" :key="item.variant_uuid">
            <UButton
              block
              color="neutral"
              variant="outline"
              class="justify-between"
              data-test="draft-scan-pick"
              @click="pick(item.variant_uuid)"
            >
              <span class="text-left">
                {{ item.product_name }} ({{ item.sku }})
                <span v-if="options(item)" class="text-muted">— {{ options(item) }}</span>
              </span>
              <span>{{ money(item.price) }}</span>
            </UButton>
          </li>
        </ul>
        <UButton
          class="mt-2"
          size="xs"
          color="neutral"
          variant="ghost"
          data-test="draft-scan-skip"
          @click="pick(null)"
        >
          Skip
        </UButton>
      </div>

      <UAlert
        v-for="failure in queue.failed.value"
        :key="failure.id"
        color="error"
        variant="subtle"
        icon="i-lucide-triangle-alert"
        :title="failure.message"
        data-test="draft-scan-failed"
      >
        <template #actions>
          <UButton size="xs" data-test="draft-scan-retry" @click="queue.retry(failure.id)">
            Retry
          </UButton>
          <UButton
            size="xs"
            color="neutral"
            variant="ghost"
            data-test="draft-scan-dismiss-failed"
            @click="queue.dismissFailed(failure.id)"
          >
            Dismiss
          </UButton>
        </template>
      </UAlert>

      <UAlert
        v-for="notice in queue.notices.value"
        :key="notice.id"
        :color="notice.tone === 'error' ? 'error' : 'warning'"
        variant="subtle"
        :title="notice.text"
        close
        data-test="draft-scan-notice"
        @update:open="queue.dismissNotice(notice.id)"
      />
    </div>
  </UCard>
</template>
