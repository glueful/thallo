// A page of the admin on a site with several workspaces: the page, the switcher, the question, the store and
// the requests are the real ones. Made up are the server, which notes for which workspace it was asked, and
// the browser's loading: `restarts` says where the admin would be loaded again, and start() does it.
import { createApp, defineComponent, h, type Component } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'
import { vi } from 'vitest'

export const A = 'tenant00000a'
export const B = 'tenant00000b'
export const C = 'tenant00000c'
export const NAMES: Record<string, string> = { [A]: 'Alpha', [B]: 'Beta', [C]: 'Gamma' }

export interface Asked {
  method: string
  /** Without /v1/admin. */
  path: string
  tenant: string | null
  operator: boolean
  body: string
}
/** An answer, or undefined for one that says nothing. */
export type Answers = (request: Asked) => unknown

export const answer = (data: unknown, status = 200) =>
  new Response(JSON.stringify({ success: status < 400, data }), {
    status,
    headers: { 'content-type': 'application/json' },
  })

export const world = {
  /** Who the user is a member of. */
  members: [] as string[],
  asked: [] as Asked[],
  restarts: [] as { workspace: string | null; path: string | undefined }[],
  answers: (() => undefined) as Answers,
  held: [] as { match: string; go: Promise<void> }[],
  /** The answer to which workspaces there are, if not `members`. */
  listed: null as (() => Response) | null,
  session: { accessToken: 'token', isAuthenticated: true, refresh: vi.fn(), clear: vi.fn() },
  notify: { success: vi.fn(), warning: vi.fn(), info: vi.fn(), error: vi.fn() },
}
export const writes = () => world.asked.filter((a) => a.method !== 'GET')

/** The next request that has `match` in "METHOD path" waits until the returned function is called. */
export function hold(match: string): () => Promise<void> {
  let release: () => void = () => {}
  world.held.push({ match, go: new Promise((yes) => (release = yes)) })
  return async () => {
    release()
    await settle()
  }
}
/** Until nothing was asked for a while: one answer brings the next question, with timers between them. */
export async function settle() {
  for (let quiet = 0, asked = -1; quiet < 5; quiet++) {
    if (asked !== world.asked.length) quiet = 0
    asked = world.asked.length
    await new Promise((next) => setTimeout(next, 3))
    await flushPromises()
  }
}

async function server(input: string | Request, init: RequestInit = {}): Promise<Response> {
  const isRequest = typeof input !== 'string'
  const headers = new Headers(isRequest ? input.headers : init.headers)
  const at = new URL(isRequest ? input.url : input, 'http://localhost')
  const method = (isRequest ? input.method : init.method) ?? 'GET'
  if (method === 'GET' && !at.pathname.startsWith('/v1/'))
    return new Response(null, { status: 404 }) // an icon
  const request: Asked = {
    method,
    path: at.pathname.replace('/v1/admin', '') + at.search,
    tenant: headers.get('X-Tenant-Id'),
    operator: headers.get('X-Tenant-Operator-Mode') === '1',
    body: isRequest ? await input.clone().text() : String(init.body ?? ''),
  }
  world.asked.push(request)
  const waits = world.held.findIndex((w) => `${request.method} ${request.path}`.includes(w.match))
  if (waits >= 0) await world.held.splice(waits, 1)[0]!.go
  if (request.path === '/tenancy/my-tenants')
    return (
      world.listed?.() ??
      answer({
        tenants: world.members.map((uuid) => ({ uuid, slug: uuid, name: NAMES[uuid] })),
      })
    )
  // As the server binds them: by the header alone, and refused where the user is no member.
  if (request.tenant !== null && !world.members.includes(request.tenant)) return answer(null, 403)
  const given = world.answers(request)
  return given instanceof Response ? given : answer(given ?? {})
}

/** For beforeEach. */
export function reset(answers: Answers, members = [A, B]): void {
  Object.assign(world, { members, asked: [], restarts: [], held: [], listed: null, answers })
  world.session.refresh.mockReset().mockResolvedValue(true)
  localStorage.clear()
  sessionStorage.clear()
}

export interface Admin {
  page: VueWrapper
  switcher: VueWrapper
  tenant: ReturnType<typeof import('@/stores/tenant').useTenantStore>
  router: Router
  pick: (uuid: string) => Promise<void>
}
let current: VueWrapper | null = null

/** The admin is loaded: every module anew, with what the browser has stored. */
export async function start(
  load: () => Promise<{ default: Component }>,
  { path = '/', at = '/', stubs = {}, workspace = undefined as string | null | undefined } = {},
): Promise<Admin> {
  current?.unmount()
  document.body.innerHTML = ''
  vi.resetModules()
  vi.stubGlobal('fetch', vi.fn(server))
  if (workspace !== undefined)
    localStorage.setItem('thallo_tenant', JSON.stringify({ selectedUuid: workspace }))
  vi.doMock('@/stores/session', () => ({ useSessionStore: () => world.session }))
  vi.doMock('@/composables/useNotify', () => ({ useNotify: () => world.notify }))
  vi.doMock('@/runtime/restart', async (original) => ({
    ...(await original<typeof import('@/runtime/restart')>()),
    restart: async (to: string | null, place?: string) => {
      world.restarts.push({ workspace: to, path: place })
    },
  }))
  const { default: persist } = await import('@/plugins/pinia-persist-plugin')
  const { useTenantStore } = await import('@/stores/tenant')
  const { default: TenantSwitcher } = await import('@/components/TenantSwitcher.vue')
  const { default: WorkspaceNotices } = await import('@/components/WorkspaceNotices.vue')
  const { default: Page } = await load()

  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: at, component: Page, meta: { requiresAuth: true } },
      { path: '/:rest(.*)*', component: { template: '<p />' } },
    ],
  })
  const pinia = createPinia()
  pinia.use(persist)
  // main.ts installs it before the router; the first address is guarded with it.
  createApp({}).use(pinia)
  setActivePinia(pinia)
  const { runtimeConfig } = await import('@/runtime/config')
  runtimeConfig.installed = true
  router.beforeEach((await import('@/router/guard')).installAndAuthGuard)
  await router.push(path)
  current = mount(
    defineComponent({
      setup: () => () => [h(TenantSwitcher), h(WorkspaceNotices), h(Page)],
    }),
    { attachTo: document.body, global: { plugins: [pinia, router], stubs } },
  )
  const tenant = useTenantStore(pinia)
  await tenant.ensureLoaded()
  await settle()
  const switcher = current.findComponent(TenantSwitcher)
  return {
    page: current.findComponent(Page) as VueWrapper,
    switcher,
    tenant,
    router,
    async pick(uuid) {
      switcher.findComponent({ name: 'SelectMenu' }).vm.$emit('update:modelValue', uuid)
      await settle()
    },
  }
}

/** The user is taken out of a workspace, and some request for it is refused with a 403. */
export async function lose(uuid: string): Promise<void> {
  world.members = world.members.filter((member) => member !== uuid)
  const { authFetch } = await import('@/api/authFetch')
  await authFetch('/v1/admin/anything').catch(() => undefined)
  await settle()
}

export const inBody = (name: string) => document.querySelector<HTMLElement>(`[data-test="${name}"]`)
export async function click(name: string): Promise<void> {
  inBody(name)!.dispatchEvent(new MouseEvent('click', { bubbles: true }))
  await settle()
}
