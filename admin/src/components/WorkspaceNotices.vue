<script setup lang="ts">
// What the user is asked and told about the selected workspace, on whichever page they are: the question
// before unsaved edits are left for another one, and why nothing can be saved once theirs is lost.
import { computed, onMounted, watch } from 'vue'
import UnsavedChangesModal from '@/components/UnsavedChangesModal.vue'
import { useNotify } from '@/composables/useNotify'
import { takeNote } from '@/runtime/restart'
import { useTenantStore } from '@/stores/tenant'

const tenant = useTenantStore()
const { warning } = useNotify()

const asking = computed(() => ({
  open: tenant.question !== null,
  sections: tenant.question ?? [],
}))
const next = computed(() => tenant.tenants[0]?.name)
const why = computed(
  () =>
    `You no longer have access to ${tenant.lost?.name ? `the workspace “${tenant.lost.name}”` : 'this workspace'}, ` +
    'so nothing on this page can be saved any more. Copy what you need before you go on.',
)
// An open dialog covers the page, and with it the banner; a toast shows above it.
watch(
  () => tenant.lost !== null,
  (isLost) => {
    if (isLost && document.querySelector('[role="dialog"][data-state="open"]')) warning(why.value)
  },
)

onMounted(() => {
  const note = takeNote()
  if (note) warning(note)
})
</script>

<template>
  <UnsavedChangesModal
    :state="asking"
    leaving="Switching to another workspace"
    @resolve="tenant.answerQuestion"
  />
  <div
    v-if="tenant.lost"
    class="flex flex-wrap items-center gap-3 border-b border-default bg-warning/10 px-4 py-3 text-sm"
    role="alert"
    data-test="workspace-lost"
  >
    <UIcon name="i-lucide-triangle-alert" class="size-5 shrink-0 text-warning" />
    <p class="min-w-0 flex-1">{{ why }}</p>
    <UButton
      size="sm"
      color="neutral"
      variant="outline"
      :label="next ? `Go on in “${next}”` : 'Go on'"
      data-test="workspace-go-on"
      @click="() => void tenant.leaveLost()"
    />
  </div>
</template>
