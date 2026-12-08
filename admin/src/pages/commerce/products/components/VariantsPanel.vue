<script setup lang="ts">
// Single-page product editor plan, Task C7: `VariantsPanel` stays presentational about stock — it
// no longer holds any query of its own. `PricingStockCard` (the multi-variant / option-axes
// disclosure branch, spec §5.3) owns the ONE `useProductStock()` subscription for the whole
// editor and passes `stockItems`/`stockUnavailable` down as plain props; a direct-mount caller
// (e.g. this file's own narrower specs) that omits both props simply renders every row's stock
// column as "—" (never a fabricated quantity).
//
// `compare_at_price` is now a real field on both the create and edit forms (optional, typed as a
// major-unit amount, blank = omitted from the payload — mirrors how `shipping_class_uuid` already behaves on
// this same edit form: a field the form doesn't manage stays omitted/preserved).
//
// Coordinator: injected optionally (`inject(..., null)`) so every pre-C7 spec that mounts this
// component directly, with no ancestor `ProductRevisionCoordinator`, keeps working unchanged — the
// `await coordinator?.afterMutation()` calls below are then no-ops. Every successful
// create/update/bulk-price/stock-adjust mutation awaits it exactly once (task brief: "every
// successful variant/stock mutation awaits afterMutation() exactly once").
//
// Task C8: the grouped-product "Child products" composition editor that used to live at the
// bottom of this panel (a plain comma-separated-uuid textarea, plus session-only `knownChildren`
// tracking of the setChildren response) has been MOVED to its own `ChildrenCard.vue` — hydrated
// from the real `products.children.index` read, a proper picker, and full C3 conflict-review
// wiring. This panel no longer imports `setChildren` or knows about grouped-product children at
// all.
import { computed, inject, reactive, ref, useTemplateRef, watch } from 'vue'
import * as z from 'zod'
import type { Form, FormSubmitEvent } from '@nuxt/ui'
import {
  useCommerceProductMutations,
  PRODUCT_STATUSES,
  type CommerceProduct,
  type CommerceVariant,
  type StockAdjustReason,
  stockAdjustReasonItems,
  BARCODE_ERROR,
  barcodeError,
  buildStockAdjustPayload,
  stockNoteError,
  buildVariantPayload,
  parseCostInput,
} from '@/queries/commerceCatalog'
import type { VariantStock } from '@/queries/commerceProductSections'
import {
  useMoney,
  minorToMajorInputString,
  parseMajorAmountToMinorUnits,
} from '@/composables/useMoney'
import { useCommerceMeta } from '@/queries/commerceMeta'
import { usePricesIncludeTax } from '@/queries/commerceSettings'
import { priceFieldLabel } from '@/utils/taxRow'
import { toApiError } from '@/api/errors'
import { useNotify } from '@/composables/useNotify'
import { ProductRevisionCoordinatorKey } from '@/composables/useProductRevisionCoordinator'
import VariantHistorySlideover from './VariantHistorySlideover.vue'

const props = withDefaults(
  defineProps<{
    product: CommerceProduct
    canManage: boolean
    stockItems?: VariantStock[]
    stockUnavailable?: boolean
  }>(),
  { stockItems: () => [], stockUnavailable: false },
)

const { success, error: notifyError } = useNotify()
const { format } = useMoney()
const { createVariant, updateVariant, bulkPrice, stockAdjust } = useCommerceProductMutations()
const coordinator = inject(ProductRevisionCoordinatorKey, null)

// ── Major-unit money inputs (condensed-cards pass) ─────────────────────────────────────────────
// Prices are typed the way the storefront shows them ("19.99"), never raw minor units. Hydration
// and parsing both gate on the tenant currency's exponent from /commerce/meta — a fallback
// exponent would silently RESCALE amounts, so until meta resolves parsing reports invalid (the
// gate is unreachable in practice; meta settles alongside the page's own queries).

const { data: moneyMeta } = useCommerceMeta()
const exponent = computed<number | null>(() => moneyMeta.value?.currency_exponent ?? null)
const currencyHelp = computed(() => moneyMeta.value?.currency ?? undefined)
// View costs shows the cost field; Edit costs makes it editable and lets saves carry it.
const canViewCost = computed(() => moneyMeta.value?.can_view_costs === true)
// Stock history (stock history plan, Task 6): View commerce, read from a meta that loaded. Without
// it /commerce/meta itself is a 403, so there is no meta and no History action.
const canViewHistory = computed(() => moneyMeta.value?.can_view === true)
const historyVariant = ref<CommerceVariant | null>(null)
const historyOpen = computed({
  get: () => historyVariant.value !== null,
  set: (open: boolean) => {
    if (!open) historyVariant.value = null
  },
})
const canEditCost = computed(() => props.canManage && moneyMeta.value?.can_edit_costs === true)
const costOptions = computed(() => ({ canEditCost: canEditCost.value, exponent: exponent.value }))
const costRule = z
  .string()
  .refine(
    (v) => !canEditCost.value || parseCostInput(v, exponent.value) !== 'invalid',
    'Enter a valid cost, e.g. 3.00, or leave it empty.',
  )
const barcodeRule = z.string().refine((v) => barcodeError(v) === null, BARCODE_ERROR)
// Tax-inclusive prices: what a price typed here means in this workspace.
const pricesIncludeTax = usePricesIncludeTax()
const priceLabel = computed(() => priceFieldLabel(pricesIncludeTax.value))
const amountPlaceholder = computed(() => {
  const exp = exponent.value
  return exp === null || exp === 0 ? '0' : `0.${'0'.repeat(exp)}`
})

/** Major-unit input string → minor-unit integer, or null when unparseable (or meta unresolved). */
function parseMajor(input: string): number | null {
  const exp = exponent.value
  if (exp === null) return null
  const minor = parseMajorAmountToMinorUnits(input, exp)
  if (minor === null || minor > BigInt(Number.MAX_SAFE_INTEGER)) return null
  return Number(minor)
}

/** Blank input = no compare-at price (`null`/omitted); an unparseable amount is rejected before
 * the mutation ever fires. */
function parseCompareAtOrNull(input: string): number | null | 'invalid' {
  const trimmed = input.trim()
  if (trimmed === '') return null
  const minor = parseMajor(trimmed)
  return minor === null ? 'invalid' : minor
}

function stockFor(variantUuid: string): VariantStock | undefined {
  return props.stockItems.find((s) => s.variant_uuid === variantUuid)
}

/** Never fabricates a quantity: an untracked variant, a variant missing from the read (still
 * loading), or a read-wide integrity failure (`stockUnavailable`) all render "—". */
function stockQuantityDisplay(variantUuid: string): string {
  if (props.stockUnavailable) return '—'
  const row = stockFor(variantUuid)
  if (!row || !row.tracked) return '—'
  return String(row.quantity)
}

const statusItems = PRODUCT_STATUSES.map((s) => ({ label: s, value: s }))

/** `useMoney().format()` throws until `/commerce/meta` resolves — guard every render site so an
 * unsettled meta query never crashes the panel (mirrors ProductForm's `basePriceText`). */
function money(minor: number): string {
  try {
    return format(minor)
  } catch {
    return String(minor)
  }
}

// ── Add variant ──────────────────────────────────────────────────────────────────────────────

const addOpen = ref(false)
const addSchema = z.object({
  sku: z.string().min(1, 'SKU is required.'),
  price: z
    .string()
    .min(1, 'Price is required.')
    .refine((v) => parseMajor(v) !== null, 'Enter a valid amount, e.g. 19.99.'),
  currency: z
    .string()
    .length(3, 'Currency must be a 3-letter code.')
    .transform((v) => v.toUpperCase()),
  status: z.enum(PRODUCT_STATUSES),
  cost: costRule,
  barcode: barcodeRule,
})
type AddSchema = z.output<typeof addSchema>

function blankAddState() {
  return {
    sku: '',
    price: '',
    currency: props.product.variants[0]?.currency ?? 'USD',
    status: 'active' as const,
    compareAtPriceInput: '',
    cost: '',
    barcode: '',
  }
}
const addState = reactive(blankAddState())
const addFormError = ref<string | null>(null)
const addFormRef = useTemplateRef<Form<AddSchema>>('addFormRef')

function openAdd() {
  Object.assign(addState, blankAddState())
  addFormError.value = null
  addOpen.value = true
}

async function submitAdd(event: FormSubmitEvent<AddSchema>) {
  const compareAt = parseCompareAtOrNull(addState.compareAtPriceInput)
  if (compareAt === 'invalid') {
    addFormError.value = 'Original price must be a valid amount (e.g. 19.99), or blank.'
    return
  }
  // Zod's refine above already rejected unparseable amounts — belt-and-braces only.
  const priceMinor = parseMajor(event.data.price)
  if (priceMinor === null) return
  try {
    await createVariant.mutateAsync({
      productUuid: props.product.uuid,
      // A new variant's cost is offered only with Edit costs; blank sends null (unknown).
      input: buildVariantPayload(
        {
          sku: event.data.sku,
          price: priceMinor,
          currency: event.data.currency,
          status: event.data.status,
          ...(compareAt !== null ? { compare_at_price: compareAt } : {}),
          barcode: event.data.barcode,
          ...(canEditCost.value ? { cost: event.data.cost } : {}),
        },
        costOptions.value,
      ),
    })
    await coordinator?.afterMutation()
    success('Variant added', `SKU “${event.data.sku}” was created.`)
    addOpen.value = false
  } catch (e) {
    const err = toApiError(e)
    const fieldErrs = Object.entries(err.fieldErrors).map(([name, message]) => ({ name, message }))
    if (fieldErrs.length > 0) addFormRef.value?.setErrors(fieldErrs)
    // Constraint violations from CatalogService (e.g. "Cannot add variants to a 'grouped'
    // product.") key off `product_uuid` — a field this form doesn't have — so setErrors()
    // alone would silently drop them. Always ALSO surface a plain-text message.
    addFormError.value = Object.values(err.fieldErrors)[0] ?? err.message
    notifyError(err, 'Couldn’t add variant')
  }
}

// ── Edit variant (one at a time) ─────────────────────────────────────────────────────────────

const editingUuid = ref<string | null>(null)
const editSchema = z.object({
  sku: z.string().min(1, 'SKU is required.'),
  price: z
    .string()
    .min(1, 'Price is required.')
    .refine((v) => parseMajor(v) !== null, 'Enter a valid amount, e.g. 19.99.'),
  status: z.enum(PRODUCT_STATUSES),
  cost: costRule,
  barcode: barcodeRule,
})
type EditSchema = z.output<typeof editSchema>
const editState = reactive({
  sku: '',
  price: '',
  status: 'active' as (typeof PRODUCT_STATUSES)[number],
  compareAtPriceInput: '',
  cost: '',
  barcode: '',
})
// The barcode as loaded, so an unchanged one isn't sent back.
const editInitialBarcode = ref<string | null>(null)
const editFormError = ref<string | null>(null)
// No useTemplateRef('editFormRef') here: the edit UForm lives inside the variants `v-for`, so a
// shared template ref name would resolve to an ARRAY of Form instances, not one — setErrors()
// would need index-tracking for no real benefit. The inline `editFormError` banner below already
// renders every field message (including ones like `sku` that map to a real input here).
function startEdit(variant: CommerceVariant) {
  const exp = exponent.value
  editingUuid.value = variant.uuid
  editState.sku = variant.sku
  // `exp === null` (meta unresolved — unreachable in practice) hydrates blank rather than risk a
  // wrong-scale string; the required-price refine then blocks a submit until re-typed.
  editState.price = exp === null ? '' : minorToMajorInputString(variant.price, exp)
  editState.status = (variant.status as (typeof PRODUCT_STATUSES)[number]) || 'active'
  editState.compareAtPriceInput =
    variant.compare_at_price === null || exp === null
      ? ''
      : minorToMajorInputString(variant.compare_at_price, exp)
  editState.cost =
    typeof variant.cost_price === 'number' && exp !== null
      ? minorToMajorInputString(variant.cost_price, exp)
      : ''
  editState.barcode = variant.barcode ?? ''
  editInitialBarcode.value = variant.barcode
  editFormError.value = null
}

function cancelEdit() {
  editingUuid.value = null
}

async function submitEdit(event: FormSubmitEvent<EditSchema>) {
  const uuid = editingUuid.value
  if (!uuid) return
  const compareAt = parseCompareAtOrNull(editState.compareAtPriceInput)
  if (compareAt === 'invalid') {
    editFormError.value = 'Original price must be a valid amount (e.g. 19.99), or blank.'
    return
  }
  // Zod's refine above already rejected unparseable amounts — belt-and-braces only.
  const priceMinor = parseMajor(event.data.price)
  if (priceMinor === null) return
  try {
    await updateVariant.mutateAsync({
      uuid,
      productUuid: props.product.uuid,
      input: buildVariantPayload(
        {
          sku: event.data.sku,
          price: priceMinor,
          status: event.data.status,
          // ALWAYS present on updates: a blank field sends an explicit null, which the backend
          // binds as SQL NULL (clears an existing compare-at/sale price). Omitting the key would
          // leave the old value silently untouched behind a "saved" toast — C7 review Critical.
          compare_at_price: compareAt,
          cost: event.data.cost,
          barcode: event.data.barcode,
          initialBarcode: editInitialBarcode.value,
        },
        costOptions.value,
      ),
    })
    await coordinator?.afterMutation()
    success('Variant saved', `SKU “${event.data.sku}” was updated.`)
    editingUuid.value = null
  } catch (e) {
    const err = toApiError(e)
    editFormError.value = Object.values(err.fieldErrors)[0] ?? err.message
    notifyError(err, 'Couldn’t save variant')
  }
}

// ── Bulk price ───────────────────────────────────────────────────────────────────────────────

const selected = ref<string[]>([])
function isSelected(uuid: string): boolean {
  return selected.value.includes(uuid)
}
function toggleSelect(uuid: string) {
  selected.value = isSelected(uuid)
    ? selected.value.filter((u) => u !== uuid)
    : [...selected.value, uuid]
}

const bulkPriceInput = ref('')
const bulkPriceError = ref<string | null>(null)

async function applyBulkPrice() {
  if (selected.value.length === 0) return
  const price = parseMajor(bulkPriceInput.value)
  if (price === null) {
    bulkPriceError.value = 'Enter a valid amount, e.g. 19.99.'
    return
  }
  bulkPriceError.value = null
  try {
    await bulkPrice.mutateAsync({
      productUuid: props.product.uuid,
      items: selected.value.map((uuid) => ({ uuid, price })),
    })
    await coordinator?.afterMutation()
    success('Prices updated', `${selected.value.length} variant(s) updated.`)
    selected.value = []
    bulkPriceInput.value = ''
  } catch (e) {
    const err = toApiError(e)
    bulkPriceError.value = Object.values(err.fieldErrors)[0] ?? err.message
    notifyError(err, 'Couldn’t apply bulk price')
  }
}

// ── Stock adjust (one at a time) ─────────────────────────────────────────────────────────────

const adjustingUuid = ref<string | null>(null)
const stockDelta = ref<number | null>(null)
const stockReason = ref<StockAdjustReason>('adjustment')
// What each unit received cost — offered only on a `received` adjustment, and only with Edit costs.
const stockUnitCost = ref('')
const showStockUnitCost = computed(() => canEditCost.value && stockReason.value === 'received')
// Why the stock changed, kept with the change in its history (optional, at most 255 characters).
const stockNote = ref('')
const stockFormError = ref<string | null>(null)
// Only the reasons that fit the change's direction; one that stops fitting falls back.
const stockReasonItems = computed(() => stockAdjustReasonItems(stockDelta.value))
watch(stockReasonItems, (items) => {
  if (!items.some((i) => i.value === stockReason.value)) stockReason.value = 'adjustment'
})

function toggleStockAdjust(uuid: string) {
  if (adjustingUuid.value === uuid) {
    adjustingUuid.value = null
    return
  }
  adjustingUuid.value = uuid
  stockDelta.value = null
  stockReason.value = 'adjustment'
  stockUnitCost.value = ''
  stockNote.value = ''
  stockFormError.value = null
}

async function applyStockAdjust() {
  const uuid = adjustingUuid.value
  const delta = stockDelta.value
  if (!uuid || delta === null || !Number.isInteger(delta) || delta === 0) return
  if (
    showStockUnitCost.value &&
    parseCostInput(stockUnitCost.value, exponent.value) === 'invalid'
  ) {
    stockFormError.value = 'Enter a valid unit cost, e.g. 1.20, or leave it empty.'
    return
  }
  const noteError = stockNoteError(stockNote.value)
  if (noteError) {
    stockFormError.value = noteError
    return
  }
  stockFormError.value = null
  try {
    const result = await stockAdjust.mutateAsync({
      variantUuid: uuid,
      productUuid: props.product.uuid,
      input: buildStockAdjustPayload(
        { delta, reason: stockReason.value, unitCost: stockUnitCost.value, note: stockNote.value },
        costOptions.value,
      ),
    })
    await coordinator?.afterMutation()
    success('Stock adjusted', `Quantity is now ${result.quantity}.`)
    adjustingUuid.value = null
  } catch (e) {
    const err = toApiError(e)
    stockFormError.value = Object.values(err.fieldErrors)[0] ?? err.message
    notifyError(err, 'Couldn’t adjust stock')
  }
}
</script>

<template>
  <div class="space-y-8">
    <!-- Variants ------------------------------------------------------------------------- -->
    <section class="space-y-4">
      <div class="flex items-center justify-between">
        <h3 class="text-sm font-medium text-default">Variants</h3>
        <UButton
          v-if="canManage"
          size="xs"
          icon="i-lucide-plus"
          label="Add variant"
          data-test="variant-add"
          @click="openAdd"
        />
      </div>
      <p v-if="canManage" class="text-xs text-muted">
        Variants can only be added to physical or digital products.
      </p>

      <UAlert
        v-if="addFormError"
        color="error"
        variant="subtle"
        icon="i-lucide-triangle-alert"
        data-test="variant-form-error"
        :title="addFormError"
      />

      <UForm
        v-if="addOpen"
        id="variant-add-form"
        ref="addFormRef"
        :schema="addSchema"
        :state="addState"
        class="grid grid-cols-2 gap-3 rounded-md border border-default p-3 sm:grid-cols-4"
        @submit="submitAdd"
      >
        <UFormField label="SKU" name="sku" required>
          <UInput v-model="addState.sku" class="w-full" data-test="variant-sku-input" />
        </UFormField>
        <UFormField :label="priceLabel" name="price" required :help="currencyHelp">
          <UInput
            v-model="addState.price"
            inputmode="decimal"
            :placeholder="amountPlaceholder"
            class="w-full"
            data-test="variant-price-input"
          />
        </UFormField>
        <UFormField label="Currency" name="currency" required>
          <UInput
            v-model="addState.currency"
            class="w-full uppercase"
            data-test="variant-currency-input"
          />
        </UFormField>
        <UFormField label="Status" name="status">
          <USelect
            v-model="addState.status"
            :items="statusItems"
            class="w-full"
            data-test="variant-status-input"
          />
        </UFormField>
        <UFormField
          label="Original price"
          help="Shown crossed out beside the price, marking a sale"
        >
          <UInput
            v-model="addState.compareAtPriceInput"
            inputmode="decimal"
            class="w-full"
            placeholder="Optional"
            data-test="variant-compare-at-input"
          />
        </UFormField>
        <UFormField
          v-if="canEditCost"
          label="Cost"
          name="cost"
          help="What one unit costs you. Leave empty if unknown."
        >
          <UInput
            v-model="addState.cost"
            inputmode="decimal"
            :placeholder="amountPlaceholder"
            class="w-full"
            data-test="variant-cost"
          />
        </UFormField>
        <UFormField label="Barcode" name="barcode">
          <UInput
            v-model="addState.barcode"
            class="w-full"
            placeholder="Optional"
            data-test="variant-barcode"
          />
        </UFormField>
        <div class="col-span-2 flex gap-2 sm:col-span-4">
          <UButton
            type="submit"
            size="xs"
            :loading="createVariant.isLoading.value"
            label="Create"
            data-test="variant-create-submit"
          />
          <UButton
            size="xs"
            color="neutral"
            variant="ghost"
            label="Cancel"
            @click="addOpen = false"
          />
        </div>
      </UForm>

      <UAlert
        v-if="stockUnavailable"
        color="error"
        variant="subtle"
        icon="i-lucide-triangle-alert"
        title="Stock data is unavailable for this product"
        data-test="stock-unavailable"
      />

      <UAlert
        v-if="product.variants.length === 0"
        color="neutral"
        variant="subtle"
        icon="i-lucide-package"
        title="No variants yet"
        data-test="variants-empty"
      />

      <div
        v-for="variant in product.variants"
        :key="variant.uuid"
        data-test="variant-row"
        class="space-y-3 rounded-md border border-default p-3"
      >
        <div class="flex flex-wrap items-center gap-3">
          <UCheckbox
            v-if="canManage"
            :model-value="isSelected(variant.uuid)"
            aria-label="Select variant"
            data-test="variant-select"
            @update:model-value="toggleSelect(variant.uuid)"
          />
          <span class="font-medium text-default">{{ variant.sku }}</span>
          <span data-test="variant-price" class="text-default">{{ money(variant.price) }}</span>
          <span v-if="variant.compare_at_price !== null" class="text-xs text-muted line-through">
            {{ money(variant.compare_at_price) }}
          </span>
          <UBadge color="neutral" variant="subtle" size="sm">{{ variant.status }}</UBadge>
          <span class="text-xs text-muted" data-test="variant-stock-quantity">
            Stock: {{ stockQuantityDisplay(variant.uuid) }}
          </span>

          <UButton
            v-if="canViewHistory"
            size="xs"
            color="neutral"
            variant="ghost"
            icon="i-lucide-history"
            aria-label="Stock history"
            data-test="variant-history"
            class="ml-auto"
            @click="historyVariant = variant"
          />
          <div v-if="canManage" class="flex gap-1" :class="canViewHistory ? '' : 'ml-auto'">
            <UButton
              size="xs"
              color="neutral"
              variant="ghost"
              icon="i-lucide-pencil"
              aria-label="Edit variant"
              data-test="variant-edit"
              @click="startEdit(variant)"
            />
            <UButton
              size="xs"
              color="neutral"
              variant="ghost"
              icon="i-lucide-package"
              aria-label="Adjust stock"
              data-test="stock-adjust"
              @click="toggleStockAdjust(variant.uuid)"
            />
          </div>
        </div>

        <UAlert
          v-if="editingUuid === variant.uuid && editFormError"
          color="error"
          variant="subtle"
          icon="i-lucide-triangle-alert"
          data-test="variant-edit-error"
          :title="editFormError"
        />

        <UForm
          v-if="editingUuid === variant.uuid"
          :id="`variant-edit-form-${variant.uuid}`"
          ref="editFormRef"
          :schema="editSchema"
          :state="editState"
          class="grid grid-cols-2 gap-3 sm:grid-cols-4"
          @submit="submitEdit"
        >
          <UFormField label="SKU" name="sku" required>
            <UInput v-model="editState.sku" class="w-full" data-test="variant-edit-sku-input" />
          </UFormField>
          <UFormField :label="priceLabel" name="price" required :help="currencyHelp">
            <UInput
              v-model="editState.price"
              inputmode="decimal"
              :placeholder="amountPlaceholder"
              class="w-full"
              data-test="variant-edit-price-input"
            />
          </UFormField>
          <UFormField label="Status" name="status">
            <USelect
              v-model="editState.status"
              :items="statusItems"
              class="w-full"
              data-test="variant-edit-status-input"
            />
          </UFormField>
          <UFormField
            label="Original price"
            help="Shown crossed out beside the price, marking a sale"
          >
            <UInput
              v-model="editState.compareAtPriceInput"
              inputmode="decimal"
              class="w-full"
              placeholder="Optional"
              data-test="variant-edit-compare-at-input"
            />
          </UFormField>
          <UFormField
            v-if="canViewCost"
            label="Cost"
            name="cost"
            help="What one unit costs you. Leave empty if unknown."
          >
            <UInput
              v-model="editState.cost"
              inputmode="decimal"
              :placeholder="amountPlaceholder"
              class="w-full"
              :disabled="!canEditCost"
              data-test="variant-cost"
            />
          </UFormField>
          <UFormField label="Barcode" name="barcode">
            <UInput
              v-model="editState.barcode"
              class="w-full"
              placeholder="Optional"
              data-test="variant-barcode"
            />
          </UFormField>
          <div class="col-span-2 flex items-end gap-2 sm:col-span-4">
            <UButton
              type="submit"
              size="xs"
              :loading="updateVariant.isLoading.value"
              label="Save"
              data-test="variant-save"
            />
            <UButton size="xs" color="neutral" variant="ghost" label="Cancel" @click="cancelEdit" />
          </div>
        </UForm>

        <UAlert
          v-if="adjustingUuid === variant.uuid && stockFormError"
          color="error"
          variant="subtle"
          icon="i-lucide-triangle-alert"
          data-test="stock-adjust-error"
          :title="stockFormError"
        />

        <div v-if="adjustingUuid === variant.uuid" class="grid grid-cols-2 gap-3 sm:grid-cols-4">
          <UFormField label="Delta" help="Positive to add, negative to remove">
            <UInput
              v-model.number="stockDelta"
              type="number"
              class="w-full"
              data-test="stock-adjust-delta"
            />
          </UFormField>
          <UFormField label="Reason">
            <USelect
              v-model="stockReason"
              :items="stockReasonItems"
              class="w-full"
              data-test="stock-adjust-reason"
            />
          </UFormField>
          <UFormField
            v-if="showStockUnitCost"
            label="Unit cost"
            help="What each unit received cost you. Leave empty if unknown."
          >
            <UInput
              v-model="stockUnitCost"
              inputmode="decimal"
              :placeholder="amountPlaceholder"
              class="w-full"
              data-test="stock-adjust-unit-cost"
            />
          </UFormField>
          <UFormField
            label="Note"
            help="Optional. Kept with this change in its history."
            class="col-span-2 sm:col-span-4"
          >
            <UTextarea
              v-model="stockNote"
              :rows="2"
              autoresize
              class="w-full"
              data-test="stock-adjust-note"
            />
          </UFormField>
          <div class="col-span-2 flex items-end gap-2 sm:col-span-2">
            <UButton
              size="xs"
              :loading="stockAdjust.isLoading.value"
              label="Apply"
              data-test="stock-adjust-apply"
              @click="applyStockAdjust"
            />
            <UButton
              size="xs"
              color="neutral"
              variant="ghost"
              label="Cancel"
              @click="adjustingUuid = null"
            />
          </div>
        </div>
      </div>

      <!-- Bulk price ---------------------------------------------------------------------- -->
      <div
        v-if="canManage && selected.length > 0"
        data-test="bulk-price-bar"
        class="flex flex-wrap items-center gap-3 rounded-md border border-default bg-elevated/50 p-3"
      >
        <span class="text-sm text-muted">{{ selected.length }} selected</span>
        <UInput
          v-model="bulkPriceInput"
          inputmode="decimal"
          placeholder="New price"
          data-test="bulk-price-input"
        />
        <UButton
          size="xs"
          :loading="bulkPrice.isLoading.value"
          label="Apply price"
          data-test="bulk-price-apply"
          @click="applyBulkPrice"
        />
        <UButton
          size="xs"
          color="neutral"
          variant="ghost"
          label="Clear selection"
          @click="selected = []"
        />
        <UAlert
          v-if="bulkPriceError"
          color="error"
          variant="subtle"
          icon="i-lucide-triangle-alert"
          data-test="bulk-price-error"
          :title="bulkPriceError"
          class="w-full"
        />
      </div>
    </section>
    <VariantHistorySlideover
      v-if="historyVariant"
      v-model:open="historyOpen"
      :variant-uuid="historyVariant.uuid"
      :title="`${product.name} · ${historyVariant.sku}`"
    />
  </div>
</template>
