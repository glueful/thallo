<script setup lang="ts">
// One manual discount — a line's or the order's (manual draft discounts design §4). Shows the
// recorded discount with Edit/Remove, or an Add action; the open editor sends Commerce's exact
// input through `save`. A refusal stays in the editor with what was typed: sub-field refusals
// under their fields, the store limit's refusal as Commerce wrote it plus what to do, and a draft
// changed elsewhere reloads (the edit queue does that) and keeps the editor open to save again.
import { computed, ref } from 'vue'
import { useQueryCache } from '@pinia/colada'
import { apiErrorDetails, toApiError } from '@/api/errors'
import { minorToMajorInputString } from '@/composables/useMoney'
import { qk } from '@/queries/keys'
import {
  describeManualDiscount,
  limitLabel,
  percentFromBps,
  REASON_MAX,
  toManualDiscountInput,
  type ManualDiscount,
  type ManualDiscountInput,
  type ManualDiscountType,
} from '@/queries/manualDiscounts'

const props = defineProps<{
  discount: ManualDiscount | null
  exponent: number
  pricesIncludeTax: boolean
  /** The store limit in basis points; 0 turns new discounts off (Remove stays). */
  limitBps: number
  canManage: boolean
  money: (minor: number) => string
  addLabel?: string
  save: (input: ManualDiscountInput | null) => Promise<unknown>
}>()

const REASON_COUNTER_FROM = 230
const STALE =
  'This order changed while you were editing. It has been reloaded — check it and save again.'
const OVER_LIMIT =
  'Discounts on this order would total more than the limit. Reduce or remove a discount first.'

const cache = useQueryCache()
const open = ref(false)
const busy = ref(false)
const type = ref<ManualDiscountType>('percentage')
const value = ref('')
const reason = ref('')
const fieldErrors = ref<{ value?: string; reason?: string }>({})
const error = ref<string[]>([])

const enabled = computed(() => props.limitBps > 0)
const limit = computed(() => (enabled.value ? limitLabel(props.limitBps) : null))
const amountLabel = computed(() =>
  props.pricesIncludeTax ? 'Amount off (incl. tax)' : 'Amount off',
)
const reasonLength = computed(() => [...reason.value].length)

function clearErrors() {
  fieldErrors.value = {}
  error.value = []
}

function start() {
  const d = props.discount
  type.value = d?.type ?? 'percentage'
  value.value = d
    ? d.type === 'percentage'
      ? percentFromBps(d.value)
      : minorToMajorInputString(d.value, props.exponent)
    : ''
  reason.value = d?.reason ?? ''
  clearErrors()
  open.value = true
}

function cancel() {
  open.value = false
  clearErrors()
}

function showError(e: unknown) {
  const status = (e as { status?: unknown } | null)?.status
  if (status === 409 && apiErrorDetails(e)?.conflict === 'stale_revision') {
    error.value = [STALE]
    return
  }
  const api = toApiError(e)
  const fields = api.fieldErrors
  const next: { value?: string; reason?: string } = {}
  if (fields['manual_discount.value']) next.value = fields['manual_discount.value']
  if (fields['manual_discount.reason']) next.reason = fields['manual_discount.reason']
  const typeError = fields['manual_discount.type']
  fieldErrors.value = next
  if (fields.manual_discount) {
    error.value = [fields.manual_discount, OVER_LIMIT]
    // The limit may have changed since the page loaded: show the one Commerce enforces.
    void cache.invalidateQueries({ key: qk.commerceMeta() })
  } else if (typeError) {
    error.value = [typeError]
  } else if (!next.value && !next.reason) {
    error.value = [api.message]
  }
}

async function submit(input: ManualDiscountInput | null): Promise<boolean> {
  busy.value = true
  clearErrors()
  try {
    await props.save(input)
    return true
  } catch (e) {
    showError(e)
    return false
  } finally {
    busy.value = false
  }
}

async function saveForm() {
  const result = toManualDiscountInput(
    { type: type.value, value: value.value, reason: reason.value },
    props.exponent,
  )
  if ('error' in result) {
    clearErrors()
    fieldErrors.value = { [result.error.field]: result.error.message }
    return
  }
  if (await submit(result.input)) open.value = false
}

async function remove() {
  if (await submit(null)) open.value = false
}
</script>

<template>
  <div class="flex flex-col gap-2" data-test="manual-discount">
    <div v-if="!open" class="flex flex-wrap items-center gap-2 text-sm">
      <span v-if="discount" class="text-default" data-test="manual-discount-summary">
        {{ describeManualDiscount(discount, money) }} — {{ discount.reason }}
      </span>
      <template v-if="canManage">
        <UButton
          v-if="!discount && enabled"
          size="xs"
          variant="ghost"
          icon="i-lucide-tag"
          data-test="manual-discount-add"
          @click="start"
        >
          {{ addLabel ?? 'Discount' }}
        </UButton>
        <UButton
          v-if="discount && enabled"
          size="xs"
          variant="ghost"
          data-test="manual-discount-edit"
          @click="start"
        >
          Edit
        </UButton>
        <UButton
          v-if="discount"
          size="xs"
          color="error"
          variant="ghost"
          :loading="busy"
          data-test="manual-discount-remove"
          @click="remove"
        >
          Remove discount
        </UButton>
      </template>
    </div>

    <form
      v-else
      class="flex flex-col gap-2 rounded-md border border-default p-3"
      data-test="manual-discount-form"
      @submit.prevent="saveForm"
    >
      <div class="flex gap-1" role="group" aria-label="Discount type">
        <UButton
          size="xs"
          :variant="type === 'amount' ? 'solid' : 'outline'"
          :aria-pressed="type === 'amount'"
          data-test="manual-discount-type-amount"
          @click="type = 'amount'"
        >
          {{ amountLabel }}
        </UButton>
        <UButton
          size="xs"
          :variant="type === 'percentage' ? 'solid' : 'outline'"
          :aria-pressed="type === 'percentage'"
          data-test="manual-discount-type-percentage"
          @click="type = 'percentage'"
        >
          Percent off
        </UButton>
      </div>

      <div data-test="manual-discount-value-field">
        <UFormField
          :label="type === 'amount' ? amountLabel : 'Percent off'"
          :error="fieldErrors.value"
        >
          <UInput v-model="value" inputmode="decimal" data-test="manual-discount-value">
            <template v-if="type === 'percentage'" #trailing>%</template>
          </UInput>
        </UFormField>
      </div>

      <div data-test="manual-discount-reason-field">
        <UFormField label="Reason" :error="fieldErrors.reason">
          <UInput v-model="reason" data-test="manual-discount-reason" />
          <template v-if="reasonLength >= REASON_COUNTER_FROM" #hint>
            <span data-test="manual-discount-reason-count"
              >{{ reasonLength }}/{{ REASON_MAX }}</span
            >
          </template>
        </UFormField>
      </div>

      <p v-if="limit" class="text-xs text-muted" data-test="manual-discount-limit">{{ limit }}</p>

      <UAlert v-if="error.length" color="error" variant="subtle" data-test="manual-discount-error">
        <template #description>
          <p v-for="line in error" :key="line">{{ line }}</p>
        </template>
      </UAlert>

      <div class="flex gap-2">
        <UButton type="submit" size="xs" :loading="busy" data-test="manual-discount-save">
          Save discount
        </UButton>
        <UButton
          size="xs"
          color="neutral"
          variant="ghost"
          data-test="manual-discount-cancel"
          @click="cancel"
        >
          Cancel
        </UButton>
      </div>
    </form>

    <!-- A failed Remove happens with the editor closed: say why there too. -->
    <UAlert
      v-if="!open && error.length"
      color="error"
      variant="subtle"
      data-test="manual-discount-error"
    >
      <template #description>
        <p v-for="line in error" :key="line">{{ line }}</p>
      </template>
    </UAlert>
  </div>
</template>
