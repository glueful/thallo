import { beforeEach, describe, expect, it, vi } from 'vitest'

const { router, tenant, access } = vi.hoisted(() => ({
  router: { push: vi.fn().mockResolvedValue(undefined) },
  tenant: {
    selectedUuid: 'tenant000001' as string | null,
    tenants: [{ uuid: 'tenant000001' }, { uuid: 'tenant000002' }],
    ensureLoaded: vi.fn().mockResolvedValue(undefined),
    switchTo: vi.fn<(uuid: string, path?: string) => Promise<void>>(),
  },
  access: { refresh: vi.fn().mockResolvedValue(undefined) },
}))

vi.mock('vue-router', () => ({ useRouter: () => router }))
vi.mock('@/stores/tenant', () => ({ useTenantStore: () => tenant }))
vi.mock('@/stores/tenancyAccess', () => ({ useTenancyAccessStore: () => access }))

import { useTenantTarget } from '@/composables/useTenantTarget'

describe('tenant target synchronization', () => {
  beforeEach(() => {
    tenant.selectedUuid = 'tenant000001'
    tenant.switchTo.mockReset().mockResolvedValue(undefined)
    access.refresh.mockClear()
    router.push.mockClear()
  })

  it('refreshes access before it navigates within the selected workspace', async () => {
    const order: string[] = []
    access.refresh.mockImplementation(async () => {
      order.push('refresh')
    })
    router.push.mockImplementation(async () => {
      order.push('navigate')
    })
    await useTenantTarget().selectThenNavigate('tenant000001', 'domains')
    expect(order).toEqual(['refresh', 'navigate'])
    expect(tenant.switchTo).not.toHaveBeenCalled()
  })

  it('another one is loaded at the page that was asked for', async () => {
    tenant.switchTo.mockReturnValue(new Promise(() => {})) // the admin is loaded again
    void useTenantTarget().selectThenNavigate('tenant000002', 'domains')
    await vi.waitFor(() =>
      expect(tenant.switchTo).toHaveBeenCalledWith(
        'tenant000002',
        '/workspaces/tenant000002/domains',
      ),
    )
    expect(router.push).not.toHaveBeenCalled()
  })

  it('goes nowhere when the user stays for unsaved edits', async () => {
    await useTenantTarget().selectThenNavigate('tenant000002', 'domains')
    expect(router.push).not.toHaveBeenCalled()
    expect(access.refresh).not.toHaveBeenCalled()
  })

  it('refuses unavailable route targets without querying or navigating', async () => {
    const target = useTenantTarget()
    expect(await target.ensureTargetSelected('tenant000009')).toBe(false)
    await target.selectThenNavigate('tenant000009', 'members')
    expect(access.refresh).not.toHaveBeenCalled()
    expect(router.push).not.toHaveBeenCalled()
  })
})
