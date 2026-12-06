<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useAllTenants } from '@/queries/tenants'
import { useTenancyAccessStore } from '@/stores/tenancyAccess'
import {
  useWebhookMutations,
  WEBHOOK_EVENTS,
  WEBHOOK_EVENT_PATTERNS,
  type WebhookSubscription,
} from '@/queries/webhooks'
import { useNotify } from '@/composables/useNotify'

const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{
  created: [result: { subscription: WebhookSubscription; secret: string }]
}>()

const { create } = useWebhookMutations()
const { error: notifyError } = useNotify()

const eventItems: string[] = [...WEBHOOK_EVENT_PATTERNS, ...WEBHOOK_EVENTS]

// Choosing a workspace needs platform authority (tenancy.manage), as for API keys. Reka UI's
// ComboboxItem forbids an empty-string value, so "All workspaces" uses a non-empty sentinel.
const access = useTenancyAccessStore()
const tenants = useAllTenants(() => access.access.manage_platform)
const ALL_WORKSPACES = '__all__'
const workspaceItems = computed(() => [
  { label: 'All workspaces', value: ALL_WORKSPACES },
  ...(tenants.data.value ?? [])
    .filter((tenant) => tenant.status === 'active')
    .map((tenant) => ({ label: tenant.name, value: tenant.uuid })),
])

const form = reactive({ url: '', workspace: ALL_WORKSPACES })
const events = ref<string[]>([])
const errors = reactive({ url: '', events: '', workspace: '' })

watch(open, (isOpen) => {
  if (isOpen) {
    form.url = ''
    form.workspace = ALL_WORKSPACES
    events.value = []
    errors.url = ''
    errors.events = ''
    errors.workspace = ''
  }
})

async function submit() {
  errors.url = ''
  errors.events = ''
  errors.workspace = ''
  if (!form.url.trim()) {
    errors.url = 'An endpoint URL is required.'
    return
  }
  if (!events.value.length) {
    errors.events = 'Select at least one event.'
    return
  }
  try {
    const result = await create.mutateAsync({
      url: form.url.trim(),
      events: events.value,
      workspace_uuid: form.workspace === ALL_WORKSPACES ? undefined : form.workspace,
    })
    open.value = false
    emit('created', result)
  } catch (e) {
    // Read structurally: an ApiError's class identity can differ across module graphs (see errors.ts).
    const workspaceError = (e as { fieldErrors?: Record<string, string> } | null)?.fieldErrors
      ?.workspace_uuid
    if (workspaceError) {
      errors.workspace = workspaceError
      return
    }
    notifyError(e, 'Could not create the webhook')
  }
}
</script>

<template>
  <UModal
    v-model:open="open"
    title="New webhook"
    description="Send content events to an external endpoint."
  >
    <template #body>
      <div class="flex flex-col gap-5">
        <!-- Endpoint URL -->
        <div>
          <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-muted">
            Endpoint URL
          </label>
          <UInput
            v-model="form.url"
            placeholder="https://example.com/webhooks"
            class="w-full"
            autofocus
          />
          <p v-if="errors.url" class="mt-1 text-xs text-error">{{ errors.url }}</p>
        </div>

        <!-- Workspace -->
        <div v-if="access.access.manage_platform">
          <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-muted">
            Workspace
          </label>
          <USelectMenu
            v-model="form.workspace"
            :items="workspaceItems"
            value-key="value"
            class="w-full"
          />
          <p class="mt-1 text-xs text-muted">
            {{
              form.workspace === ALL_WORKSPACES
                ? 'Receives matching events from every workspace.'
                : 'Receives only events raised in this workspace. It can’t be changed later.'
            }}
          </p>
          <p v-if="errors.workspace" class="mt-1 text-xs text-error">{{ errors.workspace }}</p>
        </div>

        <!-- Events -->
        <div>
          <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-muted">
            Events
          </label>
          <p class="mb-2 text-xs text-muted">
            Pick specific events, or a wildcard like <code>*</code> (all) or <code>entry.*</code>.
          </p>
          <USelectMenu
            v-model="events"
            :items="eventItems"
            multiple
            placeholder="Select events…"
            class="w-full"
          />
          <p v-if="errors.events" class="mt-1 text-xs text-error">{{ errors.events }}</p>
        </div>
      </div>
    </template>

    <template #footer>
      <div class="flex w-full justify-end gap-2">
        <UButton
          color="neutral"
          variant="ghost"
          label="Cancel"
          :disabled="create.isLoading.value"
          @click="
            () => {
              open = false
            }
          "
        />
        <UButton
          label="Create webhook"
          icon="i-lucide-webhook"
          :loading="create.isLoading.value"
          @click="submit"
        />
      </div>
    </template>
  </UModal>
</template>
