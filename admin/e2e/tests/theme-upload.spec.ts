import { spawn, type ChildProcess } from 'node:child_process'
import { resolve } from 'node:path'
import { createInterface } from 'node:readline'
import { test, expect as baseExpect, type Page, type TestInfo } from '@playwright/test'
import { routeWorld, signInAndOpen } from '../helpers'

// A theme goes out of the site as a zip and comes back as another theme, for real: the Appearance page
// against a site that runs on the test database (scripts/theme-upload-proof), which checks the zip, writes
// the theme into themes/ and shows it. Then that theme, live, is replaced, put back and, once the site has
// another one, deleted. The script takes everything away again when its input closes.
const ROOT = resolve(__dirname, '../../..')
// The site really checks and copies a theme here, beside seven other browsers: 5 seconds is too few.
const expect = baseExpect.configure({ timeout: 60_000 })
const PORT = process.env.THEME_PROOF_PORT || '4794'

interface Site {
  url: string
  name: string
  key: string
  template: string
  mark: string
}
let script: ChildProcess
let site: Site

// One real site, one proof of it at a time.
test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.beforeAll(async () => {
  test.setTimeout(120_000)
  script = spawn('php', ['-d', 'error_log=/dev/stderr', 'scripts/theme-upload-proof', PORT], {
    cwd: ROOT,
    env: {
      ...process.env,
      APP_ENV: 'testing',
      DB_PGSQL_DATABASE: 'app_test',
      CACHE_DRIVER: 'array',
    },
    stdio: ['pipe', 'pipe', 'pipe'],
  })
  let complaints = ''
  script.stderr!.on('data', (text: Buffer) => (complaints = (complaints + text).slice(-4000)))
  site = await new Promise<Site>((ready, failed) => {
    createInterface({ input: script.stdout! }).on('line', (line) => {
      if (line.startsWith('{"url"')) ready(JSON.parse(line) as Site)
    })
    script.on('error', failed)
    script.on('exit', (code) =>
      failed(new Error(`The site did not start (exit ${code}).\n${complaints}`)),
    )
  })
})

test.afterAll(async () => {
  if (!script || script.exitCode !== null) return
  const gone = new Promise((done) => script.on('exit', done))
  script.stdin!.end()
  await gone
})

/** The admin's own requests about themes, settings and the preview go to the real site. */
async function routeSite(page: Page): Promise<void> {
  await routeWorld(page)
  const real = new RegExp(
    '/v1/admin/(render/(themes|style-schema|templates)|settings/general|palette|entries/[^/]+/preview)' +
      '|/_preview/|/_thallo/|/theme-assets/',
  )
  await page.route(real, (route) => {
    const asked = new URL(route.request().url())
    if (asked.origin === site.url) return route.continue()
    return route.continue({
      url: site.url + asked.pathname + asked.search,
      headers: { ...route.request().headers(), 'x-api-key': site.key },
    })
  })
}

const at = (page: Page, name: string) => page.locator(`[data-test="${name}"]`)
const pageSource = async (page: Page) => (await page.request.get(`${site.url}/`)).text()

/** The site's own address of the template the proof changes, for one theme. */
const template = (theme: string) =>
  `${site.url}/v1/admin/render/templates/${site.template}?theme=${theme}`
const signedIn = () => ({
  authorization: 'Bearer builder-proof-access',
  'x-api-key': site.key,
})

async function undoEdit(page: Page, theme: string): Promise<void> {
  const undone = await page.request.delete(template(theme), { headers: signedIn() })
  expect(undone.ok()).toBe(true)
}

async function openMenuItem(page: Page, theme: string, name: string): Promise<void> {
  await at(page, `theme-menu-${theme}`).focus()
  await page.keyboard.press('Enter')
  await page.getByRole('menuitem', { name }).click()
}

/** Presses Download in the open dialog. */
async function saveZip(page: Page, info: TestInfo, name: string): Promise<string> {
  const coming = page.waitForEvent('download')
  await at(page, 'theme-download').click()
  const download = await coming
  expect(download.suggestedFilename()).toBe(name)
  const zip = info.outputPath(name)
  await download.saveAs(zip)
  return zip
}

test('a downloaded theme is uploaded, installed, chosen and live', async ({ page }, info) => {
  await routeSite(page)
  await signInAndOpen(page, '/admin/appearance', '[data-test="theme-card"]', 'Appearance')

  // Download the default theme, with the change made to it in the Theme editor.
  await openMenuItem(page, 'default', 'Download…')
  await expect(at(page, 'theme-left-out')).toContainText('templates/blocks/html.twig')
  const zip = await saveZip(page, info, 'default-1.0.0.zip')
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(at(page, 'theme-menu-default')).toBeFocused()

  // The change stays in the zip only, so that what shows it later is the installed theme.
  expect(await pageSource(page)).toContain(site.mark)
  await undoEdit(page, 'default')
  expect(await pageSource(page)).not.toContain(site.mark)

  // Upload it. Its own name is taken; another one is free.
  await at(page, 'theme-upload').click()
  await page.getByRole('dialog').locator('input[type="file"]').setInputFiles(zip)
  await expect(at(page, 'theme-review')).toBeVisible()
  await expect(at(page, 'theme-install')).toBeDisabled()
  await at(page, 'theme-name').fill(site.name)
  await at(page, 'theme-trust').click()
  await expect(at(page, 'theme-install')).toBeEnabled()
  await at(page, 'theme-install').click()

  // It is there, and nothing is live before Save.
  const card = at(page, `theme-option-${site.name}`)
  await expect(card).toBeVisible()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(card).toHaveAttribute('aria-checked', 'false')
  expect(await pageSource(page)).not.toContain(site.mark)

  // Chosen, it is in the preview; saved, it is the site.
  await card.click()
  const preview = page.frameLocator('[data-test="appearance-preview"] iframe')
  await expect(preview.locator('meta[name="theme-upload-proof"]')).toHaveCount(1)
  expect(await pageSource(page)).not.toContain(site.mark)
  await page.getByRole('button', { name: /^Save/ }).click()
  await expect(page.getByText('Appearance saved', { exact: true }).first()).toBeVisible()

  await page.goto(`${site.url}/`)
  await expect(page.locator('meta[name="theme-upload-proof"]')).toHaveCount(1)
  await expect(page.getByRole('heading', { name: 'Hello' }).first()).toBeVisible()
})

test('the live theme is replaced and put back, and deleted once nobody uses it', async ({
  page,
}, info) => {
  const newer = '<meta name="theme-upload-proof" content="newer">'
  await routeSite(page)
  await signInAndOpen(page, '/admin/appearance', '[data-test="theme-card"]', 'Appearance')
  expect(await pageSource(page)).toContain(site.mark)

  // A newer version of it: an edit, downloaded with the theme and then taken back.
  const shown = await page.request.get(template(site.name), { headers: signedIn() })
  const { data } = (await shown.json()) as { data: { source: string } }
  const saved = await page.request.put(template(site.name), {
    headers: signedIn(),
    data: { source: data.source.replace(site.mark, newer) },
  })
  expect(saved.ok()).toBe(true)
  await openMenuItem(page, site.name, 'Download…')
  const zip = await saveZip(page, info, `${site.name}-1.0.0.zip`)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await undoEdit(page, site.name)
  expect(await pageSource(page)).not.toContain(newer)

  // Replace: visitors get it at once, so it takes both ticks.
  await openMenuItem(page, site.name, 'Replace…')
  await page.getByRole('dialog').locator('input[type="file"]').setInputFiles(zip)
  await expect(at(page, 'theme-live-box')).toBeVisible()
  await expect(at(page, 'theme-other-zip')).toHaveCount(0)
  const replace = page.getByRole('button', { name: 'Replace live theme' })
  await at(page, 'theme-trust').click()
  await expect(replace).toBeDisabled()
  await at(page, 'theme-live-tick').click()
  await replace.click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  const replaced = await pageSource(page)
  expect(replaced).toContain(newer)
  expect(replaced).not.toContain(site.mark)

  // Restore: the version before it is the site again.
  await openMenuItem(page, site.name, 'Restore previous')
  const restore = page.getByRole('button', { name: 'Restore live theme' })
  await expect(restore).toBeDisabled()
  await at(page, 'theme-live-tick').click()
  await restore.click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  const restored = await pageSource(page)
  expect(restored).toContain(site.mark)
  expect(restored).not.toContain(newer)

  // Delete: not while the site uses it.
  await openMenuItem(page, site.name, 'Delete…')
  await expect(at(page, 'theme-in-use')).toBeVisible()
  await expect(at(page, 'theme-action')).toHaveCount(0)
  await page.keyboard.press('Escape')
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await at(page, 'theme-option-default').click()
  await page.getByRole('button', { name: /^Save/ }).click()
  await expect(page.getByText('Appearance saved', { exact: true }).first()).toBeVisible()
  expect(await pageSource(page)).not.toContain(site.mark)

  await openMenuItem(page, site.name, 'Delete…')
  await at(page, 'theme-action').click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(at(page, `theme-option-${site.name}`)).toHaveCount(0)
  // Its menu went with the card, so the keyboard goes on from the chosen one.
  await expect(at(page, 'theme-option-default')).toBeFocused()
  expect((await page.request.get(`${site.url}/`)).ok()).toBe(true)
})
