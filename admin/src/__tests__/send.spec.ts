// The rule that keeps one workspace's content out of another (api/send.ts), for every way a request is sent.
import { readFileSync, readdirSync } from 'node:fs'
import { join, relative } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { FakeUpload } from './helpers/themeServer'

const B = 'tenant00000b'
const stores = vi.hoisted(() => ({
  session: { accessToken: 'token', refresh: vi.fn(), clear: vi.fn() },
  tenant: { selectedUuid: 'tenant00000b', operatorMode: false, ensureLoaded: vi.fn() },
}))
vi.mock('@/stores/session', () => ({ useSessionStore: () => stores.session }))
vi.mock('@/stores/tenant', () => ({ useTenantStore: () => stores.tenant }))

const server = vi.fn<(input: string | Request, init?: RequestInit) => Promise<Response>>()
const ok = () =>
  new Response('{"success":true,"data":{}}', { headers: { 'content-type': 'application/json' } })
const sentFor = () =>
  server.mock.calls.map(([input, init]) =>
    new Headers(input instanceof Request ? input.headers : init?.headers).get('X-Tenant-Id'),
  )

/** Each with its modules anew: a page that was closed stays closed. */
const ways: [string, () => Promise<unknown>][] = [
  [
    'the typed client',
    async () => (await import('@/api/client')).client.PUT('/settings/general', { body: {} }),
  ],
  [
    'the client for full paths',
    async () => (await import('@/api/client')).core.POST('/v1/auth/logout' as never, {} as never),
  ],
  [
    'authFetch',
    async () => (await import('@/api/authFetch')).authFetch('/v1/admin/x', { method: 'POST' }),
  ],
  [
    'the upload of an import file',
    async () =>
      (await import('@/queries/importExport')).uploadImportFile(new File(['x'], 'a.json')),
  ],
]

beforeEach(() => {
  setActivePinia(createPinia())
  stores.session.refresh.mockReset().mockResolvedValue(true)
  stores.tenant.selectedUuid = B
  server.mockReset().mockImplementation(async () => ok())
  vi.stubGlobal('fetch', server)
})

describe.each(ways)('%s', (_name, write) => {
  it('names the selected workspace', async () => {
    await write().catch(() => undefined)
    expect(sentFor()).toEqual([B])
  })

  it('sends nothing once the page is closed, and says nothing either', async () => {
    const { closePage } = await import('@/api/send')
    closePage()
    const ended = vi.fn()
    void write().then(ended, ended)
    await new Promise((later) => setTimeout(later, 20))
    expect(server).not.toHaveBeenCalled()
    expect(ended).not.toHaveBeenCalled()
  })
})

describe('what is sent once more', () => {
  it('with a new access token is not sent when the page was closed meanwhile', async () => {
    const { closePage } = await import('@/api/send')
    const { client } = await import('@/api/client')
    server.mockImplementation(async () => new Response('{}', { status: 401 }))
    stores.session.refresh.mockImplementation(async () => {
      closePage()
      stores.tenant.selectedUuid = 'tenant00000a'
      return true
    })
    void client.PUT('/settings/general', { body: {} })
    await vi.waitFor(() => expect(stores.session.refresh).toHaveBeenCalled())
    await new Promise((later) => setTimeout(later, 20))
    expect(sentFor()).toEqual([B])
  })

  it('a theme is not copied a second time', async () => {
    const { closePage } = await import('@/api/send')
    const { signedIn } = await import('@/api/signedIn')
    const { copyTheme } = await import('@/queries/themes')
    server.mockImplementation(async () => new Response('{}', { status: 401 }))
    stores.session.refresh.mockImplementation(async () => {
      closePage()
      return true
    })
    void signedIn(() => copyTheme('token', false))
    await vi.waitFor(() => expect(stores.session.refresh).toHaveBeenCalled())
    await new Promise((later) => setTimeout(later, 20))
    expect(sentFor()).toEqual([B])
  })
})

describe('the upload of a theme', () => {
  beforeEach(() => {
    vi.stubGlobal('XMLHttpRequest', FakeUpload)
    FakeUpload.all = []
  })
  it('names the selected workspace, and is waited for', async () => {
    const { writesAnswered } = await import('@/api/send')
    const { uploadTheme } = await import('@/queries/themes')
    uploadTheme(new File(['x'], 'a.zip'), () => undefined).done.catch(() => undefined)
    await vi.waitFor(() => expect(FakeUpload.last?.sent).toBeTruthy())
    expect(FakeUpload.last.headers['X-Tenant-Id']).toBe(B)
    const answered = vi.fn()
    void writesAnswered().then(answered)
    await new Promise((later) => setTimeout(later, 20))
    expect(answered).not.toHaveBeenCalled()
    await FakeUpload.last.answer(ok())
    await vi.waitFor(() => expect(answered).toHaveBeenCalled())
  })
  it('does not start once the page is closed', async () => {
    const { closePage } = await import('@/api/send')
    const { uploadTheme } = await import('@/queries/themes')
    closePage()
    uploadTheme(new File(['x'], 'a.zip'), () => undefined).done.catch(() => undefined)
    await new Promise((later) => setTimeout(later, 20))
    expect(FakeUpload.all).toEqual([])
  })
})

describe('writesAnswered()', () => {
  it('waits for a save of several steps to its end, and not for a page that only reads', async () => {
    const { send, writesAnswered } = await import('@/api/send')
    const letGo: (() => void)[] = []
    server.mockImplementation(() => new Promise((yes) => letGo.push(() => yes(ok()))))
    void send('/v1/admin/read')
    await writesAnswered() // nothing is written

    const steps = (async () => {
      await send('/v1/admin/a', { method: 'DELETE' })
      await send('/v1/admin/b')
      await send('/v1/admin/c', { method: 'POST' })
    })()
    const answered = vi.fn()
    void writesAnswered().then(answered)
    for (let n = 1; n <= 3; n++) {
      await vi.waitFor(() => expect(letGo.length).toBe(n + 1))
      expect(answered).not.toHaveBeenCalled()
      letGo[n]!()
      letGo[0]!()
      await new Promise((later) => setTimeout(later, 5))
    }
    await steps
    await vi.waitFor(() => expect(answered).toHaveBeenCalled())
  })

  it('does not wait for ever', async () => {
    const { send, writesAnswered } = await import('@/api/send')
    server.mockImplementation(() => new Promise(() => {}))
    vi.useFakeTimers()
    try {
      void send('/v1/admin/a', { method: 'PUT' })
      const answered = vi.fn()
      void writesAnswered().then(answered)
      await vi.advanceTimersByTimeAsync(4_000)
      expect(answered).not.toHaveBeenCalled()
      await vi.advanceTimersByTimeAsync(2_000)
      expect(answered).toHaveBeenCalled()
    } finally {
      vi.useRealTimers()
    }
  })
})

describe('no other way out', () => {
  // A way of sending that is named here does not need the rule: say why.
  const allowed: Record<string, string[]> = {
    'api/send.ts': ['fetch('], // the rule itself
    'queries/themes.ts': ['new XMLHttpRequest'], // through track(), as tested above
    'runtime/config.ts': ['fetch('], // reads, before anybody is signed in
  }
  const sends =
    /(?<![\w.$'"`])(?:(?:window|globalThis|self)\.)?fetch\(|new XMLHttpRequest|\.sendBeacon\(|new WebSocket|new EventSource|\baxios\b|\$fetch\(/g
  const src = join(__dirname, '..')
  const files = (dir: string): string[] =>
    readdirSync(dir, { withFileTypes: true }).flatMap((file) => {
      if (file.isDirectory()) return file.name === '__tests__' ? [] : files(join(dir, file.name))
      return /\.(ts|vue)$/.test(file.name) ? [join(dir, file.name)] : []
    })
  const code = (path: string) =>
    readFileSync(path, 'utf8')
      .replace(/\/\*[\s\S]*?\*\//g, '')
      .replace(/(^|\s)\/\/.*$/gm, '')

  it('is in the code of the admin', () => {
    const found: Record<string, string[]> = {}
    for (const path of files(src)) {
      const hits = code(path).match(sends)
      if (hits) found[relative(src, path)] = [...new Set(hits)]
    }
    expect(found).toEqual(allowed)
  })

  it('and every typed client sends through it', () => {
    for (const path of files(src)) {
      for (const made of code(path).match(/createClient<[^>]*>\([^)]*\)/g) ?? [])
        expect(made, relative(src, path)).toContain('fetch: send')
    }
  })
})
