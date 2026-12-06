import { describe, it, expect, vi, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { mount } from '@vue/test-utils'
import { ref } from 'vue'

vi.mock('@/queries/apiKeys', async (importOriginal) => ({
  ...(await importOriginal<object>()),
  useApiKeyMutations: () => ({
    rotate: { mutateAsync: vi.fn(), isLoading: ref(false) },
    revoke: { mutateAsync: vi.fn(), isLoading: ref(false) },
    updateScopes: { mutateAsync: vi.fn(), isLoading: ref(false) },
  }),
}))
vi.mock('@/composables/useNotify', () => ({
  useNotify: () => ({ success: vi.fn(), error: vi.fn() }),
}))

import ApiKeyDetailPane from '@/pages/developers/api-keys/components/ApiKeyDetailPane.vue'
import type { ApiKey } from '@/queries/apiKeys'

const key = (over: Partial<ApiKey>): ApiKey =>
  ({
    uuid: 'key000000001',
    name: 'Website',
    key_prefix: 'gf_live_ab',
    status: 'active',
    scopes: [],
    allowed_ips: [],
    tenant_uuid: null,
    tenant_name: null,
    ...over,
  }) as unknown as ApiKey

function workspace(item: ApiKey): string {
  const wrapper = mount(ApiKeyDetailPane, { props: { item } })
  return wrapper.get('[data-test="api-key-workspace"]').text()
}

describe('an API key’s workspace', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it('is shown, never offered for change', () => {
    const wrapper = mount(ApiKeyDetailPane, {
      props: { item: key({ tenant_uuid: 'wsA000000001', tenant_name: 'Shop A' }) },
    })
    expect(wrapper.get('[data-test="api-key-workspace"]').text()).toBe('Shop A')
    expect(wrapper.text()).toContain('A key’s workspace can’t be changed')
    expect(wrapper.find('[aria-label="Save workspace binding"]').exists()).toBe(false)
  })

  it('names an unbound key, a deleted workspace and a key waiting for workspaces', () => {
    expect(workspace(key({}))).toBe('Unbound')
    expect(workspace(key({ tenant_uuid: 'gone00000001' }))).toBe('Deleted workspace (gone00000001)')
    expect(
      workspace(
        key({ tenant_uuid: 'store0000001', tenant_name: 'My store', tenant_pending: true }),
      ),
    ).toBe('My store, once workspaces are turned on')
  })
})
