import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { encryptData, decryptData } from '@/plugins/pinia-persist-plugin'

// The API client captures `fetch` when it is created: stub it before the store (and client) load.
const fetch = vi.fn()
vi.stubGlobal('fetch', fetch)
const { SESSION_PERSIST_KEY, SESSION_PERSIST_SECRET, useSessionStore } =
  await import('@/stores/session')
const realNavigator = globalThis.navigator

// Several admin tabs share one signed-in session through localStorage. Refresh tokens are one-time:
// a tab that refreshes with a token another tab already used makes the server revoke the whole
// session, signing every tab out. These tests stand two stores (two Pinia instances) over the one
// localStorage, as two tabs.

const user = { uuid: 'u1', email: 'a@b.c' }

async function persisted(): Promise<Record<string, unknown> | null> {
  const raw = localStorage.getItem(SESSION_PERSIST_KEY)
  return raw === null ? null : JSON.parse(await decryptData(raw, SESSION_PERSIST_SECRET))
}

async function persist(access: string, refresh: string): Promise<string> {
  const blob = await encryptData(
    JSON.stringify({ accessToken: access, refreshToken: refresh, user }),
    SESSION_PERSIST_SECRET,
  )
  localStorage.setItem(SESSION_PERSIST_KEY, blob)
  return blob
}

function tab() {
  setActivePinia(createPinia())
  return useSessionStore()
}

function rotation(next: string) {
  return new Response(JSON.stringify({ access_token: `a-${next}`, refresh_token: next, user }), {
    status: 200,
  })
}

/** navigator.locks for one page: requests on a name run one after another. */
function stubLocks() {
  const tails = new Map<string, Promise<unknown>>()
  Object.defineProperty(globalThis, 'navigator', {
    configurable: true,
    value: Object.assign(Object.create(realNavigator), {
      locks: {
        request: (name: string, fn: () => Promise<unknown>) => {
          const run = (tails.get(name) ?? Promise.resolve()).then(fn)
          tails.set(
            name,
            run.catch(() => undefined),
          )
          return run
        },
      },
    }),
  })
}

describe('session refresh across tabs', () => {
  beforeEach(() => {
    localStorage.clear()
    fetch.mockReset()
  })
  afterEach(() => {
    Object.defineProperty(globalThis, 'navigator', { configurable: true, value: realNavigator })
  })

  it('adopts the tokens another tab already refreshed instead of replaying a used one', async () => {
    const b = tab()
    b.setSession('a-r1', 'r1', user)
    await persist('a-r2', 'r2') // tab A has rotated r1 into r2

    expect(await b.refresh()).toBe(true)

    expect(fetch).not.toHaveBeenCalled()
    expect(b.accessToken).toBe('a-r2')
    expect(b.refreshToken).toBe('r2')
  })

  it('saves the rotated tokens before the refresh resolves, for the other tabs', async () => {
    const a = tab()
    a.setSession('a-r1', 'r1', user)
    await persist('a-r1', 'r1')
    fetch.mockResolvedValue(rotation('r2'))

    await a.refresh()

    expect(await persisted()).toMatchObject({ accessToken: 'a-r2', refreshToken: 'r2' })
  })

  it('two tabs refreshing at once send the refresh token once, and both stay signed in', async () => {
    stubLocks()
    await persist('a-r1', 'r1')
    const a = tab()
    a.setSession('a-r1', 'r1', user)
    const b = tab()
    b.setSession('a-r1', 'r1', user)
    const used = new Set<string>()
    fetch.mockImplementation(async (req: Request) => {
      const { refresh_token: token } = await req.clone().json()
      if (used.has(token)) return new Response('{}', { status: 401 }) // a replay revokes the session
      used.add(token)
      return rotation(`${token}-next`)
    })

    const [okA, okB] = await Promise.all([a.refresh(), b.refresh()])

    expect([okA, okB]).toEqual([true, true])
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(b.refreshToken).toBe(a.refreshToken)
  })

  it('takes up the tokens another tab saves, so it never holds a used one', async () => {
    const b = tab()
    b.setSession('a-r1', 'r1', user)
    const blob = await persist('a-r2', 'r2')

    window.dispatchEvent(new StorageEvent('storage', { key: SESSION_PERSIST_KEY, newValue: blob }))
    await vi.waitFor(() => expect(b.refreshToken).toBe('r2'))

    expect(b.accessToken).toBe('a-r2')
  })
})
