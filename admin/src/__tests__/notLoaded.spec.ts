// A form whose values could not be read holds defaults. Saved, they would replace what is stored.
// Not here: an entry and its design. They send the draft's lock version, and the server refuses a wrong one.
import { describe, expect, it } from 'vitest'
import type { Component } from 'vue'
import { config } from '@vue/test-utils'
import { B, answer, hold, reset, settle, start, writes } from './helpers/workspaces'

const failures: Record<string, () => Response> = {
  'a 404': () => answer(null, 404),
  'a 500': () => answer(null, 500),
  offline: () => {
    throw new TypeError('Failed to fetch')
  },
}

interface Case {
  /** What is said beside Save. Without: the page itself says it, or shows no form. */
  says?: string
  load: () => Promise<{ default: Component }>
  at?: string
  path?: string
  props?: Record<string, unknown>
  stubs?: Record<string, boolean>
}
const forms: Record<string, Case> = {
  'Settings General': {
    says: 'These settings',
    load: () => import('@/pages/settings/general/index.vue'),
  },
  Appearance: { says: 'These settings', load: () => import('@/pages/appearance/index.vue') },
  Email: { says: 'These settings', load: () => import('@/pages/settings/email/index.vue') },
  Accounts: { says: 'These settings', load: () => import('@/pages/settings/accounts/index.vue') },
  'Signup for members': { load: () => import('@/pages/settings/signup/index.vue') },
  Payments: { load: () => import('@/pages/settings/payments.vue') },
  Profile: { says: 'Your profile', load: () => import('@/pages/account/profile.vue') },
  Navigation: { load: () => import('@/pages/navigation/index.vue') },
  'Commerce settings, Store': {
    load: () => import('@/pages/commerce/settings/components/StorePanel.vue'),
    props: { canManage: true },
  },
  'Commerce settings, Invoices': {
    load: () => import('@/pages/commerce/settings/components/InvoicesPanel.vue'),
    props: { canManage: true },
  },
  'Commerce settings, Marketplace': {
    load: () => import('@/pages/commerce/settings/components/MarketplacePanel.vue'),
    props: { canManage: true },
  },
  'a block type': {
    load: () => import('@/pages/settings/block-types/[slug].vue'),
    at: '/settings/block-types/:slug',
    path: '/settings/block-types/hero',
  },
  'a content type': {
    load: () => import('@/pages/settings/content-types/[slug].vue'),
    at: '/settings/content-types/:slug',
    path: '/settings/content-types/post',
  },
  'a style class': {
    load: () => import('@/pages/settings/style-classes/[id].vue'),
    at: '/settings/style-classes/:id',
    path: '/settings/style-classes/c1',
  },
  'a collection': {
    says: 'This collection',
    load: () => import('@/pages/collections/components/CollectionEditSlideover.vue'),
    props: { open: true, name: 'books' },
  },
  'the SEO of an entry': {
    says: 'These settings',
    load: () => import('@/pages/content/[type]/[uuid]/components/SeoPanel.vue'),
    props: { uuid: 'e1', locale: 'en', enabled: true },
  },
  'the permissions of a role': {
    says: 'These permissions',
    load: () => import('@/pages/roles-permissions/components/RolePermissionsEditor.vue'),
    props: { role: { uuid: 'r1', name: 'Editor' } },
  },
  'the permissions of a user': {
    load: () => import('@/pages/users/components/UserPermissionsTab.vue'),
    props: { user: { uuid: 'u1' } },
  },
}

// Nuxt UI's tooltip needs the provider that UApp gives.
config.global.stubs = { ...config.global.stubs, Tooltip: { template: '<div><slot /></div>' } }

describe.each(Object.entries(forms))(
  '%s that did not load',
  (_, { load, at, path, props, stubs, says }) => {
    it.each(Object.entries(failures))('cannot be saved: %s', async (_, failure) => {
      reset(({ method }) => (method === 'GET' ? failure() : {}))
      const page = props
        ? async () => {
            const { default: Form } = await load()
            const { h } = await import('vue')
            return { default: { render: () => h(Form, props) } }
          }
        : load
      await start(page, { at, path, stubs, workspace: B })
      await settle()
      const said = [...document.querySelectorAll('[data-test="not-loaded"]')].map((e) =>
        e.textContent?.trim(),
      )
      expect(said).toEqual(says ? [`${says} could not be loaded. Open the page again.`] : [])
      // Wherever the buttons are: a dialog is not inside the page.
      for (const button of document.querySelectorAll<HTMLElement>('button'))
        if (/^(Save|Publish|Update)/.test(button.textContent?.trim() || button.ariaLabel || ''))
          button.click()
      await settle()
      // Asking for a preview, which Appearance does, stores nothing.
      expect(writes().filter((w) => !w.path.includes('preview'))).toEqual([])
    })
  },
)

it('nothing is said while it is loading, nor once it is there', async () => {
  reset(() => ({ site_name: 'Beta' }))
  const arrive = hold('/settings/general')
  await start(forms['Settings General']!.load, { workspace: B })
  const said = () => document.querySelector('[data-test="not-loaded"]')
  expect(said()).toBeNull()
  await arrive()
  expect(said()).toBeNull()
})

it('a block type whose list did not load is not called unknown', async () => {
  reset(() => answer(null, 500))
  const { load, at, path } = forms['a block type']!
  const { page } = await start(load, { at, path, workspace: B })
  expect(page.text()).not.toContain('Unknown block type')
  expect(page.text()).toContain('could not be loaded. Open the page again.')
})
