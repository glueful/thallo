// A 403 usually means the selected workspace is no longer the user's, so it is let go. The theme routes also
// answer 403 to somebody who may not change the themes all workspaces share: their workspace is fine, and
// letting it go would send the next save to another live site.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { FakeUpload, refusal } from './helpers/themeServer'

const stores = vi.hoisted(() => ({
  session: { accessToken: 'token', refresh: vi.fn(), clear: vi.fn() },
  tenant: {
    selectedUuid: 'tenant00000b' as string | null,
    operatorMode: false,
    clearSelection: vi.fn(),
    ensureLoaded: vi.fn(),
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
  const told = vi.fn()
  beforeEach(() => {
    setActivePinia(createPinia())
    stores.tenant.selectedUuid = 'tenant00000b'
    stores.tenant.clearSelection.mockReset()
    stores.tenant.ensureLoaded.mockReset().mockResolvedValue(undefined)
    told.mockReset()
    window.addEventListener('tenant-switch-required', told, { once: true })
  })

  it('that refuses the themes keeps the workspace', async () => {
    await send(notTheirs()).catch(() => undefined)
    expect(stores.tenant.clearSelection).not.toHaveBeenCalled()
    expect(told).not.toHaveBeenCalled()
  })

  it.each([
    ['any other', lost],
    ['one with no JSON', () => new Response('<h1>403</h1>', { status: 403 })],
  ])('%s lets the workspace go', async (_name, answer) => {
    await send(answer()).catch(() => undefined)
    expect(stores.tenant.clearSelection).toHaveBeenCalledTimes(1)
    expect(stores.tenant.ensureLoaded).toHaveBeenCalledWith(true)
    expect(told).toHaveBeenCalledTimes(1)
  })
})
