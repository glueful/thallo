import { useMutation, useQuery, useQueryCache } from '@pinia/colada'
import { client } from '@/api/client'
import { toApiError } from '@/api/errors'
import type { operations } from '@/api/schema'

// ── Scheduled tasks (Thallo\Core\Http\Controllers\ScheduledTasksController, /v1/admin/scheduled-tasks) ─────

type ListData =
  operations['getV1AdminScheduledtasks']['responses'][200]['content']['application/json']['data']

/**
 * One task, typed from the generated spec. The server always sends every field; `id` and
 * `rerun_command` are null when the scheduler doesn't run the task or another task shares its id, and
 * `last_error` is set only while `failing`.
 */
export type ScheduledTask = Required<NonNullable<ListData['tasks']>[number]>

export interface ScheduledTaskList {
  tasks: ScheduledTask[]
  /** True when the recorded outcomes couldn't be read: the tasks are listed without them. */
  outcomes_unavailable: boolean
}

const qk = () => ['utilities', 'scheduled-tasks'] as const

export async function fetchScheduledTasks(): Promise<ScheduledTaskList> {
  const { data, error, response } = await client.GET('/scheduled-tasks')
  if (error) throw toApiError(error, response)
  return {
    tasks: (data?.data?.tasks ?? []) as ScheduledTask[],
    outcomes_unavailable: data?.data?.outcomes_unavailable === true,
  }
}

export function useScheduledTasks() {
  return useQuery({ key: qk(), query: fetchScheduledTasks })
}

export async function runScheduledTask(name: string): Promise<{ name: string; job_id: string }> {
  const { data, error, response } = await client.POST('/scheduled-tasks/{name}/run', {
    params: { path: { name } },
  })
  if (error) throw toApiError(error, response)
  const d = data?.data
  return { name: String(d?.name ?? name), job_id: String(d?.job_id ?? '') }
}

export function useScheduledTaskMutations() {
  const cache = useQueryCache()
  const run = useMutation({
    mutation: runScheduledTask,
    onSettled: () => cache.invalidateQueries({ key: qk() }),
  })
  return { run }
}
