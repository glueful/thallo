<script setup lang="ts">
import { computed, ref } from 'vue'
import {
  useScheduledTasks,
  useScheduledTaskMutations,
  type ScheduledTask,
} from '@/queries/scheduledTasks'
import { useNotify } from '@/composables/useNotify'
import CopyButton from '@/components/CopyButton.vue'

definePage({ meta: { requiresAuth: true } })

const { success, error: notifyError } = useNotify()
const { data, status, refresh, isLoading } = useScheduledTasks()
const { run } = useScheduledTaskMutations()

const tasks = computed(() => data.value?.tasks ?? [])

// A queued run goes through the queue, not the scheduler, so it records no outcome: only the
// re-run command (`queue:scheduler run --job=…`) updates Last success / Last failure and Health.
const RUN_NOW_NOTE =
  'Queues the task to run in the background. This doesn’t update Last success or Last failure or clear a Health warning — to do that, re-run it with the command shown for the task.'

const running = ref('')

async function onRun(task: ScheduledTask) {
  running.value = task.name
  try {
    await run.mutateAsync(task.name)
    success(
      'Task queued',
      `“${task.name}” was queued on the ${task.queue || 'default'} queue. ${RUN_NOW_NOTE}`,
    )
  } catch (e) {
    notifyError(e, 'Could not queue the task')
  } finally {
    running.value = ''
  }
}

function fmtTime(v?: string | null): string {
  if (!v) return '—'
  const d = new Date(v)
  return Number.isNaN(d.getTime())
    ? '—'
    : d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
}
</script>

<template>
  <UDashboardPanel id="utilities-scheduled-tasks">
    <template #header>
      <UDashboardNavbar title="Scheduled tasks">
        <template #right>
          <UButton
            icon="i-lucide-refresh-cw"
            color="neutral"
            variant="ghost"
            :loading="isLoading"
            @click="
              () => {
                refresh()
              }
            "
          >
            Refresh
          </UButton>
        </template>
      </UDashboardNavbar>
    </template>

    <template #body>
      <div class="mx-auto w-full max-w-3xl space-y-4">
        <p class="text-sm text-muted">
          Recurring jobs defined in <code>config/schedule.php</code>, with each task’s last recorded
          success and failure. “Run now” queues the job to run in the background. Enable/disable is
          managed in code.
        </p>

        <UAlert
          v-if="data?.outcomes_unavailable"
          data-test="tasks-outcomes-unavailable"
          color="warning"
          variant="subtle"
          icon="i-lucide-triangle-alert"
          title="Task outcomes are unavailable."
        />

        <div v-if="status === 'pending'" class="space-y-2">
          <USkeleton class="h-20" />
          <USkeleton class="h-20" />
          <USkeleton class="h-20" />
        </div>

        <UEmpty
          v-else-if="!tasks.length"
          icon="i-lucide-clock"
          title="No scheduled tasks"
          description="None are defined in config/schedule.php."
        />

        <div v-else class="flex flex-col gap-2">
          <div
            v-for="(t, i) in tasks"
            :key="`${i}:${t.name}`"
            data-test="scheduled-task"
            class="flex items-start justify-between gap-4 rounded-xl border border-default p-4"
          >
            <div class="min-w-0">
              <div class="flex items-center gap-2">
                <p class="font-medium text-default">{{ t.name }}</p>
                <UBadge
                  :label="t.enabled ? 'Enabled' : 'Disabled'"
                  :color="t.enabled ? 'success' : 'neutral'"
                  variant="subtle"
                  size="xs"
                />
              </div>
              <p v-if="t.description" class="mt-0.5 truncate text-sm text-muted">
                {{ t.description }}
              </p>
              <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
                <span
                  ><span class="text-dimmed">Schedule</span> <code>{{ t.schedule }}</code></span
                >
                <span><span class="text-dimmed">Next run</span> {{ fmtTime(t.next_run) }}</span>
                <span v-if="t.queue"><span class="text-dimmed">Queue</span> {{ t.queue }}</span>
              </div>
              <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
                <span data-test="task-last-success"
                  ><span class="text-dimmed">Last success</span>
                  {{ fmtTime(t.last_success_at) }}</span
                >
                <span data-test="task-last-failure"
                  ><span class="text-dimmed">Last failure</span>
                  <span :class="t.failing ? 'text-error' : undefined">{{
                    fmtTime(t.last_failure_at)
                  }}</span></span
                >
              </div>
              <div v-if="t.failing" class="mt-2 space-y-1.5">
                <p
                  v-if="t.last_error"
                  data-test="task-last-error"
                  class="text-sm break-words text-error"
                >
                  {{ t.last_error }}
                </p>
                <div
                  v-if="t.rerun_command"
                  data-test="task-rerun-command"
                  class="flex items-center gap-1 text-xs text-muted"
                >
                  <span class="text-dimmed">Re-run</span>
                  <code class="min-w-0 truncate">{{ t.rerun_command }}</code>
                  <CopyButton
                    data-test="task-rerun-copy"
                    :value="t.rerun_command"
                    label="Copy the re-run command"
                  />
                </div>
              </div>
            </div>
            <!-- The tooltip's trigger is this wrapper: a disabled button (mid-run) gets no pointer events,
              so a tooltip on the button itself would stop opening. -->
            <UTooltip :text="RUN_NOW_NOTE" :content="{ side: 'left' }">
              <span class="inline-flex shrink-0" data-test="task-run-now-trigger">
                <UButton
                  data-test="task-run-now"
                  label="Run now"
                  icon="i-lucide-play"
                  color="neutral"
                  variant="subtle"
                  size="sm"
                  :loading="run.isLoading.value && running === t.name"
                  :disabled="run.isLoading.value"
                  @click="onRun(t)"
                />
              </span>
            </UTooltip>
          </div>
        </div>
      </div>
    </template>
  </UDashboardPanel>
</template>
