<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  useBlockTypes,
  useBlockTypeMutations,
  useBlockTypeMigrations,
  useBlockTypeStyleOptions,
} from '@/queries/blockTypes'
import { ApiError } from '@/api/errors'
import { validateContentTypeFields, type ContentTypeField } from '@/queries/contentTypes'
import { useNotify } from '@/composables/useNotify'
import BlockTypeLifecycle from './components/BlockTypeLifecycle.vue'
import BlockTypeStyleSettings from './components/BlockTypeStyleSettings.vue'
import { useUnsavedForm } from '@/composables/useUnsaved'

definePage({ meta: { requiresAuth: true } })

const route = useRoute()
const router = useRouter()
const { success, error: notifyError } = useNotify()
const slug = computed(() => String(route.params.slug))

const { data: blockTypes, status } = useBlockTypes()
const blockType = computed(() => (blockTypes.value ?? []).find((t) => t.slug === slug.value))

const { update, setActive } = useBlockTypeMutations()

// While a migration is ACTIVE (running or failed), the schema is owned by the
// migration: block the editor's save (block-migrations spec §7).
const { data: migrations } = useBlockTypeMigrations(() => slug.value)
const migrationActive = computed(() =>
  (migrations.value ?? []).some((m) => m.status === 'running' || m.status === 'failed'),
)

const label = ref('')
const icon = ref('')
const category = ref('')
const description = ref('')
const fields = ref<ContentTypeField[]>([])

// Style settings: the groups this block offers in the designer. `savedGroups` is what the server
// holds; the choice is SENT only when it differs, because an absent key is how a save says "leave
// the declaration alone" — and a code-declared type's is never the admin's to send.
const { data: styleOptions } = useBlockTypeStyleOptions()
const codeDeclared = computed(() => (styleOptions.value?.codeDeclared ?? []).includes(slug.value))
const styleGroups = ref<string[]>([])
const savedGroups = ref<string[]>([])
const styleError = ref<string | null>(null)
const styleChanged = computed(
  () =>
    !codeDeclared.value && JSON.stringify(styleGroups.value) !== JSON.stringify(savedGroups.value),
)

const edits = useUnsavedForm(
  () => blockType.value?.label ?? slug.value,
  () => [
    label.value,
    icon.value,
    category.value,
    description.value,
    fields.value,
    styleGroups.value,
  ],
)

// Hydrate ONCE per load (background refetches must not clobber in-progress edits).
let hydrated = false
watch(
  blockType,
  (t) => {
    if (hydrated || !t) return
    label.value = t.label
    icon.value = t.icon ?? ''
    category.value = t.category ?? ''
    description.value = t.description ?? ''
    fields.value = t.schema.map((f) => ({ ...f }))
    styleGroups.value = [...(t.style_capabilities ?? [])]
    savedGroups.value = [...styleGroups.value]
    hydrated = true
    edits.kept()
  },
  { immediate: true },
)

async function onSave() {
  const fieldError = validateContentTypeFields(fields.value)
  if (fieldError !== null) {
    notifyError(new Error(fieldError), 'Check the fields')
    return
  }
  styleError.value = null
  const edited = edits.now()
  const sent = styleChanged.value ? [...styleGroups.value] : null
  try {
    await update.mutateAsync({
      slug: slug.value,
      label: label.value.trim(),
      icon: icon.value.trim() || null,
      category: category.value.trim() || null,
      description: description.value.trim() || null,
      schema: fields.value.map((f) => ({ ...f, name: f.name.trim() })),
      ...(sent === null ? {} : { style_capabilities: sent }),
    })
    edits.kept(edited)
    if (sent !== null) savedGroups.value = sent
    success('Block type updated', 'Future saves validate against the new schema.')
  } catch (e) {
    // A refused declaration is explained on the card, beside the choice it refuses.
    if (e instanceof ApiError && e.fieldErrors.style_capabilities) {
      styleError.value = e.fieldErrors.style_capabilities
    }
    notifyError(e, 'Couldn’t update block type')
  }
}

async function onToggleActive() {
  const target = !(blockType.value?.active ?? true)
  try {
    await setActive.mutateAsync({ slug: slug.value, active: target })
    success(target ? 'Block type activated' : 'Block type deactivated')
    if (!target) await router.push('/settings/block-types')
  } catch (e) {
    notifyError(e, 'Couldn’t update the block type')
  }
}
</script>

<template>
  <UDashboardPanel id="block-type-edit">
    <template #header>
      <UDashboardNavbar :title="blockType ? blockType.label : 'Block type'">
        <template #leading>
          <UButton
            variant="ghost"
            color="neutral"
            icon="i-lucide-arrow-left"
            to="/settings/block-types"
            aria-label="Back to block types"
          />
        </template>
        <template #right>
          <UButton
            v-if="blockType"
            variant="ghost"
            :color="blockType.active ? 'warning' : 'success'"
            :loading="setActive.isLoading.value"
            data-test="block-type-toggle-active"
            @click="onToggleActive"
          >
            {{ blockType.active ? 'Deactivate' : 'Activate' }}
          </UButton>
          <UButton
            :loading="update.isLoading.value"
            :disabled="!blockType || migrationActive"
            data-test="block-type-save"
            @click="onSave"
          >
            Save
          </UButton>
        </template>
      </UDashboardNavbar>
    </template>

    <template #body>
      <div class="mx-auto w-full max-w-6xl pb-5">
        <div v-if="status === 'pending'" class="space-y-2">
          <USkeleton v-for="n in 4" :key="n" class="h-12" />
        </div>
        <UEmpty
          v-else-if="!blockTypes"
          icon="i-lucide-triangle-alert"
          title="Couldn’t load block type"
          description="It could not be loaded. Open the page again."
        />
        <UEmpty
          v-else-if="!blockType"
          icon="i-lucide-blocks"
          title="Unknown block type"
          :description="`No block type has the slug “${slug}”.`"
        />

        <!-- Details = slim sticky left rail; Fields + lifecycle = the wide working column. -->
        <div v-else class="grid gap-6 lg:grid-cols-3">
          <div class="space-y-6 lg:sticky lg:top-6 lg:self-start">
            <UCard>
              <template #header>
                <div class="flex items-center gap-2">
                  <h2 class="flex-1 font-semibold text-default">Details</h2>
                  <UBadge v-if="!blockType.active" size="xs" color="warning" variant="subtle">
                    inactive
                  </UBadge>
                </div>
              </template>

              <div class="space-y-4">
                <div
                  v-if="blockType.theme"
                  class="space-y-1 text-sm text-muted"
                  data-test="block-type-theme"
                >
                  <p>
                    From the theme “{{ blockType.theme.label }}”<template
                      v-if="blockType.theme.changed_here"
                      >&ensp;·&ensp;<span class="text-default">Changed here</span></template
                    >
                  </p>
                  <p v-if="blockType.offered === false">
                    The current theme cannot show this block, so Add block leaves it out. Blocks
                    already on your pages still open.
                  </p>
                </div>
                <UFormField
                  label="Slug"
                  description="Immutable — it names the blocks/{slug}.twig template"
                >
                  <UInput :model-value="blockType.slug" disabled class="w-full" />
                </UFormField>

                <UFormField label="Label">
                  <UInput v-model="label" class="w-full" />
                </UFormField>

                <UFormField label="Icon" description="Lucide icon name shown in the block picker">
                  <UInput v-model="icon" class="w-full" placeholder="i-lucide-star" />
                </UFormField>

                <UFormField
                  label="Category"
                  description="Groups the block picker — e.g. Layout, Content, Media; empty = Other"
                >
                  <UInput v-model="category" class="w-full" placeholder="Content" />
                </UFormField>

                <UFormField label="Description">
                  <UTextarea v-model="description" class="w-full" :rows="2" />
                </UFormField>
              </div>
            </UCard>

            <BlockTypeLifecycle :slug="slug" :schema="fields" />
          </div>

          <div class="lg:col-span-2">
            <UCard>
              <template #header>
                <div class="flex items-center gap-2">
                  <h2 class="flex-1 font-semibold text-default">Fields</h2>
                  <UBadge v-if="migrationActive" size="xs" color="warning" variant="subtle">
                    migration active — schema locked
                  </UBadge>
                </div>
              </template>
              <!-- Schema edits are ADDITIVE-ONLY (block-migrations spec §1): removing or
                   renaming a field 422s here — declare a migration instead (Usage &
                   lifecycle → Migrate fields). -->
              <ContentTypeFields v-model="fields" context="block-type" />
            </UCard>

            <UCard class="mt-6" data-test="block-type-style-card">
              <template #header>
                <h2 class="font-semibold text-default">Style settings</h2>
              </template>
              <BlockTypeStyleSettings
                v-model="styleGroups"
                :slug="slug"
                :options="styleOptions?.options ?? []"
                :code-declared="codeDeclared"
                :error="styleError"
              />
            </UCard>
          </div>
        </div>
      </div>
    </template>
  </UDashboardPanel>
</template>
