import { test, expect, type Page, type Request } from '@playwright/test'
import {
  designPath,
  entry,
  openLayoutStage,
  openRegionsStage,
  routeWorld,
  signInAndOpen,
} from '../helpers'

// What was loaded or typed for one workspace never gets to another: the pages of the admin on a site with
// two, in a real browser, where selecting another one loads the admin again. The answers are made up, named
// after the workspace that the request was for, and every request that changes something is kept.

const ALPHA = 'tenant00000a'
const BETA = 'tenant00000b'
const NAMES: Record<string, string> = { [ALPHA]: 'Alpha', [BETA]: 'Beta' }

interface World {
  members: string[]
  /** "Beta PUT /settings/general" */
  writes: string[]
  /** The workspace of each request since the browser last asked for a page to load, or it was emptied. */
  asked: string[]
  bodies: string[]
  /** A write is answered once this is. */
  held?: Promise<void>
}

type Data = (of: string, path: string, method: string) => unknown

const setting = (value: unknown) => ({ value, default: value, overridden: false, editable: true })
const menu = (of: string) => ({
  slug: 'main',
  name: `Menu of ${of}`,
  locale: 'en',
  lock_version: 1,
  item_count: 1,
  items: [{ kind: 'url', url: '/x', labels: { en: `Link of ${of}` }, children: [] }],
})
const collection = (of: string) => ({
  name: 'books',
  label: `Books of ${of}`,
  fields: [{ name: 'title', type: 'collections.string', settings: {} }],
  accessPolicy: { read: 'scoped', write: 'scoped', delete: 'scoped' },
  fieldOrder: ['id', 'uuid', 'title', 'created_at', 'updated_at'],
})

/** What every page may ask for. */
const common: Data = (of, path) => {
  if (path === '/tenancy/access')
    return {
      access: {
        manage_platform: true,
        access_any: false,
        manage_members: true,
        manage_domains: true,
        manage_roles: true,
        manage_billing: false,
      },
    }
  if (path === '/commerce/meta') return { can_view: true, can_manage: true, currency: 'EUR' }
  if (path === '/settings/general')
    return {
      settings: {
        site_name: `Site of ${of}`,
        default_locale: 'en',
        default_per_page: 20,
        max_per_page: 100,
        cache_ttl: 60,
        scheduler_enabled: true,
        webhooks_enabled: true,
        search_enabled: false,
        homepage_entry: '',
        site_logo: '',
        site_logo_dark: '',
        site_favicon: '',
        site_preview_url: '',
        theme: 'default',
        theme_accent: 'blue',
        theme_neutral: 'slate',
        theme_radius: 'round',
        theme_font: 'sans',
        theme_font_text_family: '',
        theme_font_headings_family: '',
        theme_background: 'plain',
        theme_color_mode: 'system',
        admin_url: '',
        listing_types: [],
      },
    }
  return undefined
}

async function route(page: Page, data: Data): Promise<World> {
  const world: World = { members: [ALPHA, BETA], writes: [], asked: [], bodies: [] }
  const pathOf = (request: Request) => new URL(request.url()).pathname.replace(/^.*\/v1\/admin/, '')
  const tenantOf = (request: Request) => {
    const tenant = request.headers()['x-tenant-id']
    return tenant === undefined ? 'nobody' : NAMES[tenant]!
  }
  // A slow page still reads for its own workspace when another one is picked, up to the moment it is left.
  page.on('request', (request) => {
    if (request.isNavigationRequest() && request.frame() === page.mainFrame()) world.asked = []
    else if (request.url().includes('/v1/admin/') && pathOf(request) !== '/tenancy/my-tenants')
      world.asked.push(tenantOf(request))
  })
  await page.route('**/v1/admin/**', async (route) => {
    const request = route.request()
    const path = pathOf(request)
    const method = request.method()
    const tenant = request.headers()['x-tenant-id']
    const of = tenantOf(request)
    const answer = (body: unknown, status = 200) =>
      route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) })
    if (path === '/tenancy/my-tenants')
      return answer({
        success: true,
        data: {
          tenants: world.members.map((uuid) => ({
            uuid,
            slug: NAMES[uuid]!.toLowerCase(),
            name: NAMES[uuid],
            status: 'active',
          })),
        },
      })
    // The stage's own traffic changes nothing: a preview is a working copy.
    if (method !== 'GET' && !/\/preview(\/|$)/.test(path)) {
      world.writes.push(`${of} ${method} ${path}`)
      world.bodies.push(request.postData() ?? '')
      await world.held
    }
    if (tenant !== undefined && !world.members.includes(tenant))
      return answer({ success: false, message: 'Forbidden' }, 403)
    const given = data(of, path, method) ?? common(of, path, method)
    return given === undefined ? route.fallback() : answer({ success: true, data: given })
  })
  return world
}

interface Case {
  path: string
  ready: string
  data?: Data
  /** Opens a page that needs a world of its own. */
  open?: (page: Page) => Promise<unknown>
  edit: (page: Page) => Promise<void>
  /** The edit, as it is on the screen. */
  edited: (page: Page) => Promise<void>
  /** It is edited in a dialog over the page, switcher and all: closing that drops the edits. */
  inDialog?: true
  /** Where a switch leads, if not to the same page. */
  lands?: string
}

const filled = (selector: string, value = 'mine') => ({
  ready: selector,
  edit: (page: Page) => page.locator(selector).first().fill(value),
  edited: (page: Page) => expect(page.locator(selector).first()).toHaveValue(value),
})

/** A block put in from the Blocks tab, on a page with a stage. */
const inserted = (save: string) => ({
  edit: async (page: Page) => {
    await page.getByRole('tab', { name: 'Blocks', exact: true }).first().click()
    await page.locator('[data-test="palette-card-rich_text"]').click()
    await expect(page.locator(`[data-test="${save}"]`)).toBeEnabled()
  },
  edited: (page: Page) => expect(page.locator(`[data-test="${save}"]`)).toBeEnabled(),
})

const PAGES: Record<string, Case> = {
  'Settings General': { path: '/settings/general', ...filled('input[placeholder="Thallo"]') },
  Appearance: {
    path: '/appearance',
    ready: '[data-test="appearance-tabs"]',
    edit: async (page) => {
      await page.getByRole('tab', { name: 'Design', exact: true }).click()
      await page.locator('[data-test="theme-radius"]').click()
      await page.getByRole('option', { name: /^Sharp/ }).click()
    },
    edited: (page) => expect(page.locator('[data-test="theme-radius"]')).toContainText('Sharp'),
  },
  Navigation: {
    path: '/navigation',
    data: (of, path) => {
      if (path === '/navigation/menus') return { menus: [menu(of)] }
      return path.startsWith('/navigation/menus/main') ? menu(of) : undefined
    },
    ...filled('[data-test="tree-item-label"] input, input[data-test="tree-item-label"]'),
  },
  'Header & footer': {
    path: '/regions',
    open: openRegionsStage,
    ready: '[data-test="regions-switch-header"]',
    ...inserted('regions-save'),
  },
  'a layout': {
    path: '/layouts/entry/post',
    open: openLayoutStage,
    ready: '[data-test="layout-stage"]',
    ...inserted('layout-save'),
    lands: '/layouts',
  },
  'Commerce settings, Store': {
    path: '/commerce/settings',
    data: (of, path) =>
      path === '/commerce/settings'
        ? {
            settings: {
              'commerce.currency': setting('EUR'),
              'commerce.seller.name': setting(`Shop of ${of}`),
            },
          }
        : undefined,
    ...filled(
      '[data-test="store-expiry-input"] input, input[data-test="store-expiry-input"]',
      '77',
    ),
  },
  'Commerce settings, Invoices': {
    path: '/commerce/settings?tab=invoices',
    data: (of, path) =>
      path === '/commerce/settings'
        ? { settings: { 'commerce.invoice.footer_text': setting(`Footer of ${of}`) } }
        : undefined,
    ...filled('textarea'),
    lands: '/commerce/settings',
  },
  Payments: {
    path: '/settings/payments',
    data: (_, path) =>
      path === '/settings/payments'
        ? {
            payments_enabled: true,
            mode: 'gateway',
            default_gateway: { value: 'stripe', default: 'stripe', overridden: false },
            gateways: [
              { id: 'stripe', enabled: setting(true), secret_key: {}, webhook_secret: {} },
            ],
          }
        : undefined,
    ready: '[data-test="payments-gateway-card"]',
    edit: (page) =>
      page.locator('[data-test="payments-gateway-card"] button[role="switch"]').click(),
    edited: (page) =>
      expect(
        page.locator('[data-test="payments-gateway-card"] button[role="switch"]'),
      ).toHaveAttribute('aria-checked', 'false'),
  },
  Accounts: {
    path: '/settings/accounts',
    data: (of, path) =>
      path === '/settings/accounts'
        ? {
            pages: [{ label: `Account of ${of}`, path: '/account' }],
            after_login: `/of-${of}`,
            after_logout: null,
            suggestions: { after_login: [], after_logout: [] },
          }
        : undefined,
    ...filled(
      '[data-testid="after-login-input"] input, input[data-testid="after-login-input"]',
      '/mine',
    ),
  },
  'Signup for members': {
    path: '/settings/signup',
    data: (of, path) =>
      path === '/settings/signup'
        ? {
            settings: {
              enabled: false,
              role: 'author',
              email_channel_available: true,
              eligible_roles: ['author', of.toLowerCase()],
            },
          }
        : undefined,
    ready: '[data-testid="member-signup-toggle"]',
    edit: (page) =>
      page
        .locator('[data-testid="member-signup-toggle"]')
        .getByRole('switch')
        .or(page.locator('button[role="switch"][data-testid="member-signup-toggle"]'))
        .first()
        .click(),
    edited: (page) => expect(page.getByText('Members can sign up')).toBeVisible(),
  },
  'a block type': {
    path: '/settings/block-types/heading',
    ready: '[data-test="block-type-save"]',
    edit: (page) => page.getByRole('textbox', { name: 'Label' }).first().fill('mine'),
    edited: (page) =>
      expect(page.getByRole('textbox', { name: 'Label' }).first()).toHaveValue('mine'),
    lands: '/settings/block-types',
  },
  'a new block type': { path: '/settings/block-types/new', ...filled('form input') },
  'a content type': {
    path: '/settings/content-types/page',
    data: (of, path) =>
      path === '/content-types/page'
        ? {
            content_type: {
              slug: 'page',
              name: `Page of ${of}`,
              schema: [
                { name: 'title', type: 'string' },
                { name: 'kind', type: 'enum', enum: ['a'] },
              ],
            },
          }
        : undefined,
    ready: 'text=Page of Beta',
    edit: (page) => page.getByRole('button', { name: /Add field/ }).click(),
    edited: async (page) =>
      expect(
        await page.locator('[data-test="field-row"], [data-testid="field-row"]').count(),
      ).not.toBe(2),
    lands: '/settings/content-types',
  },
  'a new content type': { path: '/settings/content-types/new', ...filled('form input') },
  Collections: {
    path: '/collections?collection=books',
    data: (of, path) => {
      if (path === '/collections') return { collections: [collection(of)] }
      if (path === '/collections/books') return { collection: collection(of) }
      return path === '/collections/books/rows' ? { rows: [] } : undefined
    },
    ready: '[data-test="collection-data-pane"]',
    edit: async (page) => {
      await page.getByRole('button', { name: 'Edit schema' }).click()
      await page.locator('[data-test="field-row"]').first().waitFor()
      await page.locator('[data-test="add-field"]').click()
      await page.getByRole('menuitem').first().click()
    },
    edited: (page) => expect(page.locator('[data-test="field-name"]').first()).toBeVisible(),
    inDialog: true,
    lands: '/collections',
  },
  'an entry': {
    path: `/content/${entry.type}/${entry.uuid}`,
    ready: '[data-test="editor-side-tabs"]',
    edit: (page) => page.getByRole('textbox', { name: 'Title' }).fill('mine'),
    edited: (page) => expect(page.getByRole('textbox', { name: 'Title' })).toHaveValue('mine'),
    lands: `/content/${entry.type}`,
  },
  'a new style class': {
    path: '/settings/style-classes/new',
    ...filled('[data-test="style-class-name"] input, input[data-test="style-class-name"]'),
  },
  'the design of an entry': {
    path: designPath.replace('/admin', ''),
    ready: '[data-test="canvas-iframe"]',
    ...inserted('canvas-save'),
    lands: `/content/${entry.type}`,
  },
  'Theme editor': {
    path: '/templates',
    data: (of, path) => {
      if (path === '/render/templates')
        return {
          theme: 'default',
          themes: ['default'],
          templates: [{ path: 'index.twig', origin: 'db', overridden: true, updated_at: null }],
        }
      return path === '/render/templates/index.twig'
        ? { path: 'index.twig', theme: 'default', origin: 'db', source: `text of ${of}` }
        : undefined
    },
    ready: '[data-test="templates-page"]',
    edit: async (page) => {
      await page.locator('[data-test="template-item-index.twig"]').click()
      await page.locator('.cm-content').fill('mine')
    },
    edited: (page) => expect(page.locator('.cm-content')).toHaveText('mine'),
  },
}

async function pick(page: Page, name: string) {
  const switcher = page.locator('[data-testid="tenant-switcher"]')
  await switcher.click()
  await page
    .getByRole('option', { name })
    .or(page.getByRole('menuitem', { name }).or(page.getByRole('menuitemcheckbox', { name })))
    .first()
    .click()
}
const selected = (page: Page) =>
  page.evaluate(() => (JSON.parse(localStorage.getItem('thallo_tenant')!) as never)['selectedUuid'])
/** Loaded again, and not only another page of the same one. */
async function loadedAgain(page: Page) {
  await page.waitForFunction(
    (uuid) =>
      !('isOld' in window) &&
      document.readyState === 'complete' &&
      (localStorage.getItem('thallo_tenant') ?? '').includes(uuid),
    ALPHA,
  )
}
/** Some request of the admin is refused: the user was taken out of the workspace they are in. */
async function lose(page: Page, world: World) {
  world.members = [ALPHA]
  await page.evaluate(async () => {
    const { authFetch } = await import('/admin/src/api/authFetch.ts' as string)
    await authFetch('/v1/admin/anything').catch(() => undefined)
  })
}

async function openIn(page: Page, { path, ready }: Case, workspace = BETA) {
  // Out of the admin first: a page of it that is still starting stores its own workspace over this one.
  await page.route('**/outside-the-admin', (route) =>
    route.fulfill({ contentType: 'text/html', body: '<!doctype html>' }),
  )
  await page.goto('/outside-the-admin')
  await page.evaluate(
    (uuid) => localStorage.setItem('thallo_tenant', JSON.stringify({ selectedUuid: uuid })),
    workspace,
  )
  await page.goto(`/admin${path}`)
  await page.locator(ready).first().waitFor()
  await page.waitForLoadState('networkidle')
  await page.evaluate(() => Object.assign(window, { isOld: true }))
}
async function landsIn(page: Page, { path, lands }: Case, world: World) {
  await loadedAgain(page)
  await page.waitForURL((url) => url.pathname + url.search === `/admin${lands ?? path}`)
  // On a slow runner the network is also idle before the page has asked for anything.
  await expect.poll(() => world.asked.length, { timeout: 20_000 }).toBeGreaterThan(0)
  await page.waitForLoadState('networkidle')
  expect(new Set(world.asked)).toEqual(new Set(['Alpha']))
  await expect(page.locator('main, [id^="dashboard-panel"]').first()).not.toContainText('of Beta')
}

const question = (page: Page) => page.locator('[data-test="unsaved-modal-body"]')
const banner = (page: Page) => page.locator('[data-test="workspace-lost"]')

async function signIn(page: Page, shown: Case) {
  if (shown.open) await shown.open(page)
  else {
    await routeWorld(page)
    await signInAndOpen(page, '/admin/', 'a[href="/admin/media"]', 'the admin')
  }
  return route(page, shown.data ?? (() => undefined))
}

for (const [name, shown] of Object.entries(PAGES)) {
  test(`${name}: another workspace never gets what was loaded or typed for this one`, async ({
    page,
  }) => {
    test.setTimeout(120_000) // it loads the admin nine times
    const world = await signIn(page, shown)

    await test.step('by hand, untouched: starts afresh without a question', async () => {
      await openIn(page, shown)
      await pick(page, 'Alpha')
      await expect(question(page)).toBeHidden()
      await landsIn(page, shown, world)
    })

    await test.step('by hand, with edits: asks; staying keeps them, leaving drops them', async () => {
      await openIn(page, shown)
      if (shown.inDialog) return
      await shown.edit(page)
      await pick(page, 'Alpha')
      await expect(question(page)).toBeVisible()
      await page.locator('[data-test="unsaved-keep"]').click()
      await expect(question(page)).toBeHidden()
      await shown.edited(page)
      expect(await selected(page)).toBe(BETA)
      await pick(page, 'Alpha')
      await page.locator('[data-test="unsaved-discard"]').click()
      await landsIn(page, shown, world)
    })

    await test.step('lost, untouched: says why, and starts afresh when the user goes on', async () => {
      await openIn(page, shown)
      await lose(page, world)
      await expect(banner(page)).toContainText('“Beta”')
      await page.locator('[data-test="workspace-go-on"]').click()
      await landsIn(page, shown, world)
      world.members = [ALPHA, BETA]
    })

    await test.step('lost, with edits: they stay until the user goes on', async () => {
      await openIn(page, shown)
      await shown.edit(page)
      await lose(page, world)
      await expect(banner(page)).toContainText('“Beta”')
      await shown.edited(page)
      await page.waitForTimeout(1_500) // whatever the page saves or reads by itself
      await shown.edited(page)
      if (shown.inDialog) {
        await expect(
          page.locator('[data-slot="viewport"]').getByText('copy what you need'),
        ).toBeVisible()
        await page.getByRole('dialog').getByRole('button', { name: 'Close' }).first().click()
      }
      await page.locator('[data-test="workspace-go-on"]').click()
      await landsIn(page, shown, world)
    })

    expect(world.writes.filter((write) => !write.startsWith('Beta'))).toEqual([])
  })
}

const general = PAGES['Settings General']!

test('a save that is under way is answered first, and stays where it belongs', async ({ page }) => {
  const world = await signIn(page, general)
  await openIn(page, general)
  await general.edit(page)
  // Held until it is let go below: a fixed delay runs out before the clicks do on a slow runner.
  let letGo = () => {}
  world.held = new Promise<void>((resolve) => (letGo = resolve))
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await pick(page, 'Alpha')
  await page.locator('[data-test="unsaved-discard"]').click()
  await page.waitForTimeout(500)
  expect(await page.evaluate(() => 'isOld' in window)).toBe(true) // it still waits
  letGo()
  await loadedAgain(page)
  expect(world.writes).toEqual(['Beta PUT /settings/general'])
})

test('a save that is refused because the workspace is lost keeps what was typed', async ({
  page,
}) => {
  const world = await signIn(page, general)
  await openIn(page, general)
  await general.edit(page)
  world.members = [ALPHA]
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(banner(page)).toContainText('“Beta”')
  await general.edited(page)
  await page.getByRole('button', { name: 'Save', exact: true }).click() // and again
  await page.waitForTimeout(500)
  await general.edited(page)
  expect(new Set(world.writes)).toEqual(new Set(['Beta PUT /settings/general']))
})

test('what the page before would send later is not sent', async ({ page }) => {
  const world = await signIn(page, general)
  await openIn(page, general)
  // The next page is slow to come, so the old one lives on for a while.
  await page.route('**/admin/settings/general', async (route) => {
    await new Promise((later) => setTimeout(later, 1_500))
    await route.continue()
  })
  await page.evaluate(async () => {
    const { authFetch } = await import('/admin/src/api/authFetch.ts' as string)
    for (const after of [100, 400, 900])
      setTimeout(() => void authFetch('/v1/admin/late', { method: 'POST', body: '{}' }), after)
  })
  await pick(page, 'Alpha')
  await landsIn(page, general, world)
  expect(world.writes.filter((write) => !write.startsWith('Beta'))).toEqual([])
})

test('Back leads to a page that works, for the workspace that is selected now', async ({
  page,
}) => {
  const world = await signIn(page, general)
  await openIn(page, { ...general, path: '/settings/languages', ready: 'h1' })
  await page.evaluate(() => Object.assign(window, { isOld: true }))
  await page.getByRole('link', { name: 'Media' }).first().click()
  await page.waitForURL('**/admin/media')
  await pick(page, 'Alpha')
  await loadedAgain(page)
  world.asked = []
  await page.goBack()
  await page.waitForURL('**/admin/settings/languages')
  await expect.poll(() => world.asked.length).toBeGreaterThan(0)
  await page.waitForLoadState('networkidle')
  expect(new Set(world.asked)).toEqual(new Set(['Alpha']))
})

for (const [from, to] of [
  [`/workspaces/${BETA}/members`, `/workspaces/${ALPHA}/members`],
  [`/workspaces/${BETA}/domains`, `/workspaces/${ALPHA}/domains`],
  ['/workspaces', '/workspaces'],
  ['/users?user=user00000001', '/users?user=user00000001'],
  ['/utilities/health', '/utilities/health'],
  ['/settings/email', '/settings/email'],
  ['/commerce/products/prod00000001', '/commerce/products'],
  ['/commerce/orders/order0000001', '/commerce/orders'],
  ['/media', '/media'],
] as const) {
  test(`switching on ${from.replace(BETA, 'Beta')} leads to ${to.replace(ALPHA, 'Alpha')}`, async ({
    page,
  }) => {
    const shown = { ...general, path: from, ready: '[data-testid="tenant-switcher"]', lands: to }
    const world = await signIn(page, shown)
    await openIn(page, shown)
    await pick(page, 'Alpha')
    await expect(question(page)).toBeHidden()
    await landsIn(page, shown, world)
    await expect(page.getByText('Workspace unavailable')).toBeHidden()
  })
}

test('a site with one workspace notices nothing', async ({ page }) => {
  const world = await signIn(page, general)
  world.members = [BETA]
  await openIn(page, general)
  await expect(page.locator('[data-testid="tenant-switcher"]')).toHaveCount(0)
  await general.edit(page)
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await expect.poll(() => world.writes).toEqual(['Beta PUT /settings/general'])
  await page.waitForLoadState('networkidle')
  expect(await page.evaluate(() => 'isOld' in window)).toBe(true)
  await expect(question(page)).toBeHidden()
  await expect(banner(page)).toBeHidden()
})

// PHP sends a draft without fields as a list, and need not keep the order in which they were typed.
for (const [name, path] of [
  ['the entry editor', `/content/${entry.type}/${entry.uuid}`],
  ['Design', designPath.replace('/admin', '')],
])
  for (const fields of [[], { body: [], title: 'x' }])
    test(`${name} with ${JSON.stringify(fields)} does not ask when nothing was changed`, async ({
      page,
    }) => {
      const shown: Case = {
        ...general,
        path: path!,
        ready: '[data-testid="tenant-switcher"]',
        lands: `/content/${entry.type}`,
        data: (_, path, method) =>
          method === 'GET' && /\/draft\/\w+$/.test(path)
            ? { draft: { fields, lock_version: 1 } }
            : undefined,
      }
      const world = await signIn(page, shown)
      await openIn(page, shown)
      await page.waitForTimeout(1_000)
      await pick(page, 'Alpha')
      await expect(question(page)).toBeHidden()
      await landsIn(page, shown, world)
    })

test('opened by signing in, a page asks for its data once the workspace is known', async ({
  page,
}) => {
  const world = await signIn(page, {
    ...general,
    open: async (page) => {
      await routeWorld(page)
    },
  })
  await page.goto('/admin/settings/general')
  await page.locator('input[type="email"]').fill('proofs@thallo.test')
  await page.locator('input[type="password"]').fill('builder-proofs')
  await page.locator('button[type="submit"]').click()
  await expect(page.locator(general.ready).first()).toHaveValue('Site of Alpha')
  expect(page.url()).toContain('/admin/settings/general')
  expect(world.asked.filter((of) => of !== 'Alpha')).toEqual([])
})

test('a workspace that refuses its operator opens the switcher', async ({ page }) => {
  await signIn(page, general)
  await page.route('**/v1/admin/settings/general', (route) =>
    route.fulfill({
      status: 403,
      contentType: 'application/json',
      body: JSON.stringify({ message: 'You do not have access to the selected workspace.' }),
    }),
  )
  await openIn(page, { ...general, ready: '[data-testid="tenant-switcher"]' })
  await page.getByRole('option', { name: 'Alpha' }).click()
  await loadedAgain(page)
})
