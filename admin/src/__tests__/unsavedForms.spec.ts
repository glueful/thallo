// Forms inside a page say that they were edited, until they are saved.
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { Component } from 'vue'
import { createPinia, setActivePinia } from 'pinia'
import { PiniaColada } from '@pinia/colada'
import { flushPromises, mount } from '@vue/test-utils'

vi.mock('@/stores/session', () => ({ useSessionStore: () => ({ accessToken: 'token' }) }))
vi.mock('@/composables/useNotify', () => ({
  useNotify: () => ({ success: vi.fn(), error: vi.fn(), warning: vi.fn() }),
}))

const draft = {
  uuid: 'd1',
  email: 'a@b.test',
  customer_name: 'Ann',
  phone_display: null,
  user_uuid: null,
  draft_revision: 1,
  fulfillment_mode: 'delivery',
  addresses: { shipping: { name: 'Ann' } },
  shipping_method: null,
}
const user = { uuid: 'u1', username: 'ann', email: 'a@b.test', status: 'active', roles: [] }

const forms: [string, () => Promise<{ default: Component }>, Record<string, unknown>, string][] = [
  [
    'the customer of a draft order',
    () => import('@/pages/commerce/orders/components/DraftCustomerCard.vue'),
    { draft, canAttachUser: false },
    'Save',
  ],
  [
    'the fulfillment of a draft order',
    () => import('@/pages/commerce/orders/components/DraftFulfillmentCard.vue'),
    { draft },
    'Save',
  ],
  [
    'the details of a user',
    () => import('@/pages/users/components/UserDetailsForm.vue'),
    { user },
    'form',
  ],
  [
    'the docs source',
    () => import('@/components/docs-sync/DocsSyncForm.vue'),
    { source: null, contentTypes: [] },
    'form',
  ],
]

describe.each(forms)('%s', (_, load, props, save) => {
  beforeEach(() => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response(JSON.stringify({ success: true, data: { draft } }))),
    )
  })

  it('is unsaved from the first edit until it is saved', async () => {
    const pinia = createPinia()
    setActivePinia(pinia)
    const { default: Form } = await load()
    const { unsaved } = await import('@/composables/useUnsaved')
    const wrapper = mount(Form, { props, global: { plugins: [pinia, PiniaColada] } })
    await flushPromises()
    expect(unsaved()).toEqual([])
    const input = wrapper.findAll('input').find((i) => i.attributes('type') !== 'radio')!
    await input.setValue('mine@b.test')
    expect(unsaved()).toHaveLength(1)
    if (save === 'form') await wrapper.find('form').trigger('submit')
    else
      await wrapper
        .findAll('button')
        .find((b) => b.text().startsWith(save))!
        .trigger('click')
    await vi.waitFor(() => expect(unsaved()).toEqual([]))
    wrapper.unmount()
  })
})
