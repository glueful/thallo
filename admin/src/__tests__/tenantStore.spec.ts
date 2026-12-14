import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useQueryCache } from '@pinia/colada'

const { authFetch } = vi.hoisted(() => ({ authFetch: vi.fn() }))
vi.mock('@/api/authFetch', () => ({ authFetch }))
vi.mock('@/runtime/config', () => ({ runtimeConfig: { apiBase: '/v1/admin' } }))

import { ApiError } from '@/api/errors'
import { useTenantStore } from '@/stores/tenant'

describe('tenant store', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    authFetch.mockReset()
    localStorage.clear()
  })

  const answered = (...uuids: string[]) =>
    authFetch.mockResolvedValue({
      data: { tenants: uuids.map((uuid) => ({ uuid, slug: uuid, name: uuid, status: 'active' })) },
    })

  it('loads the workspaces and selects the first when none is selected', async () => {
    answered('tenant000001', 'tenant000002')
    const store = useTenantStore()
    await store.ensureLoaded()
    expect(store.selectedUuid).toBe('tenant000001')
    expect(store.tenants).toHaveLength(2)
  })

  it('keeps the selected one', async () => {
    answered('tenant000001', 'tenant000002')
    const store = useTenantStore()
    store.select('tenant000002')
    await store.ensureLoaded()
    expect(store.selectedUuid).toBe('tenant000002')
  })

  it('a site without workspaces has none selected, whatever was stored', async () => {
    authFetch.mockRejectedValue(new ApiError('Not found', 404, {}, null))
    const store = useTenantStore()
    store.selectedUuid = 'tenant000001'
    await store.ensureLoaded()
    expect(store.selectedUuid).toBeNull()
  })

  it('what was read before signup selected the workspace is read again', () => {
    const invalidate = vi.spyOn(useQueryCache(), 'invalidateQueries').mockResolvedValue(undefined)
    useTenantStore().select('tenant000001')
    expect(invalidate).toHaveBeenCalledTimes(1)
  })

  it('keeps operator mode in memory and resets it at every tenant boundary', () => {
    const store = useTenantStore()
    expect(store.operatorMode).toBe(false)

    store.setOperatorMode(true)
    store.select('tenant000001')
    expect(store.operatorMode).toBe(false)

    store.setOperatorMode(true)
    store.reset()
    expect(store.operatorMode).toBe(false)
    expect(localStorage.getItem('thallo_tenant') ?? '').not.toContain('operatorMode')
  })
})
