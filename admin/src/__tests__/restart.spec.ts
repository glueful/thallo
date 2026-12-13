// Where the admin goes when it is loaded again for another workspace: with the addresses of the real pages.
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { routes } from 'vue-router/auto-routes'
import {
  HERE,
  leaveNote,
  nowOpening,
  placeIn,
  restart,
  restartWith,
  takeNote,
} from '@/runtime/restart'

const session = vi.hoisted(() => ({ isAuthenticated: true, persistNow: vi.fn() }))
vi.mock('@/stores/session', () => ({ useSessionStore: () => session }))

const router = createRouter({ history: createMemoryHistory(), routes })
const exists = (path: string) => router.resolve(path).matched.length > 0
const place = (path: string, workspace: string | null = 'b') =>
  placeIn(router.resolve(path), workspace, exists)

describe('the place of a page in another workspace', () => {
  it.each([
    ['/', '/'],
    ['/settings/general', '/settings/general'],
    ['/templates?path=index.twig', '/templates'],
    ['/collections?collection=books', '/collections'],
    ['/commerce/orders?status=paid&page=3', '/commerce/orders'],
    // one thing: the list that it is in
    ['/content/post/entry0000001', '/content/post'],
    ['/content/post/entry0000001/design/en', '/content/post'],
    ['/commerce/products/prod00000001', '/commerce/products'],
    ['/commerce/products/new', '/commerce/products/new'],
    ['/commerce/orders/order0000001', '/commerce/orders'],
    ['/settings/block-types/hero', '/settings/block-types'],
    ['/settings/content-types/post', '/settings/content-types'],
    ['/layouts/entry/post', '/layouts'],
    // about the workspace itself
    ['/workspaces/a/members', '/workspaces/b/members'],
    ['/workspaces/a/domains', '/workspaces/b/domains'],
    ['/workspaces/a/roles', '/workspaces/b/roles'],
    ['/workspaces', '/workspaces'],
    // the same in every workspace
    ['/users?user=u1', '/users?user=u1'],
    ['/roles-permissions', '/roles-permissions'],
  ])('%s: %s', (from, to) => expect(place(from)).toBe(to))

  it('is never an address that no page has', () => {
    const missing: string[] = []
    for (const route of router.getRoutes()) {
      const to = place(route.path.replace(/:\w+(\([^)]*\))?[?*+]?/g, 'x'))
      if (!exists(to)) missing.push(route.path)
    }
    expect(missing).toEqual([])
  })

  it('of a workspace page is the list when no workspace is left', () =>
    expect(place('/workspaces/a/members', null)).toBe('/workspaces'))
})

it('a note is said once', () => {
  leaveNote('gone')
  expect(takeNote()).toBe('gone')
  expect(takeNote()).toBeNull()
})

describe('loading the admin again', () => {
  const browser = () => {
    const win = {
      addEventListener: vi.fn(),
      location: { replace: vi.fn(), reload: vi.fn() },
    }
    vi.stubGlobal('window', win)
    return win
  }
  afterEach(() => nowOpening(null))

  it('waits until a token that was just renewed is stored', async () => {
    const { location } = browser()
    restartWith(router)
    let stored = () => {}
    session.persistNow.mockReturnValue(new Promise<void>((done) => (stored = done)))
    const done = restart('b', '/media')
    await Promise.resolve()
    expect(location.replace).not.toHaveBeenCalled()
    stored()
    await done
    expect(location.replace).toHaveBeenCalledWith('/media')
  })

  it('a page that the browser kept is loaded again when it is shown, and only then', async () => {
    const { location, addEventListener } = browser()
    restartWith(router)
    await restart('b', '/media')
    const [event, shown] = addEventListener.mock.calls[0]!
    expect(event).toBe('pageshow')
    shown({ persisted: false })
    expect(location.reload).not.toHaveBeenCalled()
    shown({ persisted: true })
    expect(location.reload).toHaveBeenCalledTimes(1)
  })

  it('here is the address that is being opened, where one is', async () => {
    const { location } = browser()
    restartWith(router)
    nowOpening('/settings/general?x=1')
    await restart('b', HERE)
    expect(location.replace).toHaveBeenCalledWith('/settings/general?x=1')
  })
})
