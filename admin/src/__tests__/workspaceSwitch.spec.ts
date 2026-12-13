// What was loaded or typed for one workspace never gets to another, on whichever page: the pages that could
// write it there before, with the real switcher, store and requests. workspace-switch.spec in e2e does the same in a
// browser, where the admin really is loaded again.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope } from 'vue'
import type { VueWrapper } from '@vue/test-utils'
import {
  A,
  B,
  C,
  NAMES,
  answer,
  click,
  hold,
  inBody,
  lose,
  reset,
  settle,
  start,
  world,
  writes,
} from './helpers/workspaces'
import type { Asked } from './helpers/workspaces'

const of = (request: Asked) => NAMES[request.tenant ?? ''] ?? 'one site'

/** What each workspace has is named after it. */
function answers(request: Asked): unknown {
  const { method, path } = request
  // A site with workspaces that is asked for none.
  if (request.tenant === null && world.members.length > 0)
    return new Response('{}', { status: 404 })
  if (path.startsWith('/settings/general'))
    return { settings: { site_name: `Site of ${of(request)}`, listing_types: [] } }
  if (path.startsWith('/settings/accounts'))
    return { pages: [], after_login: `/of-${of(request)}`, after_logout: null }
  if (path === '/capabilities')
    return { capabilities: [{ id: 'thallo.navigation', enabled: true }] }
  if (path === '/navigation/menus')
    return {
      menus: [{ slug: 'main', name: `Menu of ${of(request)}`, item_count: 1, lock_version: 1 }],
    }
  if (path.startsWith('/navigation/menus/main'))
    return {
      slug: 'main',
      name: `Menu of ${of(request)}`,
      locale: 'en',
      lock_version: 1,
      items: [{ kind: 'url', url: '/x', labels: { en: `Link of ${of(request)}` }, children: [] }],
    }
  if (path === '/block-types')
    return {
      block_types: [
        { slug: 'hero', label: `Hero of ${of(request)}`, schema: [], active: true, icon: null },
      ],
    }
  if (path === '/block-types/hero/usage') return { total: 0, per_type: [], allowlists: [] }
  if (path === '/content-types/post')
    return {
      content_type: {
        slug: 'post',
        name: `Post of ${of(request)}`,
        schema: [{ name: `field_of_${of(request).toLowerCase()}`, type: 'string' }],
        public_delivery: true,
        mount_at_root: false,
      },
    }
  if (path.startsWith('/style-classes') && method === 'GET' && !path.includes('usage'))
    return { style_classes: [{ id: 'c1', name: 'Card', description: '', style: {}, version: 1 }] }
  return method === 'GET' ? {} : { ok: true }
}

const field = (page: VueWrapper, value: string) =>
  page.findAll('input').find((input) => (input.element as HTMLInputElement).value === value)!
const button = (page: VueWrapper, text: string) =>
  page.findAll('button').find((b) => b.text() === text)!

interface Case {
  load: () => Promise<{ default: import('vue').Component }>
  at?: string
  path?: string
  /** The input that is edited, as the workspace filled it. */
  holds: (name: string) => string
  save: string
}
const pages: Record<string, Case> = {
  'Settings General': {
    load: () => import('@/pages/settings/general/index.vue'),
    holds: (name) => `Site of ${name}`,
    save: 'Save',
  },
  Accounts: {
    load: () => import('@/pages/settings/accounts/index.vue'),
    holds: (name) => `/of-${name}`,
    save: 'Save',
  },
  'a block type': {
    load: () => import('@/pages/settings/block-types/[slug].vue'),
    at: '/settings/block-types/:slug',
    path: '/settings/block-types/hero',
    holds: (name) => `Hero of ${name}`,
    save: 'Save',
  },
}

beforeEach(() => reset(answers))

describe.each(Object.entries(pages))('%s', (_, { load, at, path, holds, save }) => {
  const open = (workspace: string | null = B) => start(load, { at, path, workspace })
  /** With the workspace that is stored, as the browser does it. */
  const openAgain = () => start(load, { at, path })
  const edit = (page: VueWrapper, name = 'Beta') => field(page, holds(name)).setValue('/mine')

  it('switching by hand: loaded again, and nothing is sent from the page before', async () => {
    const before = await open()
    await before.pick(A)
    expect(inBody('unsaved-modal-body')).toBeNull()
    expect(world.restarts).toEqual([{ workspace: A, path: undefined }])
    // In the moment until the browser has the new page, the old one can still be clicked.
    await button(before.page, save).trigger('click')
    await settle()
    expect(writes()).toEqual([])

    const { page } = await openAgain()
    expect(field(page, holds('Alpha'))).toBeDefined()
    expect(page.html()).not.toContain('Beta')
    await edit(page, 'Alpha')
    await button(page, save).trigger('click')
    await settle()
    expect(writes()).toMatchObject([{ tenant: A, body: expect.stringContaining('/mine') }])
    expect(writes()[0]!.body).not.toContain('Beta')
  })

  it('switching by hand with unsaved edits: asks, and staying changes nothing', async () => {
    const { page, pick, tenant } = await open()
    await edit(page)
    const asked = world.asked.length
    await pick(A)
    expect(inBody('unsaved-modal-body')!.textContent).toContain('another workspace')
    await click('unsaved-keep')
    expect(world.restarts).toEqual([])
    expect(tenant.selectedUuid).toBe(B)
    expect(world.asked.length).toBe(asked)
    await button(page, save).trigger('click')
    await settle()
    expect(writes()).toMatchObject([{ tenant: B, body: expect.stringContaining('/mine') }])
    // Saved, it is no edit any more.
    await pick(A)
    expect(inBody('unsaved-modal-body')).toBeNull()
    expect(world.restarts).toHaveLength(1)
  })

  it('leaving discards them', async () => {
    const { page, pick } = await open()
    await edit(page)
    await pick(A)
    await click('unsaved-discard')
    expect(world.restarts).toEqual([{ workspace: A, path: undefined }])
    expect(writes()).toEqual([])
  })

  it('lost with nothing unsaved: the page stays as well, and says so', async () => {
    const { page } = await open()
    await lose(B)
    expect(world.restarts).toEqual([])
    expect(field(page, holds('Beta'))).toBeDefined()
    expect(inBody('workspace-lost')!.textContent).toContain('“Beta”')
    await click('workspace-go-on')
    expect(world.restarts).toEqual([{ workspace: A, path: undefined }])
  })

  it('lost before the admin was loaded: opened in the other, which is said', async () => {
    world.members = [B]
    await open()
    world.members = [A]
    await openAgain()
    expect(world.restarts).toEqual([{ workspace: A, path: undefined }])
    await openAgain()
    expect(world.notify.warning).toHaveBeenCalledWith(
      'You no longer have access to the workspace you were in. You are in “Alpha” now.',
    )
  })

  it('opened by signing in: every request names the workspace, and the page is filled', async () => {
    const { page } = await open(null)
    expect(world.asked[0]!.path).toBe('/tenancy/my-tenants')
    expect(world.asked.slice(1).filter((a) => a.tenant !== A)).toEqual([])
    expect(field(page, holds('Alpha'))).toBeDefined()
  })

  it('lost with unsaved edits: they stay, unsaveable, until the user goes on', async () => {
    const { page } = await open()
    await edit(page)
    await lose(B)
    expect(world.restarts).toEqual([])
    expect(field(page, '/mine')).toBeDefined()
    expect(inBody('workspace-lost')!.textContent).toContain('“Beta”')
    void hold('GET /settings/general') // a page that reads again after a save is refused that too
    await button(page, save).trigger('click')
    await settle()
    expect(writes().map((w) => w.tenant)).toEqual([B]) // refused there, and sent nowhere else
    expect(field(page, '/mine')).toBeDefined()
    await click('workspace-go-on')
    expect(world.restarts).toEqual([{ workspace: A, path: undefined }])
  })

  it('a single site is asked nothing and told nothing', async () => {
    world.members = []
    const { page } = await open(null)
    await edit(page, 'one site')
    await button(page, save).trigger('click')
    await settle()
    expect(writes()).toMatchObject([{ tenant: null }])
    expect(world.asked.filter((a) => a.path === '/tenancy/my-tenants')).toHaveLength(1)
    expect(world.restarts).toEqual([])
  })
})

describe('whatever the page', () => {
  const general = () => start(pages['Settings General']!.load, { workspace: B })
  const edit = (page: VueWrapper) => field(page, 'Site of Beta').setValue('mine')

  it('a save that is under way gets its answer first, and one that fails keeps its edits', async () => {
    const { page, pick } = await general()
    await edit(page)
    const arrive = hold('PUT /settings/general')
    await button(page, 'Save').trigger('click')
    world.answers = (r) => (r.method === 'PUT' ? new Response('{}', { status: 500 }) : answers(r))
    await pick(A) // its edits are unsaved as yet
    await click('unsaved-discard')
    expect(world.restarts).toEqual([])
    await arrive()
    expect(world.restarts).toHaveLength(1)
    expect(writes().map((w) => w.tenant)).toEqual([B])
  })

  it('what is due later is not sent', async () => {
    const { pick } = await general()
    const { client } = await import('@/api/client')
    const { authFetch } = await import('@/api/authFetch')
    const late = new Promise<void>((done) =>
      setTimeout(() => {
        void client.PUT('/settings/general', { body: { site_name: 'late' } })
        void authFetch('/v1/admin/late', { method: 'POST', body: '{}' })
        done()
      }, 300),
    )
    await pick(A)
    expect(world.restarts).toHaveLength(1)
    await late
    await settle()
    expect(writes()).toEqual([])
  })

  it('of two quick switches the last one counts', async () => {
    const { pick, page } = await general()
    world.members = [A, B, C]
    const arrive = hold('PUT /settings/general')
    await button(page, 'Save').trigger('click')
    await settle()
    await pick(A)
    await pick(C)
    expect(world.restarts).toEqual([])
    await arrive()
    expect(world.restarts).toEqual([{ workspace: C, path: undefined }])
  })

  it('a switch while the question is open replaces it; back to the same one takes it away', async () => {
    const { pick, page, tenant } = await general()
    await edit(page)
    await pick(A)
    await pick(C)
    expect(inBody('unsaved-modal-body')).not.toBeNull()
    await pick(B)
    expect(tenant.question).toBeNull()
    expect(world.restarts).toEqual([])
    await pick(C)
    await click('unsaved-discard')
    expect(world.restarts).toEqual([{ workspace: C, path: undefined }])
  })

  it('several 403s at once are one question to the server, and one restart', async () => {
    await general()
    const asked = () => world.asked.filter((a) => a.path === '/tenancy/my-tenants').length
    const before = asked()
    const { authFetch } = await import('@/api/authFetch')
    world.members = [A]
    await Promise.allSettled([1, 2, 3].map(() => authFetch('/v1/admin/anything')))
    await settle()
    expect(asked()).toBe(before + 1)
    expect(inBody('workspace-lost')).not.toBeNull()
  })

  it('a 403 that is not about the workspace changes nothing, also in the second one', async () => {
    const { page, tenant } = await general()
    world.answers = (r) => (r.path === '/secret' ? new Response('{}', { status: 403 }) : answers(r))
    const { authFetch } = await import('@/api/authFetch')
    await authFetch('/v1/admin/secret').catch(() => undefined)
    await settle()
    expect(tenant.selectedUuid).toBe(B)
    expect(world.restarts).toEqual([])
    expect(field(page, 'Site of Beta')).toBeDefined()
  })

  it('a list of workspaces that cannot be read is no loss', async () => {
    const { tenant } = await general()
    const server = vi.mocked(fetch).getMockImplementation()!
    vi.mocked(fetch).mockImplementation(async (input, init) =>
      String(input).includes('my-tenants')
        ? new Response('{}', { status: 500 })
        : server(input, init),
    )
    await tenant.ensureLoaded(true)
    await settle()
    expect(tenant.selectedUuid).toBe(B)
    expect(world.restarts).toEqual([])
  })

  it('access that comes back while the edits are kept makes them saveable', async () => {
    const { page } = await general()
    await edit(page)
    await lose(B)
    expect(inBody('workspace-lost')).not.toBeNull()
    world.members = [A, B]
    await (await import('@/stores/tenant')).useTenantStore().ensureLoaded(true)
    await settle()
    expect(inBody('workspace-lost')).toBeNull()
    await button(page, 'Save').trigger('click')
    await settle()
    expect(writes()).toMatchObject([{ tenant: B }])
  })

  it('signing in to another workspace than the one before loads the admin again', async () => {
    const { tenant } = await general()
    tenant.reset()
    world.members = [B]
    await tenant.ensureLoaded()
    await settle()
    expect(world.restarts).toEqual([])
    tenant.reset()
    world.members = [A]
    await tenant.ensureLoaded()
    await settle()
    expect(world.restarts).toEqual([{ workspace: A, path: '' }])
  })

  it('a save that failed while the user chose asks about the edits that are left', async () => {
    const { page, pick } = await general()
    const { useUnsaved } = await import('@/composables/useUnsaved')
    let edited = false
    effectScope().run(() => useUnsaved('A form', () => edited))
    const arrive = hold('PUT /settings/general')
    await button(page, 'Save').trigger('click')
    await settle()
    await pick(A) // nothing to ask about: the form counts as saved until the answer
    edited = true
    await arrive()
    expect(inBody('unsaved-modal-body')).not.toBeNull()
    expect(world.restarts).toEqual([])
    await click('unsaved-discard')
    expect(world.restarts).toHaveLength(1)
  })

  it('with no other workspace to go to nobody is sent away or told they lost it', async () => {
    world.members = [B]
    const { page, tenant } = await general()
    await edit(page)
    await lose(B)
    expect(world.restarts).toEqual([])
    expect(inBody('workspace-lost')).toBeNull()
    expect(tenant.selectedUuid).toBe(B) // what is on the screen is still of that one
    expect(field(page, 'mine')).toBeDefined()
  })

  it('a workspace that refuses its operator opens the switcher, once', async () => {
    const refused = (r: Asked) =>
      r.tenant === A
        ? new Response(
            JSON.stringify({ message: 'You do not have access to the selected workspace.' }),
            { status: 403 },
          )
        : answers(r)
    world.answers = refused
    const { switcher } = await start(pages['Settings General']!.load, { workspace: null })
    const menu = switcher.findComponent({ name: 'SelectMenu' })
    expect(menu.props('open')).toBe(true)
    menu.vm.$emit('update:open', false)
    const { authFetch } = await import('@/api/authFetch')
    await authFetch('/v1/admin/anything').catch(() => undefined)
    await settle()
    expect(menu.props('open')).toBe(false)
  })

  it('a 403 for a permission does not', async () => {
    const { switcher } = await general()
    world.answers = () => new Response(JSON.stringify({ message: 'Forbidden' }), { status: 403 })
    const { authFetch } = await import('@/api/authFetch')
    await authFetch('/v1/admin/anything').catch(() => undefined)
    await settle()
    expect(switcher.findComponent({ name: 'SelectMenu' }).props('open')).toBe(false)
  })

  it('settings that could not be read cannot be saved over with the defaults', async () => {
    world.answers = (r) =>
      r.path.startsWith('/settings/general') && r.method === 'GET'
        ? new Response('{}', { status: 500 })
        : answers(r)
    const { page } = await general()
    await button(page, 'Save').trigger('click')
    await settle()
    expect(writes()).toEqual([])
  })

  it('a list of workspaces that cannot be read locks nobody out', async () => {
    const { page } = await withList(() => new Response('{}', { status: 500 }))
    expect(page.exists()).toBe(true)
  })

  it('where there are no workspaces the next page load does not wait for the list', async () => {
    world.members = []
    await start(pages['Settings General']!.load, { workspace: null })
    const arrive = hold('/tenancy/my-tenants')
    const opened = start(pages['Settings General']!.load)
    await vi.waitFor(() =>
      expect(world.asked.filter((a) => a.path === '/settings/general')).toHaveLength(2),
    )
    await arrive()
    await opened
  })
})

/** Opened with nothing selected, where the list of workspaces is answered like this. */
async function withList(list: () => Response) {
  world.listed = list
  return start(pages['Settings General']!.load, { workspace: null })
}

describe('a list of workspaces that takes longer than the page waits', () => {
  const general = (path: string) => path === '/settings/general'
  const reads = () => world.asked.filter((a) => general(a.path)).map((a) => a.tenant)
  async function openLate(list?: () => Response) {
    let arrive = async () => {}
    reset((asked) => {
      if (asked.tenant !== null || !general(asked.path)) return answers(asked)
      setTimeout(() => void arrive(), 20) // the page is open, and asks for nobody's workspace
      return answer(null, 403)
    })
    world.listed = list ?? null
    arrive = hold('/tenancy/my-tenants')
    const opened = await start(pages['Settings General']!.load, { workspace: null })
    await settle()
    return opened
  }

  it('the page reads again once it is there', async () => {
    const { page } = await openLate()
    expect(reads()).toEqual([null, A])
    expect(field(page, 'Site of Alpha')).toBeDefined()
    expect(button(page, 'Save').attributes('disabled')).toBeUndefined()
  }, 15_000)

  it('but not when it came in time', async () => {
    await start(pages['Settings General']!.load, { workspace: null })
    expect(reads()).toEqual([A])
  })

  it('nor where it names no workspace', async () => {
    await openLate(() => answer({ tenants: [] }))
    expect(reads()).toEqual([null])
  }, 15_000)
})

describe('pages that kept typed text to themselves', () => {
  const typed: [string, Parameters<typeof start>[0], Parameters<typeof start>[1], string][] = [
    ['a new style class', () => import('@/pages/settings/style-classes/new.vue'), {}, 'input'],
    [
      'a style class',
      () => import('@/pages/settings/style-classes/[id].vue'),
      { at: '/settings/style-classes/:id', path: '/settings/style-classes/c1' },
      'input',
    ],
  ]
  it.each(typed)('%s asks', async (_, load, options, input) => {
    const { pick } = await start(load, {
      ...options,
      stubs: { StyleClassEditor: true },
      workspace: B,
    })
    await pick(A)
    expect(inBody('unsaved-modal-body')).toBeNull()
    expect(world.restarts).toHaveLength(1)

    const again = await start(load, { ...options, stubs: { StyleClassEditor: true }, workspace: B })
    world.restarts = []
    await again.page.find(input).setValue('mine')
    await again.pick(A)
    expect(inBody('unsaved-modal-body')).not.toBeNull()
    expect(world.restarts).toEqual([])
  })
})
