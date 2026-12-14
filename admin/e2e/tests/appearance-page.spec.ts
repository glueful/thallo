import { test, expect, type Page } from '@playwright/test'
import { readFileSync } from 'node:fs'
import { rm } from 'node:fs/promises'
import { resolve } from 'node:path'
import { fixture, openDesignPage, signInAndOpen } from '../helpers'
import { routeSite, startSite, START_TIMEOUT, type Site } from '../site'

/** Opens an Appearance tab by its label (appearance tabs spec §2). */
async function openTab(page: Page, name: string) {
  await page
    .locator('[data-test="appearance-tabs"]')
    .getByRole('tab', { name, exact: true })
    .click()
}

// Site › Appearance, in a real browser: reached from the Site group in the sidebar, it shows how the
// site looks — theme colours, design, logos — and a change is saved with ITS OWN keys only, so it
// can never write a stale copy of Settings › General's settings back. General, in turn, points here.
const SETTINGS = {
  site_name: 'Proofs',
  site_preview_url: '',
  default_locale: 'en',
  default_per_page: 20,
  max_per_page: 100,
  cache_ttl: 60,
  scheduler_enabled: true,
  webhooks_enabled: true,
  search_enabled: false,
  homepage_entry: 'homeentry001',
  site_logo: '',
  site_logo_dark: '',
  site_favicon: '',
  theme: 'default',
  theme_accent: 'blue',
  theme_neutral: 'slate',
  theme_radius: 'round',
  theme_font: 'sans',
  theme_font_body: '',
  theme_font_display: '',
  theme_background: 'plain',
  // The server always answers with the effective mode; without it the form's own default reads
  // as an unsaved change on the Design tab.
  theme_color_mode: 'system',
  admin_url: '',
  listing_types: [],
}

/** Pictures of the page in both modes, for whoever asks for them: SHOTS is the folder. */
async function shot(page: Page, name: string): Promise<void> {
  if (!process.env.SHOTS) return
  const isDark = () => page.evaluate(() => document.documentElement.classList.contains('dark'))
  const before = await isDark()
  for (const mode of ['light', 'dark']) {
    await page.evaluate(
      (dark) => document.documentElement.classList.toggle('dark', dark),
      mode === 'dark',
    )
    await page.waitForTimeout(400) // the colours fade
    const { width } = page.viewportSize()!
    await page.screenshot({ path: resolve(process.env.SHOTS, `${name}-${width}-${mode}.png`) })
  }
  await page.evaluate((dark) => document.documentElement.classList.toggle('dark', dark), before)
}

/** The preview mint: records what look was asked for, and answers with a page to frame. */
async function routePreview(page: Page): Promise<Record<string, unknown>[]> {
  const looks: Record<string, unknown>[] = []
  await page.route('**/v1/admin/entries/*/preview/*', (route) => {
    looks.push(route.request().postDataJSON() as Record<string, unknown>)
    return route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: { token: 't', theme_url: `/_preview/look${looks.length}` },
      }),
    })
  })
  return looks
}

async function routeSettings(page: Page): Promise<Record<string, unknown>[]> {
  const saves: Record<string, unknown>[] = []
  await page.route('**/v1/admin/settings/general', (route) => {
    if (route.request().method() === 'PUT') {
      saves.push(route.request().postDataJSON() as Record<string, unknown>)
    }
    return route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({ success: true, data: { settings: SETTINGS } }),
    })
  })
  return saves
}

test('Appearance is in the Site group, and saves only its own settings', async ({ page }) => {
  await openDesignPage(page) // signs in
  const saves = await routeSettings(page)
  const looks = await routePreview(page)
  await page.goto('/admin/appearance')
  const tabs = page.locator('[data-test="appearance-tabs"]')
  await expect(tabs).toBeVisible({ timeout: 20_000 })
  // The tabs, in order. This harness serves no theme list, so Theme is hidden and Colours opens
  // (the gallery test below serves one and opens on Theme).
  await expect(tabs.getByRole('tab')).toHaveText([
    'Colours',
    'Design',
    'Typefaces',
    'Logos & site icon',
  ])
  await expect(page.locator('[data-test="theme-colors-card"]')).toBeVisible()
  // The sidebar lists it in the Site group, first among the pages that shape the site. (The
  // harness opens with the sidebar collapsed to icons, and the group folded.)
  await page.getByRole('button', { name: 'Expand sidebar' }).click()
  const appearanceLink = page.getByRole('link', { name: 'Appearance', exact: true })
  if (!(await appearanceLink.isVisible())) {
    await page.getByRole('button', { name: 'Site', exact: true }).click()
  }
  await expect(appearanceLink).toBeVisible()
  const siteLinks = await page
    .locator('a[href="/admin/appearance"], a[href="/admin/regions"], a[href="/admin/templates"]')
    .evaluateAll((links) => links.map((a) => a.getAttribute('href')))
  expect(siteLinks[0]).toBe('/admin/appearance')

  // Choose another corner style and save.
  await openTab(page, 'Design')
  await page.locator('[data-test="theme-radius"]').click()
  await page.getByRole('option', { name: /^Sharp/ }).click()
  // The preview frames the homepage with the PENDING look: asked for again once the choice settled,
  // with the new corners, and nothing saved yet.
  await expect.poll(() => looks.at(-1)?.radius).toBe('sharp')
  expect(looks.at(-1)).toEqual({
    accent: 'blue',
    neutral: 'slate',
    radius: 'sharp',
    font: 'sans',
    background: 'plain',
  })
  await expect(page.locator('[data-test="appearance-preview-frame"]')).toHaveAttribute(
    'src',
    `/_preview/look${looks.length}`,
  )
  expect(saves).toEqual([])

  // The Tablet preview is a tablet to the page inside it: 768px of viewport, not 768px of frame.
  const previewFrame = page.locator('[data-test="appearance-preview-frame"]')
  await page.locator('[data-test="appearance-preview-tablet"]').click()
  await expect.poll(() => previewFrame.evaluate((el) => el.clientWidth)).toBe(768)
  await page.locator('[data-test="appearance-preview-mobile"]').click()
  await expect.poll(() => previewFrame.evaluate((el) => el.clientWidth)).toBe(390)

  await page.locator('[data-test="appearance-save"]').click()
  await expect.poll(() => saves.length).toBe(1)
  expect(saves[0]).toEqual({
    theme: 'default',
    theme_accent: 'blue',
    theme_neutral: 'slate',
    theme_radius: 'sharp',
    theme_font: 'sans',
    theme_font_text_family: '',
    theme_font_headings_family: '',
    theme_background: 'plain',
    theme_color_mode: 'system',
    site_logo: '',
    site_logo_dark: '',
    site_favicon: '',
  })
})

test('the theme gallery shows each theme, and choosing one previews it before it is saved', async ({
  page,
}) => {
  await openDesignPage(page)
  const saves = await routeSettings(page)
  const looks = await routePreview(page)
  const card = (name: string, more: Record<string, unknown>) => ({
    name,
    title: name,
    version: null,
    description: null,
    author: null,
    tags: [],
    colors: null,
    screenshot_url: null,
    ...more,
  })
  await page.route('**/v1/admin/render/themes', (route) =>
    route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: {
          themes: ['default', 'aurora'],
          active: 'default',
          cards: [
            card('default', {
              title: 'Default',
              version: '1.0.0',
              author: 'Thallo',
              screenshot_url: '/_thallo/theme-screenshot/default?v=1',
            }),
            card('aurora', {
              colors: { background: '#0b1020', text: '#ffffff', accent: '#7c3aed' },
            }),
          ],
        },
      }),
    }),
  )
  // The REAL screenshot the default theme ships, served as the site serves it.
  await page.route('**/_thallo/theme-screenshot/default*', (route) =>
    route.fulfill({
      contentType: 'image/jpeg',
      body: readFileSync(
        resolve(__dirname, '../../../packages/thallo-render/themes/default/screenshot.jpg'),
      ),
    }),
  )
  await page.goto('/admin/appearance')

  const live = page.getByRole('radio', { name: /Default/ })
  await expect(live).toBeVisible({ timeout: 20_000 })
  await expect(live).toBeChecked()
  await expect(live.locator('[data-test="theme-live"]')).toBeVisible()
  // The screenshot really loaded and fills its 4:3 frame.
  const shot = live.locator('img')
  await expect.poll(() => shot.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(1200)
  const frame = await shot.evaluate((img) => {
    const r = img.getBoundingClientRect()
    return r.width / r.height
  })
  expect(frame).toBeCloseTo(4 / 3, 1)

  // A theme with no screenshot is drawn in its own colours, never blank.
  const aurora = page.getByRole('radio', { name: /aurora/ })
  const drawn = aurora.locator('[data-test="theme-thumbnail-drawn"]')
  await expect(drawn).toBeVisible()
  expect(await drawn.evaluate((el) => getComputedStyle(el).backgroundColor)).toBe('rgb(11, 16, 32)')

  // Two cards side by side in the settings column, neither overflowing it.
  const [a, b] = await Promise.all([live.boundingBox(), aurora.boundingBox()])
  expect(a!.y).toBeCloseTo(b!.y, 0)
  expect(b!.x).toBeGreaterThan(a!.x + a!.width - 1)

  // Choosing it is only a choice: the preview is asked for THAT theme, and nothing is saved.
  await aurora.click()
  await expect(aurora).toBeChecked()
  await expect(aurora.locator('[data-test="theme-pending"]')).toBeVisible()
  await expect.poll(() => looks.at(-1)?.theme).toBe('aurora')
  expect(saves).toEqual([])
  // The keyboard moves the choice back, as in any radio group.
  await page.keyboard.press('ArrowLeft')
  await expect(live).toBeChecked()
  await expect(live).toBeFocused()

  await aurora.click()
  await page.locator('[data-test="appearance-save"]').click()
  await expect.poll(() => saves.length).toBe(1)
  expect(saves[0]).toMatchObject({ theme: 'aurora' })
})

test('a brand colour says how it will read, and the site’s own font shows itself', async ({
  page,
}) => {
  await openDesignPage(page)
  const saves = await routeSettings(page)
  const looks = await routePreview(page)
  // The site's own font is the library family the fixture build read from a real variable .woff2
  // (block typeface plan Task 11); its file is served back from its media URL as the site serves it.
  const FONT = readFileSync(resolve(__dirname, '../../../tests/fixtures/fonts/variable.woff2'))
  const family = (
    JSON.parse(fixture('api/fonts.json')) as {
      data: { families: { id: string; kind: string; removed: boolean; faces: { url: string }[] }[] }
    }
  ).data.families.find((f) => f.kind === 'uploaded' && !f.removed)!
  await page.route(`**${family.faces[0]!.url}*`, (route) =>
    route.fulfill({ contentType: 'font/woff2', body: FONT }),
  )
  await page.goto('/admin/appearance')
  await expect(page.locator('[data-test="appearance-tabs"]')).toBeVisible({ timeout: 20_000 })
  await openTab(page, 'Colours')

  // ── The brand colour ──
  await page.locator('[data-test="theme-accent"]').click()
  await page.getByRole('option', { name: 'Brand colour…' }).click()
  const hex = page.getByLabel('Brand colour, as a hex')
  await expect(hex).toHaveValue('#3b82f6') // starts from the colour the site has now
  await hex.fill('#facc15')
  const report = page.locator('[data-test="brand-report"]')
  await expect(report).toContainText('black text')
  await expect(page.locator('[data-test="brand-report-text"]')).toHaveAttribute(
    'data-level',
    'poor',
  )
  // The sample IS the button a visitor gets: the colour, with the ink the site will use.
  const sample = page.locator('[data-test="brand-sample"]')
  expect(await sample.evaluate((el) => getComputedStyle(el).backgroundColor)).toBe(
    'rgb(250, 204, 21)',
  )
  expect(await sample.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(0, 0, 0)')
  await hex.fill('#1e3a')
  await expect(page.locator('[data-test="brand-hex-error"]')).toBeVisible()
  await hex.fill('#1e3a8a')
  await expect(report).toContainText('white text')
  await expect.poll(() => looks.at(-1)?.accent).toBe('#1e3a8a') // previewed, not saved
  expect(saves).toEqual([])

  // ── The site's own font ──
  await openTab(page, 'Typefaces')
  await page.locator('[data-test="theme-font"]').click()
  await page.getByRole('option', { name: /^Custom/ }).click()
  await expect(page.locator('[data-test="custom-fonts"]')).toBeVisible()
  const option = page.locator(
    `[data-test="font-family-text"] [data-test="family-option-${family.id}"]`,
  )
  await option.click()
  await expect(option).toHaveAttribute('aria-pressed', 'true')
  // The option is really set in the family's face: the browser loaded it from the media URL.
  await expect
    .poll(() => page.evaluate((id) => document.fonts.check(`16px "thallo-font-${id}"`), family.id))
    .toBe(true)
  expect(await option.evaluate((el) => getComputedStyle(el).fontFamily)).toContain(
    `thallo-font-${family.id}`,
  )
  await expect.poll(() => looks.at(-1)?.font_text_family).toBe(family.id)
  expect(looks.at(-1)).toMatchObject({ font: 'custom', font_headings_family: 'none' })

  await page.locator('[data-test="appearance-save"]').click()
  await expect.poll(() => saves.length).toBe(1)
  expect(saves[0]).toMatchObject({
    theme_accent: '#1e3a8a',
    theme_font: 'custom',
    theme_font_text_family: family.id,
    theme_font_headings_family: '',
  })
})

test('Settings › General no longer holds the appearance cards, and links to where they went', async ({
  page,
}) => {
  await openDesignPage(page)
  await routeSettings(page)
  await page.goto('/admin/settings/general')
  const pointer = page.locator('[data-test="appearance-pointer"]')
  await expect(pointer).toBeVisible({ timeout: 20_000 })
  await expect(page.locator('[data-test="theme-colors-card"]')).toHaveCount(0)
  await pointer.getByRole('link').click()
  await expect(page).toHaveURL(/\/admin\/appearance$/)
  await expect(page.locator('[data-test="appearance-tabs"]')).toBeVisible()
})

test('a link can open Appearance on a tab, and the tab is kept in the address', async ({
  page,
}) => {
  await openDesignPage(page)
  await routeSettings(page)
  await routePreview(page)
  await page.goto('/admin/appearance?tab=colours')
  await expect(page.locator('[data-test="theme-colors-card"]')).toBeVisible({ timeout: 20_000 })
  await openTab(page, 'Logos & site icon')
  await expect(page).toHaveURL(/\/admin\/appearance\?tab=logos$/)
  await expect(page.locator('[data-test="logos-card"]')).toBeVisible()
  await openTab(page, 'Design')
  await expect(page).toHaveURL(/\/admin\/appearance\?tab=design$/)
  // Each choice is a history entry: Back steps through the tabs, Forward returns.
  await page.goBack()
  await expect(page).toHaveURL(/\?tab=logos$/)
  await expect(page.locator('[data-test="logos-card"]')).toBeVisible()
  await page.goBack()
  await expect(page.locator('[data-test="theme-colors-card"]')).toBeVisible()
  await page.goForward()
  await expect(page.locator('[data-test="logos-card"]')).toBeVisible()
  await expect(page.locator('[data-test="theme-colors-card"]')).toBeHidden()
})

test('the tabs are reachable by keyboard and each panel is labelled by its tab', async ({
  page,
}) => {
  await openDesignPage(page)
  await routeSettings(page)
  await routePreview(page)
  await page.goto('/admin/appearance?tab=colours')
  const tabs = page.locator('[data-test="appearance-tabs"]')
  const colours = tabs.getByRole('tab', { name: 'Colours', exact: true })
  await colours.focus()
  await page.keyboard.press('ArrowRight')
  await expect(tabs.getByRole('tab', { name: 'Design', exact: true })).toBeFocused()
  await page.keyboard.press('Enter')
  await expect(page.getByRole('tabpanel', { name: 'Design' })).toBeVisible()
})

test('a brand colour can be added and saved without an id, and the next save names the id it got', async ({
  page,
}) => {
  await openDesignPage(page)
  await routePreview(page)
  // The server's stored list, as the save answers it: the colours this save committed, at the next
  // revision (brand colour list plan ruling 13).
  let stored = '{"revision":2,"colors":[{"id":1,"name":"Gold","hex":"#8a6a2a"}],"removed":[]}'
  const saves: Record<string, unknown>[] = []
  await page.route('**/v1/admin/settings/general', (route) => {
    if (route.request().method() === 'PUT') {
      const body = route.request().postDataJSON() as Record<string, unknown>
      saves.push(body)
      const sent = JSON.parse(String(body.theme_brand_colors)) as {
        base: number
        colors: Array<{ id?: number; name: string; hex: string }>
      }
      let next = 2
      stored = JSON.stringify({
        revision: sent.base + 1,
        colors: sent.colors.map((c) => ({ id: c.id ?? next++, name: c.name, hex: c.hex })),
        removed: [],
      })
    }
    return route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: { settings: { ...SETTINGS, theme_brand_colors: stored } },
      }),
    })
  })
  await page.goto('/admin/appearance?tab=colours')
  const list = page.locator('[data-test="brand-colors"]')
  await expect(list).toBeVisible({ timeout: 20_000 })
  await expect(page.locator('[data-test="brand-count"]')).toHaveText('1 of 3')

  await page.locator('[data-test="brand-add"]').click()
  await list.getByLabel('New colour name').fill('Sky')
  await list.locator('[data-test$="-hex"] input').last().fill('#38bdf8')
  await page.locator('[data-test="appearance-save"]').click()
  await expect.poll(() => saves.length).toBe(1)
  expect(JSON.parse(String(saves[0]!.theme_brand_colors))).toEqual({
    base: 2,
    colors: [
      { id: 1, name: 'Gold', hex: '#8a6a2a' },
      { name: 'Sky', hex: '#38bdf8' },
    ],
  })

  // The save answered with id 2: the row has it now, and the next save edits from revision 3.
  await page.locator('[data-test="brand-row-2-name"]').fill('Sky blue')
  await page.locator('[data-test="appearance-save"]').click()
  await expect.poll(() => saves.length).toBe(2)
  expect(JSON.parse(String(saves[1]!.theme_brand_colors))).toEqual({
    base: 3,
    colors: [
      { id: 1, name: 'Gold', hex: '#8a6a2a' },
      { id: 2, name: 'Sky blue', hex: '#38bdf8' },
    ],
  })
})

/** The themes, as the server lists them, for a proof that has none behind it. */
async function routeThemes(page: Page, themes: { name: string; title: string }[]) {
  await page.route('**/v1/admin/render/themes', (route) =>
    route.fulfill({
      contentType: 'application/json',
      body: JSON.stringify({
        success: true,
        data: {
          themes: themes.map((theme) => theme.name),
          active: themes[0]!.name,
          cards: themes.map((theme) => ({
            version: null,
            description: null,
            author: null,
            tags: [],
            colors: { background: '#f5f1e8', text: '#1f2937', accent: '#0f766e' },
            screenshot_url: null,
            ...theme,
          })),
        },
      }),
    }),
  )
}

const at = (page: Page, name: string) => page.locator(`[data-test="${name}"]`)

test('the list of what a theme hides can be reached, read and answered by keyboard, on a phone too', async ({
  page,
}) => {
  await openDesignPage(page)
  await routePreview(page)
  await routeThemes(page, [
    { name: 'default', title: 'Default' },
    { name: 'aurora', title: 'Aurora' },
  ])
  const place = (source: string, title: string | null, link: string | null, more = {}) => ({
    source,
    id: `${source}${title}`,
    locale: source.startsWith('entry') ? 'en' : null,
    blocks: ['Opening hours'],
    seen: true,
    scheduled_for: null,
    title,
    link,
    ...more,
  })
  const pages = Array.from({ length: 52 }, (_, i) =>
    place('entry_published', `Shop ${i + 1}`, `/content/page/shop${i + 1}?locale=en`),
  )
  const places = [
    place('entry_published', 'About us', '/content/page/about0000001?locale=en', {
      blocks: ['Opening hours', 'Price list with a rather long name'],
    }),
    place('entry_published', 'À propos de nous', '/content/page/about0000001?locale=fr', {
      locale: 'fr',
    }),
    place('layout', 'Post', '/layouts/entry/post'),
    place('region', 'Footer', '/regions'),
    ...pages,
    place('entry_draft', 'Winter sale', '/content/page/winter000001?locale=en', {
      scheduled_for: '2030-01-01T09:30:00Z',
    }),
    place('entry_draft', 'Ideas', '/content/page/ideas0000001?locale=en', { seen: false }),
    place('saved_section', 'Contact box', null, { seen: false }),
  ]
  const loss = (more: Record<string, unknown> = {}) => ({
    search: 'search000001',
    complete: true,
    progress: 100,
    asks: true,
    blocks: { hours: 'Opening hours', prices: 'Price list with a rather long name' },
    totals: { seen: places.length - 2, drafts: 1, saved_sections: 1 },
    rows: places.slice(0, 50),
    rows_hidden: 0,
    ...more,
  })
  const saves: Record<string, unknown>[] = []
  await page.route('**/v1/admin/settings/general', (route) => {
    const isSave = route.request().method() === 'PUT'
    if (isSave) saves.push(route.request().postDataJSON() as Record<string, unknown>)
    if (!isSave || saves.at(-1)!.hide_blocks) {
      return route.fulfill({ json: { success: true, data: { settings: SETTINGS } } })
    }
    return route.fulfill({
      status: 409,
      json: {
        success: false,
        message: 'Nothing was saved yet.',
        error: {
          code: 409,
          details: {
            code: 'CONTENT_WOULD_DISAPPEAR',
            loss: loss({ complete: false, progress: 35, rows: [] }),
          },
        },
      },
    })
  })
  let finish = () => {}
  const isFound = new Promise<void>((done) => (finish = done))
  await page.route('**/v1/admin/content-loss/*/continue', async (route) => {
    await isFound
    await route.fulfill({ json: { success: true, data: { loss: loss() } } })
  })
  await page.route('**/v1/admin/content-loss/*?*', (route) => {
    const offset = Number(new URL(route.request().url()).searchParams.get('offset'))
    return route.fulfill({
      json: { success: true, data: { loss: loss({ rows: places.slice(offset) }) } },
    })
  })
  await page.route('**/i18n/locales', (route) =>
    route.fulfill({
      json: {
        success: true,
        data: {
          locales: [
            { code: 'en', name: 'English', enabled: true, is_default: true, direction: 'ltr' },
            { code: 'fr', name: 'French', enabled: true, is_default: false, direction: 'ltr' },
          ],
        },
      },
    }),
  )

  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/admin/appearance')
  await at(page, 'theme-option-aurora').click()
  // Saved from another tab: the list opens the Theme tab, and the focus is on it.
  await openTab(page, 'Design')
  await at(page, 'appearance-save').click()
  const notice = at(page, 'content-loss')
  await expect(notice).toBeFocused()
  await expect(notice).toBeInViewport()
  await expect(notice.getByRole('progressbar')).toHaveAttribute('aria-valuenow', '35')
  await expect(at(page, 'appearance-save')).toBeDisabled()
  await shot(page, 'searching')

  finish()
  await expect(notice.getByRole('listitem')).toHaveCount(50)
  await at(page, 'content-loss-all').click()
  await expect(notice.getByRole('listitem')).toHaveCount(places.length)
  await expect(notice).toBeFocused()
  // Nothing of it is wider than the phone.
  expect(await notice.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true)
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(
    true,
  )
  await shot(page, 'list')
  await page.setViewportSize({ width: 1280, height: 900 })
  await shot(page, 'list')

  // From another tab, the save bar leads back to it.
  await openTab(page, 'Design')
  await at(page, 'content-loss-show').click()
  await expect(notice).toBeFocused()
  const tick = page.getByRole('checkbox', { name: 'Hide these blocks from visitors' })
  await expect(tick).not.toBeChecked()
  await tick.focus()
  await page.keyboard.press('Space')
  await expect(tick).toBeChecked()
  await at(page, 'appearance-save').click()
  await expect(notice).toHaveCount(0)
  expect(saves).toHaveLength(2)
  expect(saves[1]).toEqual({ ...saves[0], hide_blocks: 'search000001' })
})

test.describe('a theme that does not show a block of a published page', () => {
  let site: Site<{ shows: string; hides: string; mark: string }>
  let stop: (() => Promise<void>) | undefined
  // One real site, one proof of it at a time.
  test.describe.configure({ mode: 'serial', timeout: 180_000 })
  test.beforeAll(async () => {
    test.setTimeout(START_TIMEOUT)
    ;({ site, stop } = await startSite('blocks'))
  })
  test.afterAll(async () => {
    // The script takes away the themes it made, and not the version that one of them was replaced by here.
    if (site) {
      const installed = resolve(__dirname, '../../../themes/.installed', site.shows)
      await rm(installed, { recursive: true, force: true })
      await rm(`${installed}.json`, { force: true })
    }
    await stop?.()
  })

  test('is saved once the list is confirmed, and the old theme brings the block back', async ({
    page,
  }) => {
    const slow = expect.configure({ timeout: 60_000 })
    const visitorsSee = async () => (await page.request.get(`${site.url}/`)).text()
    const save = async () => {
      await at(page, 'appearance-save').click()
      await slow(page.getByText('Appearance saved', { exact: true }).first()).toBeVisible()
    }
    await routeSite(page, site)
    await signInAndOpen(page, '/admin/appearance', '[data-test="theme-card"]', 'Appearance')
    expect(await visitorsSee()).toContain(site.mark)

    // Saving it is refused with the page that would lose its block.
    await at(page, `theme-option-${site.hides}`).click()
    await at(page, 'appearance-save').click()
    const notice = at(page, 'content-loss')
    await slow(notice).toContainText('This theme does not show the “Card” block.')
    const link = notice.getByRole('link', { name: 'About us' }).first()
    await expect(link).toHaveAttribute('target', '_blank')
    await expect(link).toHaveAttribute('href', /^\/admin\/content\/pfrep\/[^/]+\?locale=en$/)
    await expect(notice).toContainText('not visible to visitors now (1)')
    await expect(at(page, 'appearance-save')).toBeDisabled()
    expect(await visitorsSee()).toContain(site.mark)

    await page.getByRole('checkbox', { name: 'Hide these blocks from visitors' }).click()
    await save()
    await expect(notice).toHaveCount(0)
    const hidden = await visitorsSee()
    expect(hidden).toContain('About us')
    expect(hidden).not.toContain(site.mark)

    // And back, in one press: nothing disappears by that.
    await page.reload()
    await slow(at(page, `theme-option-${site.hides}`)).toHaveAttribute('aria-checked', 'true')
    await at(page, `theme-option-${site.shows}`).click()
    await save()
    await expect(notice).toHaveCount(0)
    expect(await visitorsSee()).toContain(site.mark)
  })
  test('takes the place of the live one once the list is confirmed, and Restore previous undoes it', async ({
    page,
  }, info) => {
    const slow = expect.configure({ timeout: 60_000 })
    const visitorsSee = async () => (await page.request.get(`${site.url}/`)).text()
    const openMenuItem = async (theme: string, name: string) => {
      await at(page, `theme-menu-${theme}`).focus()
      await page.keyboard.press('Enter')
      await page.getByRole('menuitem', { name }).click()
    }
    const dialog = page.getByRole('dialog')
    const notice = at(page, 'content-loss')
    await routeSite(page, site)
    await signInAndOpen(page, '/admin/appearance', '[data-test="theme-card"]', 'Appearance')
    expect(await visitorsSee()).toContain(site.mark)

    // The zip of a theme without the block: the other one, as it is downloaded.
    await openMenuItem(site.hides, 'Download…')
    const coming = page.waitForEvent('download')
    await slow(at(page, 'theme-download')).toBeEnabled()
    await at(page, 'theme-download').click()
    const zip = info.outputPath('without-the-block.zip')
    await (await coming).saveAs(zip)
    await slow(dialog).toHaveCount(0)

    // Its review names the page, and the other two ticks are not enough.
    await openMenuItem(site.shows, 'Replace…')
    await dialog.locator('input[type="file"]').setInputFiles(zip)
    await slow(notice).toContainText('This version does not show the “Card” block.')
    await expect(notice).toContainText('if you restore the previous version')
    await expect(notice.getByRole('link', { name: 'About us' }).first()).toHaveAttribute(
      'href',
      /^\/admin\/content\/pfrep\/[^/]+\?locale=en$/,
    )
    const replace = page.getByRole('button', { name: 'Replace live theme' })
    await at(page, 'theme-trust').click()
    await at(page, 'theme-live-tick').click()
    await expect(replace).toBeDisabled()
    expect(await visitorsSee()).toContain(site.mark)
    await page.getByRole('checkbox', { name: 'Hide these blocks from visitors' }).click()
    await replace.click()
    await slow(dialog).toHaveCount(0)
    const hidden = await visitorsSee()
    expect(hidden).toContain('About us')
    expect(hidden).not.toContain(site.mark)

    // Back: nothing disappears by that, so nothing more is asked.
    await openMenuItem(site.shows, 'Restore previous')
    await slow(at(page, 'theme-live-tick')).toBeVisible()
    await expect(notice).toHaveCount(0)
    await at(page, 'theme-live-tick').click()
    await page.getByRole('button', { name: 'Restore live theme' }).click()
    await slow(dialog).toHaveCount(0)
    expect(await visitorsSee()).toContain(site.mark)
  })
})
