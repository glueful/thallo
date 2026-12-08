<script setup lang="ts">
// Task 13c (admin-commerce-area plan, slice 3): issue an order refund. Visibility of the trigger
// that opens this slideover is gated by BOTH `canManage` and `canRefundOrder(order.status)` at the
// call site (OrderActions.vue) — this component only builds and submits the request once opened.
//
// The amount field is entered in MAJOR units (e.g. "12.34") but every byte sent over the wire is
// an EXACT minor-unit integer: `parseMajorAmountToMinorUnits()` parses the typed decimal string
// with plain BigInt/regex string math — never `Number()`, never float division — and rejects
// anything with more fractional digits than the currency's own exponent allows. The refundable
// "ceiling" shown here (`order.grand_total - order.refunded_total`) is UX guidance ONLY — it can't
// see a gateway refund's own PENDING sum, which only the server does (RefundService::validate()'s
// `remaining` calculation) — so the server's own 422/409 stays authoritative and is surfaced
// verbatim on rejection, never replaced by a generic message.
//
// Refund by line (cost plan Task 8, spec §9): an order with lines refunds line by line. Each line
// takes what came back (0 to what's left to return), an amount, and its own Restock (only with
// something returned); money not assigned to lines is shipping, at most what's left of it. The
// amount is never pre-filled: admin order lines don't carry the charged amount (tax included), so
// a share would be an estimate. An order with no lines keeps the single Amount field.
import { computed, ref, watch } from 'vue'
import {
  buildRefundLines,
  remainingShipping,
  returnableByLine,
  useCommerceOrderMutations,
  useOrderRefunds,
  type CommerceOrder,
  type RefundLineForm,
} from '@/queries/commerceOrders'
import { useCommerceMeta } from '@/queries/commerceMeta'
import { useMoney, parseMajorAmountToMinorUnits } from '@/composables/useMoney'
import type { CommerceRefundLine } from '@/queries/commerceOrders'
import { toApiError } from '@/api/errors'
import { useNotify } from '@/composables/useNotify'

const props = defineProps<{
  order: CommerceOrder
  open: boolean
}>()
const emit = defineEmits<{ 'update:open': [value: boolean] }>()

const { success } = useNotify()
const { refund } = useCommerceOrderMutations()
const { data: refunds } = useOrderRefunds(() => props.order.uuid)
const { data: meta } = useCommerceMeta()
const { format } = useMoney()

const exponent = computed(() => meta.value?.currency_exponent ?? 2)
/** "0.00" for cents, "0" for a currency without minor units, "0.000" for three decimals. */
const amountPlaceholder = computed(() =>
  exponent.value > 0 ? `0.${'0'.repeat(exponent.value)}` : '0',
)
// UX guidance only (see module docblock) — the server remains authoritative on the real ceiling.
const ceilingMinor = computed(() =>
  Math.max(0, props.order.grand_total - props.order.refunded_total),
)

// useMoney().format() throws until /commerce/meta resolves — guard so an unsettled meta query
// never crashes the render (mirrors OrderDetail's identical `money()` helper).
function money(minor: number): string {
  try {
    return format(minor)
  } catch {
    return '—'
  }
}

const amountInput = ref('')
const reason = ref('')
const amountFieldError = ref<string | null>(null)

const byLine = computed(() => props.order.lines.length > 0)
const lineRows = ref<RefundLineForm[]>([])
const shippingInput = ref('')
const shippingLeft = computed(() => remainingShipping(props.order, refunds.value ?? []))

function buildRows(): RefundLineForm[] {
  const left = returnableByLine(props.order, refunds.value ?? [])
  return props.order.lines.map((line) => ({
    order_line_uuid: line.uuid,
    label: line.product_name,
    returnable: left[line.uuid] ?? 0,
    quantity: '',
    amount: '',
    restock: false,
  }))
}

/** Whole units typed for a row (0 for anything else), to enable its Restock. */
/** Matched by uuid: the rows were built when the form opened, the order may have reloaded since. */
function lineTotalOf(row: RefundLineForm): number | null {
  return props.order.lines.find((l) => l.uuid === row.order_line_uuid)?.line_total ?? null
}

function returnedOf(row: RefundLineForm): number {
  return /^\d+$/.test(row.quantity.trim()) ? Number(row.quantity.trim()) : 0
}

// What's left to return depends on earlier refunds, which may load after the slideover opens.
watch(
  () => refunds.value,
  () => {
    const left = returnableByLine(props.order, refunds.value ?? [])
    for (const row of lineRows.value) row.returnable = left[row.order_line_uuid] ?? 0
  },
)

/** The typed shipping amount in minor units, or null when it isn't a valid amount. */
function shippingMinor(): number | null {
  const typed = shippingInput.value.trim()
  if (typed === '') return 0
  const parsed = parseMajorAmountToMinorUnits(typed, exponent.value)
  return parsed === null || parsed < 0n ? null : Number(parsed)
}

const lineTotal = computed(() => {
  const built = buildRefundLines(lineRows.value, exponent.value)
  const shipping = shippingMinor()
  return 'error' in built || shipping === null ? null : built.total + shipping
})
const submitError = ref<string | null>(null)
// Regenerated every time the slideover opens: retries WITHIN one open session (e.g. after a
// server rejection) safely replay against the same key, while reopening the slideover always
// starts a genuinely new logical request (see createRefund()'s docblock in commerceOrders.ts).
const idempotencyKey = ref('')

function resetForm() {
  amountInput.value = ''
  reason.value = ''
  amountFieldError.value = null
  lineRows.value = buildRows()
  shippingInput.value = ''
  submitError.value = null
  idempotencyKey.value = crypto.randomUUID()
}

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) resetForm()
  },
)

/**
 * Parses and validates the typed amount against the exact minor-unit discipline (task-13c brief):
 * rejects blank/non-numeric input, more fractional digits than the currency exponent allows,
 * amounts under 1 minor unit, and amounts over the client-computed ceiling. Returns the parsed
 * `BigInt` on success, or `null` after setting `amountFieldError` for inline display.
 */
function validateAmount(): bigint | null {
  const trimmed = amountInput.value.trim()
  if (trimmed === '') {
    amountFieldError.value = 'Enter an amount.'
    return null
  }

  const minor = parseMajorAmountToMinorUnits(trimmed, exponent.value)
  if (minor === null) {
    amountFieldError.value =
      exponent.value === 0
        ? 'Enter a whole-number amount.'
        : `Enter a valid amount (up to ${exponent.value} decimal place${exponent.value === 1 ? '' : 's'}).`
    return null
  }
  if (minor < 1n) {
    amountFieldError.value = 'Amount must be at least the smallest currency unit.'
    return null
  }
  if (minor > BigInt(ceilingMinor.value)) {
    amountFieldError.value = `Amount exceeds the refundable balance of ${money(ceilingMinor.value)}.`
    return null
  }

  amountFieldError.value = null
  return minor
}

/** The line-by-line request, or null after setting `amountFieldError`. */
function validateLines(): { amount: number; lines: CommerceRefundLine[] } | null {
  const built = buildRefundLines(lineRows.value, exponent.value)
  if ('error' in built) {
    amountFieldError.value = built.error
    return null
  }
  const shipping = shippingMinor()
  if (shipping === null) {
    amountFieldError.value = 'Enter a valid shipping amount.'
    return null
  }
  if (shipping > shippingLeft.value) {
    amountFieldError.value = `Shipping refund can be at most ${money(shippingLeft.value)}.`
    return null
  }
  const amount = built.total + shipping
  if (amount < 1 && built.lines.length === 0) {
    amountFieldError.value = 'Enter what came back or an amount to refund.'
    return null
  }
  if (amount < 1) {
    // Commerce refuses a refund of nothing; a return refunded elsewhere still needs some money
    // on this refund (another line, or shipping).
    amountFieldError.value = 'Enter an amount to refund. A refund must return some money.'
    return null
  }
  if (amount > ceilingMinor.value) {
    amountFieldError.value = `Amount exceeds the refundable balance of ${money(ceilingMinor.value)}.`
    return null
  }
  amountFieldError.value = null
  // Shipping only: still name a line (nothing returned, no money on it). Commerce treats an
  // empty `lines` as an unassigned refund — it would hide margin in reports and skip its own
  // shipping bound — so the request always names one when the order has lines (spec §9).
  const first = lineRows.value[0]
  if (built.lines.length === 0 && first) {
    return { amount, lines: [{ order_line_uuid: first.order_line_uuid, quantity: 0, amount: 0 }] }
  }
  return { amount, lines: built.lines }
}

async function submit() {
  submitError.value = null
  let amountMinor: number
  let lines: CommerceRefundLine[] | undefined
  if (byLine.value) {
    const request = validateLines()
    if (request === null) return
    amountMinor = request.amount
    lines = request.lines
  } else {
    const minor = validateAmount()
    if (minor === null) return
    // Bounded by ceilingMinor (already a safe-integer `number`, same as every other order total
    // in this codebase) — this Number() conversion is lossless.
    amountMinor = Number(minor)
  }

  try {
    await refund.mutateAsync({
      uuid: props.order.uuid,
      input: {
        amount: amountMinor,
        reason: reason.value.trim() === '' ? null : reason.value.trim(),
        // Restock is per line (glueful/commerce 1.21); the top-level flag stays false.
        restock: false,
        ...(lines === undefined ? {} : { lines }),
      },
      idempotencyKey: idempotencyKey.value,
    })
    success(
      'Refund recorded',
      `Refunded ${money(amountMinor)} on order ${props.order.order_number}.`,
    )
    emit('update:open', false)
  } catch (e) {
    // Response::validation() puts the SPECIFIC reason under error.details (-> fieldErrors.refund /
    // .lines), while body.message stays the generic "Validation failed"; a 409/503 carries no
    // details, so err.message IS already the specific server message there (see errors.ts's
    // fieldErrorsFromDetails()/toApiError() docblocks). Either way the server's exact wording
    // surfaces verbatim — never replaced by a client-authored guess.
    const err = toApiError(e)
    const lineError = Object.entries(err.fieldErrors).find(([key]) => key.startsWith('lines.'))
    submitError.value =
      err.fieldErrors.refund ?? err.fieldErrors.lines ?? lineError?.[1] ?? err.message
  }
}
</script>

<template>
  <USlideover
    :open="open"
    title="Issue refund"
    :ui="{ content: 'sm:max-w-lg' }"
    @update:open="(v: boolean) => emit('update:open', v)"
  >
    <template #body>
      <form id="refund-form" class="space-y-4" @submit.prevent="submit">
        <p class="text-sm text-muted" data-test="refund-ceiling">
          Refundable balance:
          <span class="font-medium text-default">{{ money(ceilingMinor) }}</span>
        </p>

        <template v-if="byLine">
          <div class="space-y-3" data-test="refund-lines">
            <div
              v-for="row in lineRows"
              :key="row.order_line_uuid"
              class="space-y-2 rounded-md border border-default p-3"
              :data-test="`refund-line-${row.order_line_uuid}`"
            >
              <div class="flex items-baseline justify-between gap-2 text-sm">
                <span class="font-medium text-highlighted">{{ row.label }}</span>
                <span v-if="lineTotalOf(row) !== null" class="text-xs text-muted">
                  Line total {{ money(lineTotalOf(row)!) }}
                </span>
              </div>
              <div class="flex flex-wrap items-end gap-3">
                <UFormField label="Returned" :help="`${row.returnable} left to return`">
                  <UInput
                    v-model="row.quantity"
                    inputmode="numeric"
                    placeholder="0"
                    class="w-20"
                    data-test="refund-line-quantity"
                  />
                </UFormField>
                <UFormField label="Amount">
                  <UInput
                    v-model="row.amount"
                    :placeholder="amountPlaceholder"
                    class="w-28"
                    data-test="refund-line-amount"
                  />
                </UFormField>
                <UCheckbox
                  v-model="row.restock"
                  label="Restock"
                  class="pb-2"
                  :disabled="returnedOf(row) === 0"
                  data-test="refund-line-restock"
                />
              </div>
            </div>
          </div>

          <UFormField label="Shipping" name="shipping" :help="`Up to ${money(shippingLeft)}`">
            <UInput
              v-model="shippingInput"
              :placeholder="amountPlaceholder"
              class="w-28"
              data-test="refund-shipping-input"
            />
          </UFormField>

          <p class="text-sm" data-test="refund-total">
            Total refund:
            <span class="font-medium text-highlighted">{{
              lineTotal === null ? '—' : money(lineTotal)
            }}</span>
          </p>
          <p v-if="amountFieldError" class="text-sm text-error" data-test="refund-lines-error">
            {{ amountFieldError }}
          </p>
        </template>

        <UFormField
          v-else
          label="Amount"
          name="amount"
          required
          :error="amountFieldError ?? undefined"
        >
          <UInput
            v-model="amountInput"
            :placeholder="amountPlaceholder"
            class="w-full"
            data-test="refund-amount-input"
          />
        </UFormField>

        <UFormField label="Reason" name="reason" help="Optional, up to 1000 characters.">
          <UTextarea v-model="reason" class="w-full" :rows="3" data-test="refund-reason-input" />
        </UFormField>

        <UAlert
          v-if="submitError"
          color="error"
          variant="subtle"
          icon="i-lucide-triangle-alert"
          :title="submitError"
          data-test="refund-error"
        />
      </form>
    </template>

    <template #footer>
      <div class="flex w-full items-center justify-between">
        <UButton
          color="neutral"
          variant="ghost"
          label="Cancel"
          data-test="refund-dismiss"
          @click="emit('update:open', false)"
        />
        <UButton
          type="submit"
          form="refund-form"
          color="error"
          data-test="refund-submit"
          :loading="refund.isLoading.value"
          label="Issue refund"
        />
      </div>
    </template>
  </USlideover>
</template>
