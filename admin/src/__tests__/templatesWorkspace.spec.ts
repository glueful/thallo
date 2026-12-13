// The Theme editor on a site with several workspaces: what is on the screen came from one of them, and is
// never written to another. The page, the switcher, the store and the requests are the real ones; only the
// server is made up, and it notes for which workspace it was asked.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { review } from './helpers/themeServer'

const notify = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }))
const session = vi.hoisted(() => ({
  accessToken: 'token',
  refresh: vi.fn(),
  clear: vi.fn(),
}))
const routeState = vi.hoisted(() => ({
  path: '/templates',
  params: {},
  query: {} as Record<string, string>,
}))
vi.mock('@/stores/session', () => ({ useSessionStore: () => session }))
vi.mock('@/composables/useNotify', () => ({ useNotify: () => notify }))
vi.mock('vue-router/auto', () => ({
  useRoute: () => routeState,
  useRouter: () => ({ push: vi.fn(), resolve: vi.fn() }),
}))
vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => routeState,
}))

import { undo } from '@codemirror/commands'
import { EditorView } from '@codemirror/view'
import TemplatesPage from '@/pages/templates/index.vue'
import TenantSwitcher from '@/components/TenantSwitcher.vue'
import { useTenantStore } from '@/stores/tenant'

const A = 'tenant00000a'
const B = 'tenant00000b'
const C = 'tenant00000c'
const NAMES: Record<string, string> = { [A]: 'Alpha', [B]: 'Beta', [C]: 'Gamma' }

interface Asked {
  method: string
  path: string
  tenant: string | null
  operator: boolean
  body: string
}
/** Who the user is a member of, which workspaces refuse, and what was asked. */
let members: string[] = []
let refused: string[] = []
let asked: Asked[] = []
/** Requests that wait: what they are for, and what lets them go. */
let held: { match: string; go: Promise<void> }[] = []

const answer = (data: unknown, status = 200) =>
  new Response(JSON.stringify({ success: status < 400, data }), {
    status,
    headers: { 'content-type': 'application/json' },
  })

/** The next request that has `match` in "METHOD path" waits until the returned function is called. */
function hold(match: string): () => Promise<void> {
  let release: () => void = () => {}
  held.push({ match, go: new Promise((yes) => (release = yes)) })
  return async () => {
    release()
    await flushPromises()
  }
}

async function server(url: string, init: RequestInit = {}): Promise<Response> {
  const headers = init.headers as Record<string, string>
  const at = new URL(url, 'http://localhost')
  const path = at.pathname.replace(/^.*\/render\//, '').replace(/^.*\/tenancy\//, '')
  const tenant = headers['X-Tenant-Id'] ?? null
  const request: Asked = {
    method: init.method ?? 'GET',
    path: path + at.search,
    tenant,
    operator: headers['X-Tenant-Operator-Mode'] === '1',
    body: String(init.body ?? ''),
  }
  asked.push(request)
  const waits = held.findIndex((h) => `${request.method} ${request.path}`.includes(h.match))
  if (waits >= 0) await held.splice(waits, 1)[0]!.go
  if (path === 'my-tenants')
    return answer({ tenants: members.map((uuid) => ({ uuid, slug: uuid, name: NAMES[uuid] })) })
  if (tenant !== null && refused.includes(tenant)) return answer(null, 403)
  const theme = at.searchParams.get('theme') ?? `theme-of-${tenant}`
  if (path === 'templates')
    return answer({
      theme,
      themes: [`theme-of-${tenant}`, 'shared'],
      templates: [
        { path: 'index.twig', origin: 'db', overridden: true, updated_at: null },
        { path: `only-in-${tenant}.twig`, origin: 'theme', overridden: false, updated_at: null },
      ],
    })
  if (path.endsWith('/versions'))
    return answer({
      versions: [
        {
          uuid: `v1-${tenant}`,
          created_by: null,
          created_at: `first of ${tenant}`,
          current: false,
        },
      ],
    })
  if (path === 'themes/duplicate/review')
    return answer({ review: review({ action: 'duplicate', destination: 'copy', source: theme }) })
  if (path === 'themes') return answer({ theme: 'copy', themes: ['copy'] })
  if (request.method === 'GET')
    return answer({
      path: path.slice(10),
      theme,
      origin: 'db',
      source: `text of ${tenant}${path.endsWith('/index.twig') ? '' : ` in ${path.slice(10)}`}`,
    })
  return answer({ version_uuid: 'v2', warnings: ['a warning'] })
}

const writes = () => asked.filter((a) => a.method !== 'GET')
const inBody = (name: string) => document.querySelector<HTMLElement>(`[data-test="${name}"]`)
async function click(name: string) {
  inBody(name)!.dispatchEvent(new MouseEvent('click', { bubbles: true }))
  await flushPromises()
}

let page: VueWrapper
let switcher: VueWrapper
const at = (name: string) => page.find(`[data-test="${name}"]`)
const editor = () => page.findComponent({ name: 'TemplateEditor' })
const text = () => (editor().exists() ? (editor().props('modelValue') as string) : null)
const picker = () => switcher.findComponent({ name: 'SelectMenu' })

async function start(inWorkspace: string | null, of: string[]) {
  members = of
  const tenant = useTenantStore()
  tenant.selectedUuid = inWorkspace
  switcher = mount(TenantSwitcher, { attachTo: document.body })
  page = mount(TemplatesPage, {
    attachTo: document.body,
    global: { stubs: { TemplateEditor: true } },
  })
  await tenant.ensureLoaded()
  await flushPromises()
  return tenant
}
async function openIndex() {
  await at('template-item-index.twig').trigger('click')
  await flushPromises()
}
async function type(what: string) {
  editor().vm.$emit('update:modelValue', what)
  await flushPromises()
}
async function pick(uuid: string) {
  picker().vm.$emit('update:modelValue', uuid)
  await flushPromises()
}
/** Some request is refused with a 403, as when the user was taken out of the workspace. */
async function lose(uuid: string) {
  members = members.filter((m) => m !== uuid)
  refused.push(uuid)
  const { authFetch } = await import('@/api/authFetch')
  await authFetch('/v1/admin/render/anything').catch(() => undefined)
  await flushPromises()
}

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  document.body.innerHTML = ''
  members = []
  refused = []
  asked = []
  held = []
  routeState.query = {}
  session.refresh.mockReset().mockResolvedValue(true)
  vi.stubGlobal('fetch', vi.fn(server))
})

describe('switching the workspace by hand, with nothing unsaved', () => {
  it('closes the template and shows the list of the new workspace', async () => {
    await start(B, [A, B])
    await openIndex()
    expect(text()).toBe(`text of ${B}`)
    await at('template-search').setValue('index')

    await pick(A)
    expect(at('template-detail').exists()).toBe(false)
    expect(at('theme-select').text()).toContain(`theme-of-${A}`)
    expect(at(`template-item-only-in-${A}.twig`).exists()).toBe(true)
    expect(at(`template-item-only-in-${B}.twig`).exists()).toBe(false)
    expect(inBody('unsaved-modal-body')).toBeNull()
    // Not the theme that was chosen before: it need not be there.
    expect(asked[asked.length - 1]).toMatchObject({ path: 'templates', tenant: A })
  })

  it('a save that succeeded leaves nothing unsaved', async () => {
    await start(B, [A, B])
    await openIndex()
    await type('mine')
    await at('save-template').trigger('click')
    await flushPromises()
    await pick(A)
    expect(inBody('unsaved-modal-body')).toBeNull()
    expect(at('template-detail').exists()).toBe(false)
  })

  it.each([
    ['a template', 'GET templates/index.twig'],
    ['a list', 'GET templates?theme=shared'],
  ])('%s that arrives late is not shown', async (_, match) => {
    await start(B, [A, B])
    const arrive = hold(match)
    if (match.includes('shared')) {
      page.findComponent({ name: 'Select' }).vm.$emit('update:modelValue', 'shared')
    } else {
      await at('template-item-index.twig').trigger('click')
    }
    await flushPromises()
    await pick(A)
    await arrive()
    expect(at('template-detail').exists()).toBe(false)
    expect(at('theme-select').text()).toContain(`theme-of-${A}`)
    expect(at(`template-item-only-in-${A}.twig`).exists()).toBe(true)
  })

  it('what comes of a save made before does not touch the template that is open now', async () => {
    await start(B, [A, B])
    await openIndex()
    const arrive = hold('PUT templates/index.twig')
    await at('save-template').trigger('click')
    await pick(A)
    await openIndex()
    expect(at('save-template').attributes('disabled')).toBeUndefined()
    const before = asked.length
    await arrive()
    expect(at('save-warnings').exists()).toBe(false)
    expect(text()).toBe(`text of ${A}`)
    expect(asked.length).toBe(before)
    expect(notify.success).not.toHaveBeenCalled()
  })

  it('a version that is restored meanwhile opens nothing of the new workspace', async () => {
    await start(B, [A, B])
    await openIndex()
    await at('history-button').trigger('click')
    await flushPromises()
    const arrive = hold('/restore')
    await click(`restore-v1-${B}`)
    await pick(A)
    expect(inBody('history-list')).toBeNull()
    const before = asked.length
    await arrive()
    expect(asked.length).toBe(before)
    expect(notify.success).not.toHaveBeenCalled()
    // Nor is the history open, with the versions of the other, at the next template.
    await openIndex()
    expect(inBody('history-list')).toBeNull()
  })
})

describe('switching the workspace by hand, with unsaved edits', () => {
  it('asks first, and staying changes nothing', async () => {
    const tenant = await start(B, [A, B])
    await openIndex()
    await type('mine')
    const before = asked.length
    const instance = editor().vm

    await pick(A)
    expect(inBody('unsaved-modal-body')!.textContent).toContain('index.twig')
    expect(inBody('unsaved-modal-body')!.textContent).toContain('workspace')
    expect(tenant.selectedUuid).toBe(B)
    await click('unsaved-keep')

    expect(tenant.selectedUuid).toBe(B)
    expect(picker().props('modelValue')).toBe(B)
    expect(text()).toBe('mine')
    expect(editor().vm).toBe(instance) // the cursor and the undo steps are in it
    expect(asked.length).toBe(before)
    await at('save-template').trigger('click')
    await flushPromises()
    expect(writes()).toMatchObject([{ method: 'PUT', tenant: B }])
  })

  it('leaving discards them', async () => {
    const tenant = await start(B, [A, B])
    await openIndex()
    await type('mine')
    await pick(A)
    await click('unsaved-discard')
    expect(tenant.selectedUuid).toBe(A)
    expect(at('template-detail').exists()).toBe(false)
    expect(at(`template-item-only-in-${A}.twig`).exists()).toBe(true)
    expect(writes()).toEqual([])
  })

  it('does not ask when the same workspace is picked, also in operator mode', async () => {
    const tenant = await start(B, [A, B])
    await openIndex()
    await type('mine')
    tenant.setOperatorMode(true)
    await pick(B)
    expect(inBody('unsaved-modal-body')).toBeNull()
    expect(text()).toBe('mine')
    await at('save-template').trigger('click')
    await flushPromises()
    expect(writes()).toMatchObject([{ tenant: B, operator: false }])
  })

  it('staying keeps the operator mode, and the page that is left asks no more', async () => {
    const tenant = await start(B, [A, B])
    await openIndex()
    await type('mine')
    tenant.setOperatorMode(true)
    await pick(A)
    await click('unsaved-keep')
    expect(tenant.operatorMode).toBe(true)
    page.unmount()
    await pick(A)
    expect(tenant.selectedUuid).toBe(A)
  })

  it('line endings are not an edit', async () => {
    await start(B, [A, B])
    await openIndex()
    await type(`text of ${B}`.replace(' ', '\r\n'))
    await at('save-template').trigger('click')
    await flushPromises()
    await type(`text of ${B}`.replace(' ', '\n')) // as the editor writes them
    await pick(A)
    expect(inBody('unsaved-modal-body')).toBeNull()
  })
})

describe('a workspace that is lost', () => {
  it('with nothing unsaved: the template closes', async () => {
    const tenant = await start(B, [A, B])
    await openIndex()
    await lose(B)
    expect(tenant.selectedUuid).toBe(A)
    expect(at('template-detail').exists()).toBe(false)
    expect(at(`template-item-only-in-${A}.twig`).exists()).toBe(true)
  })

  it('unsaved text stays, says why it cannot be saved, and is written nowhere', async () => {
    await start(B, [A, B])
    await openIndex()
    await type('mine')
    await lose(B)

    expect(text()).toBe('mine')
    expect(at('elsewhere-note').text()).toContain('Beta')
    expect(at('elsewhere-note').text()).toContain('cannot be saved')
    expect(at('save-template').exists()).toBe(false)
    expect(at('history-button').exists()).toBe(false)
    expect(at('delete-override').exists()).toBe(false)
    expect(at(`template-item-only-in-${A}.twig`).exists()).toBe(true)
    expect(writes()).toEqual([])

    await at('elsewhere-close').trigger('click')
    expect(at('template-detail').exists()).toBe(false)
  })

  it('opening another template goes on as usual, in an editor with nothing to undo', async () => {
    await start(B, [A, B])
    await openIndex()
    await type('mine')
    const before = editor().vm
    await lose(B)
    await openIndex()
    expect(text()).toBe(`text of ${A}`)
    expect(editor().vm).not.toBe(before)
    expect(at('elsewhere-note').exists()).toBe(false)
    await at('save-template').trigger('click')
    await flushPromises()
    expect(writes()).toMatchObject([
      { tenant: A, body: JSON.stringify({ source: `text of ${A}` }) },
    ])
  })

  it('it can be saved again once that workspace is selected again, to its own theme', async () => {
    await start(B, [A, B, C])
    page.findComponent({ name: 'Select' }).vm.$emit('update:modelValue', 'shared')
    await flushPromises()
    await openIndex()
    await type('mine')
    const instance = editor().vm
    await lose(B)
    // Another one is no reason to ask: the text stays where it is.
    await pick(C)
    expect(inBody('unsaved-modal-body')).toBeNull()
    expect(text()).toBe('mine')
    expect(at('elsewhere-note').exists()).toBe(true)

    refused = []
    await pick(B)
    expect(at('elsewhere-note').exists()).toBe(false)
    expect(text()).toBe('mine')
    expect(editor().vm).toBe(instance)
    expect(at('theme-select').text()).toContain('shared')
    await at('save-template').trigger('click')
    await flushPromises()
    expect(writes()).toMatchObject([
      { method: 'PUT', path: 'templates/index.twig?theme=shared', tenant: B },
    ])
  })

  it('by the save itself: the text stays, and the list is the other one', async () => {
    await start(B, [A, B])
    await openIndex()
    await type('mine')
    members = [A]
    refused = [B]
    await at('save-template').trigger('click')
    await flushPromises()
    expect(notify.error).toHaveBeenCalled()
    expect(text()).toBe('mine')
    expect(at('elsewhere-note').exists()).toBe(true)
    expect(writes()).toMatchObject([{ tenant: B }])
  })

  it('a save that got through all the same: nothing is unsaved, so it closes', async () => {
    await start(B, [A, B])
    await openIndex()
    await type('mine')
    const arrive = hold('PUT templates/index.twig')
    await at('save-template').trigger('click')
    await lose(B)
    expect(text()).toBe('mine')
    refused = []
    await arrive()
    expect(notify.success).toHaveBeenCalled()
    expect(at('template-detail').exists()).toBe(false)
  })

  it('while the dialog asks: staying keeps the text, unsaveable', async () => {
    const tenant = await start(B, [A, B, C])
    await openIndex()
    await type('mine')
    await pick(C)
    await lose(B)
    await click('unsaved-keep')
    expect(tenant.selectedUuid).toBe(A)
    expect(text()).toBe('mine')
    expect(at('elsewhere-note').exists()).toBe(true)
  })

  it('a theme is not duplicated for another workspace, though it was asked for', async () => {
    await start(B, [A, B])
    await at('clone-theme-open').trigger('click')
    await flushPromises()
    const input = document.querySelector('input[data-test="clone-theme-name"]') as HTMLInputElement
    input.value = 'copy'
    input.dispatchEvent(new Event('input', { bubbles: true }))
    await flushPromises()
    const arrive = hold('POST themes/duplicate/review')
    await click('clone-theme-submit')
    await lose(B)
    refused = []
    await arrive()
    expect(writes().map((w) => w.path)).toEqual(['themes/duplicate/review'])
    expect(inBody('clone-theme-name')).toBeNull()
    expect(at('theme-select').text()).toContain(`theme-of-${A}`)
  })

  it('nor when the copy is sent a second time, with a new access token', async () => {
    await start(B, [A, B])
    const { copyTheme } = await import('@/queries/themes')
    const { ApiError } = await import('@/api/errors')
    vi.mocked(fetch).mockImplementationOnce(async () => answer(null, 401))
    session.refresh.mockImplementation(async () => {
      useTenantStore().select(A)
      return true
    })
    const ended = await copyTheme('token-1', false, B).catch((error: unknown) => error)
    expect(ended).toBeInstanceOf(ApiError)
    expect(writes()).toEqual([])
  })
})

describe('undo in the text of a template', () => {
  const view = () => EditorView.findFromDOM(at('template-editor').element as HTMLElement)!
  const typeAtTheStart = (what: string) => view().dispatch({ changes: { from: 0, insert: what } })
  async function startForReal() {
    await start(null, [])
    page.unmount()
    page = mount(TemplatesPage, { attachTo: document.body })
    await flushPromises()
    await openIndex()
  }

  it('goes back within it, also after it was saved, and never to the template before it', async () => {
    await startForReal()
    typeAtTheStart('mine ')
    await at('save-template').trigger('click')
    await flushPromises()
    const first = view()
    undo(first)
    expect(first.state.doc.toString()).toBe('text of null')
    typeAtTheStart('mine ')

    await at('template-item-only-in-null.twig').trigger('click')
    await flushPromises()
    expect(view().state.doc.toString()).toBe('text of null in only-in-null.twig')
    undo(view())
    await flushPromises()
    expect(view().state.doc.toString()).toBe('text of null in only-in-null.twig')
    await at('save-template').trigger('click')
    await flushPromises()
    expect(writes()[1]).toMatchObject({
      path: expect.stringContaining('only-in-null.twig'),
      body: JSON.stringify({ source: 'text of null in only-in-null.twig' }),
    })
  })

  it('still undoes a restored version, which is the same template', async () => {
    await startForReal()
    typeAtTheStart('mine ')
    await new Promise((later) => setTimeout(later, 600)) // what follows sooner is the same undo step
    const before = view()
    await at('history-button').trigger('click')
    await flushPromises()
    await click('restore-v1-null')
    expect(view()).toBe(before)
    expect(view().state.doc.toString()).toBe('text of null')
    undo(view())
    expect(view().state.doc.toString()).toBe('mine text of null')
  })
})

describe('a write that names another workspace than the one selected by now', () => {
  it.each<[string, (t: typeof import('@/queries/templates')) => Promise<unknown>]>([
    ['a save', (t) => t.saveTemplate('index.twig', 'mine', 'shared', B)],
    ['a removal', (t) => t.deleteTemplate('index.twig', 'shared', B)],
    ['a restored version', (t) => t.restoreVersion('index.twig', 'v1', 'shared', B)],
  ])('%s is not sent', async (_, write) => {
    const tenant = useTenantStore()
    const queries = await import('@/queries/templates')
    for (const other of [A, null]) {
      tenant.selectedUuid = other
      await expect(write(queries)).rejects.toThrow('nothing was sent')
    }
    expect(asked).toEqual([])
    tenant.selectedUuid = B
    await write(queries)
    expect(writes()).toMatchObject([{ tenant: B }])
  })
})

describe('a site without a choice of workspaces', () => {
  it('a single site saves as ever', async () => {
    await start(null, [])
    await openIndex()
    await type('mine')
    await at('save-template').trigger('click')
    await flushPromises()
    expect(writes()).toMatchObject([{ method: 'PUT', tenant: null }])
    expect(at('elsewhere-note').exists()).toBe(false)
  })

  it('with one workspace, any other 403 leaves the template open and reads nothing again', async () => {
    await start(B, [B])
    await openIndex()
    const lists = () => asked.filter((a) => a.path === 'templates').length
    const before = lists()
    refused = [B]
    const { authFetch } = await import('@/api/authFetch')
    await authFetch('/v1/admin/render/anything').catch(() => undefined)
    refused = []
    await flushPromises()
    expect(text()).toBe(`text of ${B}`)
    expect(at('save-template').exists()).toBe(true)
    expect(lists()).toBe(before)
  })

  it('a link is opened in the workspace that is settled first', async () => {
    routeState.query = { path: 'index.twig' }
    await start(null, [B])
    expect(text()).toBe(`text of ${B}`)
    await at('save-template').trigger('click')
    await flushPromises()
    expect(writes()).toMatchObject([{ tenant: B }])
  })
})
