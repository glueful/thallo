import { spawn, type ChildProcess } from 'node:child_process'
import { resolve } from 'node:path'
import { createInterface } from 'node:readline'
import { test, expect as baseExpect, type Page } from '@playwright/test'
import { routeWorld, signInAndOpen } from '../helpers'

// A theme goes out of the site as a zip and comes back as another theme, for real: the Appearance page
// against a site that runs on the test database (scripts/theme-upload-proof), which checks the zip, writes
// the theme into themes/ and shows it. The script takes everything away again when its input closes.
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

test('a downloaded theme is uploaded, installed, chosen and live', async ({ page }, info) => {
  await routeSite(page)
  await signInAndOpen(page, '/admin/appearance', '[data-test="theme-card"]', 'Appearance')

  // Download the default theme, with the change made to it in the Theme editor.
  await at(page, 'theme-menu-default').focus()
  await page.keyboard.press('Enter')
  await page.getByRole('menuitem', { name: 'Download…' }).click()
  await expect(at(page, 'theme-left-out')).toContainText('templates/blocks/html.twig')
  const coming = page.waitForEvent('download')
  await at(page, 'theme-download').click()
  const download = await coming
  expect(download.suggestedFilename()).toBe('default-1.0.0.zip')
  const zip = info.outputPath(download.suggestedFilename())
  await download.saveAs(zip)
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(at(page, 'theme-menu-default')).toBeFocused()

  // The change stays in the zip only, so that what shows it later is the installed theme.
  expect(await pageSource(page)).toContain(site.mark)
  const undone = await page.request.delete(
    `${site.url}/v1/admin/render/templates/${site.template}?theme=default`,
    { headers: { authorization: 'Bearer builder-proof-access', 'x-api-key': site.key } },
  )
  expect(undone.ok()).toBe(true)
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
