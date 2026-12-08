import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { PiniaColada } from '@pinia/colada'
import { healthStatusColor } from '@/queries/health'

// Utilities › Scheduled Tasks (scheduler failures design, "Scheduled Tasks page"), mounted over the
// REAL query layer with fetch routed by URL: each task's last success and last failure, the error and
// the re-run command only while it is failing, Run now's wording, and unreadable outcomes.

vi.mock('@/runtime/config', () => ({
  runtimeConfig: { apiBase: '/v1/admin' },
}))
vi.mock('@/stores/session', () => ({
  useSessionStore: () => ({ accessToken: null, refresh: vi.fn(), clear: vi.fn() }),
}))
const notify = vi.hoisted(() => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }))
vi.mock('@/composables/useNotify', () => ({ useNotify: () => notify }))

const RUN_NOW_NOTE = 'doesn’t update Last success or Last failure or clear a Health warning'
const RUN_NOW_NOTE_ASCII = "doesn't update Last success or Last failure or clear a Health warning"

function task(over: Record<string, unknown> = {}) {
  return {
    name: 'session_cleaner',
    description: 'Clean up expired user sessions',
    schedule: '0 0 * * *',
    next_run: '2026-12-09T00:00:00+00:00',
    enabled: true,
    handler_class: 'Glueful\\Queue\\Jobs\\SessionCleanupJob',
    queue: '',
    id: 'mem:session_cleaner',
    last_success_at: '2026-12-07T00:00:05+00:00',
    last_failure_at: null,
    failing: false,
    last_error: null,
    rerun_command: "php glueful queue:scheduler run --job='mem:session_cleaner'",
    ...over,
  }
}

const failing = task({
  name: 'log_cleanup',
  id: 'mem:log_cleanup',
  last_failure_at: '2026-12-08T01:00:03+00:00',
  failing: true,
  last_error: 'disk full',
  rerun_command: "php glueful queue:scheduler run --job='mem:log_cleanup'",
})

let list: { tasks: unknown[]; outcomes_unavailable: boolean }
// While set, the run request waits on it, so the page can be seen mid-run.
let runGate: Promise<void> | null = null

beforeEach(() => {
  list = { tasks: [task(), failing], outcomes_unavailable: false }
  runGate = null
  vi.stubGlobal(
    'fetch',
    vi.fn(async (input: Request | string) => {
      const req = typeof input === 'string' ? null : input
      const url = new URL(typeof input === 'string' ? input : input.url, 'http://x')
      if (req?.method === 'POST' && runGate) await runGate
      const body =
        req?.method === 'POST' && url.pathname.endsWith('/run')
          ? { success: true, message: 'Queued', data: { name: 'log_cleanup', job_id: '7' } }
          : url.pathname.endsWith('/scheduled-tasks')
            ? { success: true, message: 'ok', data: list }
            : null
      return new Response(JSON.stringify(body ?? { success: false, message: 'Not found' }), {
        status: body ? 200 : 404,
        headers: { 'content-type': 'application/json' },
      })
    }),
  )
})

async function page() {
  const Page = (await import('@/pages/utilities/scheduled-tasks/index.vue')).default
  const w = mount(Page, {
    global: {
      plugins: [createPinia(), PiniaColada],
      // Nuxt UI's Tooltip needs an app-level provider; its own name is the one that matches.
      stubs: { Tooltip: { props: ['text'], template: '<div :data-tooltip="text"><slot /></div>' } },
    },
  })
  await vi.waitFor(() => expect(w.findAll('[data-test="scheduled-task"]').length).toBe(2), {
    timeout: 2000,
    interval: 10,
  })
  return w
}

const rows = (w: Awaited<ReturnType<typeof page>>) => w.findAll('[data-test="scheduled-task"]')

describe('Utilities › Scheduled tasks outcomes', () => {
  it('shows last success and last failure columns', async () => {
    const w = await page()
    expect(w.text()).toContain('Last success')
    expect(w.text()).toContain('Last failure')
    // A task that never failed says so rather than showing a blank.
    expect(rows(w)[0]!.get('[data-test="task-last-failure"]').text()).toContain('—')
    expect(rows(w)[1]!.get('[data-test="task-last-failure"]').text()).not.toContain('—')
  })

  it('shows the error and the rerun command only while failing', async () => {
    const w = await page()
    const [healthy, broken] = rows(w)
    expect(broken!.get('[data-test="task-last-error"]').text()).toContain('disk full')
    expect(broken!.get('[data-test="task-rerun-command"]').text()).toContain(
      "php glueful queue:scheduler run --job='mem:log_cleanup'",
    )
    expect(healthy!.find('[data-test="task-last-error"]').exists()).toBe(false)
    expect(healthy!.find('[data-test="task-rerun-command"]').exists()).toBe(false)
  })

  it('copy button copies the rerun command', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined)
    vi.stubGlobal('navigator', { ...navigator, clipboard: { writeText } })
    const w = await page()
    await rows(w)[1]!.get('[data-test="task-rerun-copy"]').trigger('click')
    expect(writeText).toHaveBeenCalledWith(
      "php glueful queue:scheduler run --job='mem:log_cleanup'",
    )
  })

  it('run now explains it does not clear the warning', async () => {
    const w = await page()
    const said = (s: string) => s.includes(RUN_NOW_NOTE) || s.includes(RUN_NOW_NOTE_ASCII)
    const tooltip = rows(w)[1]!.get('[data-tooltip]').attributes('data-tooltip') ?? ''
    expect(said(tooltip)).toBe(true)
    await rows(w)[1]!.get('[data-test="task-run-now"]').trigger('click')
    await vi.waitFor(() => expect(notify.success).toHaveBeenCalled(), { timeout: 2000 })
    expect(said(notify.success.mock.calls.flat().join(' '))).toBe(true)
  })

  it('the run now toast names the task it queued', async () => {
    const w = await page()
    await rows(w)[1]!.get('[data-test="task-run-now"]').trigger('click')
    await vi.waitFor(() => expect(notify.success).toHaveBeenCalled(), { timeout: 2000 })
    const [, description] = notify.success.mock.calls[0]!
    expect(String(description)).toMatch(/^“log_cleanup” was queued/)
  })

  it('keeps the run now tooltip reachable while the button is disabled mid-run', async () => {
    let release = () => {}
    runGate = new Promise<void>((r) => (release = r))
    const w = await page()
    await rows(w)[1]!.get('[data-test="task-run-now"]').trigger('click')
    await vi.waitFor(
      () =>
        expect(rows(w)[1]!.get('[data-test="task-run-now"]').attributes('disabled')).toBeDefined(),
      { timeout: 2000 },
    )
    // The tooltip's trigger is a wrapper, not the disabled button (a disabled button gets no
    // pointer events, so a tooltip on it never opens).
    const trigger = rows(w)[1]!.get('[data-tooltip] > *')
    expect(trigger.element.tagName).not.toBe('BUTTON')
    expect(trigger.attributes('disabled')).toBeUndefined()
    expect(trigger.find('[data-test="task-run-now"]').exists()).toBe(true)
    release()
    await vi.waitFor(() => expect(notify.success).toHaveBeenCalled(), { timeout: 2000 })
  })

  it('shows outcomes unavailable', async () => {
    list = {
      tasks: [
        task({ last_success_at: null }),
        task({ name: 'log_cleanup', last_success_at: null }),
      ],
      outcomes_unavailable: true,
    }
    const w = await page()
    expect(w.get('[data-test="tasks-outcomes-unavailable"]').text()).toContain(
      'Task outcomes are unavailable.',
    )
  })
})

describe('Health status colours', () => {
  it('shows an unknown check as a warning, not neutral', () => {
    expect(healthStatusColor('unknown')).toBe('warning')
  })
})
