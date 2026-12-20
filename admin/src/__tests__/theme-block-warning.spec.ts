import { describe, it, expect, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { PiniaColada } from '@pinia/colada'
import { createMemoryHistory, createRouter } from 'vue-router'

const authFetch = vi.fn()
vi.mock('@/api/authFetch', () => ({ authFetch: (...a: unknown[]) => authFetch(...a) }))
vi.mock('@/runtime/config', () => ({ runtimeConfig: { apiBase: '/v1/admin' } }))

import ThemeBlockWarning from '@/components/ThemeBlockWarning.vue'

const conflict = {
  block: 'shop_tile',
  with: "This site's Shop tile block",
  why: 'Its field title is a number here.',
  solve:
    'Change or delete this block in Settings › Block types, or choose another theme on the Appearance page.',
}

async function mountAt(path = '/') {
  const stub = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: stub },
      { path: '/settings/block-types', component: stub },
      { path: '/appearance', component: stub },
    ],
  })
  await router.push(path)
  const wrapper = mount(ThemeBlockWarning, {
    global: {
      plugins: [createPinia(), PiniaColada, router],
      stubs: {
        UIcon: true,
        UButton: { props: ['to', 'label'], template: '<a :href="to">{{ label }}</a>' },
      },
    },
  })
  await flushPromises()
  return { wrapper, router }
}

describe('ThemeBlockWarning', () => {
  it('names each conflict, why and how to solve it, with links to both pages and no close', async () => {
    authFetch.mockResolvedValue({ data: { conflicts: [conflict] } })
    const { wrapper } = await mountAt()
    expect(authFetch.mock.calls[0][0]).toBe('/v1/admin/block-types/theme-warning')
    const text = wrapper.get('[data-test="theme-block-conflict"]').text()
    expect(text).toContain('shop_tile')
    expect(text).toContain("This site's Shop tile block")
    expect(text).toContain(conflict.why)
    expect(text).toContain(conflict.solve)
    const links = wrapper.findAll('a').map((a) => a.attributes('href'))
    expect(links).toEqual(['/settings/block-types', '/appearance'])
    expect(wrapper.text()).not.toMatch(/dismiss|close/i)
  })

  it('shows nothing when there is no conflict', async () => {
    authFetch.mockResolvedValue({ data: { conflicts: [] } })
    const { wrapper } = await mountAt()
    expect(wrapper.find('[data-test="theme-block-warning"]').exists()).toBe(false)
  })

  it('shows nothing to a user the request is refused to', async () => {
    authFetch.mockImplementation(async () => {
      throw Object.assign(new Error('Forbidden'), { status: 403 })
    })
    const { wrapper, router } = await mountAt()
    expect(wrapper.find('[data-test="theme-block-warning"]').exists()).toBe(false)
    // Refused once, it is not asked again on every page.
    await router.push('/appearance')
    await flushPromises()
    expect(authFetch).toHaveBeenCalledTimes(1)
  })

  it('is gone on the next page once it is solved', async () => {
    authFetch.mockResolvedValueOnce({ data: { conflicts: [conflict] } })
    const { wrapper, router } = await mountAt()
    expect(wrapper.find('[data-test="theme-block-warning"]').exists()).toBe(true)
    authFetch.mockResolvedValue({ data: { conflicts: [] } })
    await router.push('/settings/block-types')
    await flushPromises()
    expect(wrapper.find('[data-test="theme-block-warning"]').exists()).toBe(false)
  })

  it('with nothing to warn of, asks again on a page change at most once a minute', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    try {
      authFetch.mockResolvedValue({ data: { conflicts: [] } })
      const { router } = await mountAt()
      await router.push('/appearance')
      await flushPromises()
      expect(authFetch).toHaveBeenCalledTimes(1)
      vi.setSystemTime(Date.now() + 61_000)
      await router.push('/settings/block-types')
      await flushPromises()
      expect(authFetch).toHaveBeenCalledTimes(2)
    } finally {
      vi.useRealTimers()
    }
  })

  it('shows two conflicts of one block both', async () => {
    const second = { ...conflict, why: 'Its field image is required here.' }
    authFetch.mockResolvedValue({ data: { conflicts: [conflict, second] } })
    const { wrapper } = await mountAt()
    const lines = wrapper.findAll('[data-test="theme-block-conflict"]').map((p) => p.text())
    expect(lines).toHaveLength(2)
    expect(lines[1]).toContain(second.why)
  })

  it('words a problem in the theme itself as the theme’s, not as a clash', async () => {
    const broken = {
      block: 'blocks/bad.json',
      with: "The theme's blocks/bad.json",
      why: 'Not JSON.',
      solve: "Ask the theme's maker for a version that fixes this.",
      site: false,
    }
    authFetch.mockResolvedValue({ data: { conflicts: [broken] } })
    const { wrapper } = await mountAt()
    const text = wrapper.get('[data-test="theme-block-conflict"]').text()
    expect(text).toBe(
      "The theme's blocks/bad.json: Not JSON. Ask the theme's maker for a version that fixes this.",
    )
  })
})
