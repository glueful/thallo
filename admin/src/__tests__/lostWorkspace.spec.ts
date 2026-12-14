// After a 403 the workspaces of the user are read again: the selected one may be lost. The theme routes also
// answer 403 to somebody who may not change the themes all workspaces share: their workspace is fine.
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { FakeUpload, refusal } from './helpers/themeServer'

const stores = vi.hoisted(() => ({
  session: { accessToken: 'token', refresh: vi.fn(), clear: vi.fn() },
  tenant: {
    selectedUuid: 'tenant00000b' as string | null,
    operatorMode: false,
    ensureLoaded: vi.fn(),
    refuse: vi.fn(),
  },
}))
vi.mock('@/stores/session', () => ({ useSessionStore: () => stores.session }))
vi.mock('@/stores/tenant', () => ({ useTenantStore: () => stores.tenant }))

import { createPinia, setActivePinia } from 'pinia'
import { authFetch } from '@/api/authFetch'
import { client } from '@/api/client'
import { uploadTheme } from '@/queries/themes'

const notTheirs = () => refusal(403, 'forbidden', 'You may not change the themes.')
const lost = () =>
  new Response(JSON.stringify({ success: false, error: { details: { code: 'FORBIDDEN' } } }), {
    status: 403,
    headers: { 'content-type': 'application/json' },
  })

const ways: [string, (answer: Response) => Promise<unknown>][] = [
  [
    'authFetch',
    (answer) => {
      vi.stubGlobal('fetch', vi.fn().mockResolvedValue(answer))
      return authFetch('/v1/admin/render/themes/duplicate/review', { method: 'POST', body: '{}' })
    },
  ],
  [
    'the typed client',
    (answer) =>
      client.GET('/render/themes', {
        baseUrl: 'http://localhost/v1/admin',
        fetch: async () => answer,
      }),
  ],
  [
    'an upload',
    async (answer) => {
      vi.stubGlobal('XMLHttpRequest', FakeUpload)
      FakeUpload.all = []
      const { done } = uploadTheme(new File(['x'], 'a.zip'), () => undefined)
      const ended = done.catch(() => undefined)
      await vi.waitFor(() => expect(FakeUpload.last?.sent).toBeTruthy())
      await FakeUpload.last.answer(answer)
      return ended
    },
  ],
]

describe.each(ways)('a 403 to %s', (_, send) => {
  beforeEach(() => {
    setActivePinia(createPinia())
    stores.tenant.selectedUuid = 'tenant00000b'
    stores.tenant.ensureLoaded.mockReset().mockResolvedValue(undefined)
  })

  it('that refuses the themes asks nothing', async () => {
    await send(notTheirs()).catch(() => undefined)
    expect(stores.tenant.ensureLoaded).not.toHaveBeenCalled()
  })

  it.each([
    ['any other', lost],
    ['one with no JSON', () => new Response('<h1>403</h1>', { status: 403 })],
  ])('%s looks whether the workspace is lost', async (_name, answer) => {
    await send(answer()).catch(() => undefined)
    expect(stores.tenant.ensureLoaded).toHaveBeenCalledWith(true)
    expect(stores.tenant.selectedUuid).toBe('tenant00000b')
  })
})

describe('a 403 for the workspace itself', () => {
  // As the server words it. It has no code for it, so a new wording has to be known here.
  const php = readFileSync(
    join(__dirname, '../../../core/src/Http/Middleware/AdminTenantBindingMiddleware.php'),
    'utf8',
  )
  const said = [...php.matchAll(/forbidden\('([^']+ selected workspace[^']*)'\)/g)].map(
    (m) => m[1]!,
  )

  it('is known by what the server says', async () => {
    expect(said).toContain('You do not have access to the selected workspace.')
    expect(php).toContain("forbidden('The selected workspace is unavailable.')")
    const all = [
      ...said,
      'The selected workspace is unavailable.',
      'Access to this tenant is denied',
    ]
    for (const message of all) {
      stores.tenant.refuse.mockClear()
      vi.stubGlobal(
        'fetch',
        vi.fn(
          async () => new Response(JSON.stringify({ success: false, message }), { status: 403 }),
        ),
      )
      await authFetch('/v1/admin/x').catch(() => undefined)
      expect(stores.tenant.refuse, message).toHaveBeenCalledTimes(1)
    }
  })
})
