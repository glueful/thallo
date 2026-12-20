import { readFileSync } from 'node:fs'
import { test, expect as baseExpect, type Page } from '@playwright/test'
import { openBlocksTab, signInAndOpen, stage } from '../helpers'
import { routeAllTo, routeSite, startProof, START_TIMEOUT, type Site } from '../site'

// A theme with blocks and a page, from one installation to a fresh one (theme blocks and pages, Part 2,
// the acceptance test). scripts/theme-parts-proof serves A, this checkout on the test database, and makes B
// from the packages, with its own database, disk, media, admin and key. The admin in this browser is the
// one under test; its requests go to A's server and then to B's. The zip is what the browser downloaded.
const expect = baseExpect.configure({ timeout: 60_000 })

type A = Site<{
  theme: string
  page: string
  title: string
  mark: string
  picture: string
  alt: string
}>
type B = Site<Record<string, never>>
type Kept = {
  blocks: string[]
  card: string[]
  pictures: { id: string; library: boolean; disk: boolean; alt: string | null }[]
}

const PORTS = (process.env.THEME_PARTS_PORTS || '4795,4796').split(',')
const NAME = 'journey'
const LABEL = 'Journey'

let a: A
let b: B
let ask: (line: string) => Promise<unknown>
let stop: (() => Promise<void>) | undefined

// No second try: a journey that passes only once in two is not proven.
test.describe.configure({ mode: 'serial', timeout: 600_000, retries: 0 })
test.use({ actionTimeout: 60_000 })

test.beforeAll(async () => {
  // B is installed from the packages first: composer, provision, its admin and its key.
  test.setTimeout(START_TIMEOUT + 300_000)
  const proof = await startProof<{ a: A; b: B }>('scripts/theme-parts-proof', PORTS)
  ;({ a, b } = proof.first)
  ask = proof.ask
  stop = proof.stop
})

test.afterAll(async () => {
  await stop?.()
})

const at = (page: Page, name: string) => page.locator(`[data-test="${name}"]`)
const signedIn = (site: Site<unknown>) => ({
  accept: 'application/json',
  authorization: 'Bearer theme-parts-proof',
  'x-api-key': site.key,
})

async function openMenuItem(page: Page, theme: string, name: string): Promise<void> {
  await at(page, `theme-menu-${theme}`).focus()
  await page.keyboard.press('Enter')
  await page.getByRole('menuitem', { name }).click()
}

async function saveAppearance(page: Page): Promise<void> {
  await page.getByRole('button', { name: /^Save/ }).click()
  await expect(page.getByText('Appearance saved', { exact: true }).first()).toBeVisible()
}

/**
 * The theme's blocks as a visitor sees them: the nest, with the card and the picture in it. What holds
 * the page's sections differs between the two sites' page types (on B it is a box of no size of its own).
 */
async function blocksOf(page: Page, url: string): Promise<Buffer> {
  await page.goto(url)
  const nest = page.locator('.nest').first()
  await expect(nest).toBeVisible()
  await page.evaluate(() => document.fonts.ready)
  await expect
    .poll(() =>
      page.evaluate(() =>
        [...document.images].every((img) => img.complete && img.naturalWidth > 0),
      ),
    )
    .toBe(true)
  // Where it starts: the pages around it differ (A's header and title are not B's), so the nest starts at
  // another fraction of a pixel on each, and its picture is drawn a fraction apart. What comes before it
  // is taken out of the page, on both, so the nest starts at the same place; it is not touched itself.
  await nest.evaluate((el) => {
    for (let at: Element | null = el; at && at !== document.body; at = at.parentElement) {
      for (let before = at.previousElementSibling; before; before = before.previousElementSibling)
        (before as HTMLElement).style.display = 'none'
    }
  })
  return nest.screenshot({ animations: 'disabled', caret: 'hide' })
}

/**
 * What is around the nest, read before blocksOf() takes it out of the page: the heading that has the style
 * class, as it is drawn, and the button with the link.
 */
async function around(page: Page, url: string) {
  await page.goto(url)
  const heading = page.getByRole('heading', { name: 'A journey' })
  await expect(heading).toBeVisible()
  const look = await heading.evaluate((el) => {
    const style = getComputedStyle(el)
    return { color: style.color, top: style.paddingTop, left: style.paddingLeft }
  })
  const button = page.getByRole('link', { name: 'About us' })
  await expect(button).toBeVisible()
  return { look, href: await button.getAttribute('href') }
}

/** A page of B's own, with a URL, for the starter page to go into. */
async function pageOnB(page: Page): Promise<{ type: string; uuid: string }> {
  const read = (await (
    await page.request.get(`${b.url}/v1/admin/content-types`, { headers: signedIn(b) })
  ).json()) as {
    data: {
      content_types: { slug: string; mount_at_root?: boolean; schema?: { type: string }[] }[]
    }
  }
  // A type whose entries are pages at the site's root, with a blocks field: on a new install, Pages.
  const withBlocks = read.data.content_types.filter((t) =>
    (t.schema ?? []).some((f) => f.type === 'blocks'),
  )
  const type = (withBlocks.find((t) => t.mount_at_root) ?? withBlocks[0])?.slug
  expect(type, 'B has a content type with a blocks field').toBeTruthy()
  const made = await page.request.post(`${b.url}/v1/admin/entries`, {
    headers: signedIn(b),
    data: { content_type: type, locale: 'en' },
  })
  expect(made.ok(), await made.text()).toBe(true)
  const uuid = ((await made.json()) as { data: { entry: { uuid: string } } }).data.entry.uuid
  // A page has a title before it is designed, as one made in the admin does: Pages requires it.
  const titled = await page.request.put(`${b.url}/v1/admin/entries/${uuid}/draft/en`, {
    headers: signedIn(b),
    data: { fields: { title: LABEL }, lock_version: 0 },
  })
  expect(titled.ok(), await titled.text()).toBe(true)
  const slug = await page.request.put(`${b.url}/v1/admin/entries/${uuid}/routes/en`, {
    headers: signedIn(b),
    data: { slug: NAME },
  })
  expect(slug.ok(), await slug.text()).toBe(true)
  return { type: String(type), uuid }
}

test('a theme with blocks and a page goes from one site to a fresh one', async ({ page }, info) => {
  let zip = ''
  let original: Buffer = Buffer.alloc(0)
  let onA: Awaited<ReturnType<typeof around>> | undefined
  let pictures: string[] = []

  await test.step('1. A: the page, with both blocks, a picture, a style class and a link, is downloaded', async () => {
    onA = await around(page, `${a.url}/`)
    expect(onA.href).toBe('/about')
    // The class does something to see: the same heading without it, on the same page, looks otherwise.
    const plain = await page.getByRole('heading', { name: 'Plain' }).evaluate((el) => {
      const style = getComputedStyle(el)
      return { color: style.color, top: style.paddingTop, left: style.paddingLeft }
    })
    expect(plain.color).not.toBe(onA.look.color)
    expect(plain.top).not.toBe(onA.look.top)
    original = await blocksOf(page, `${a.url}/`)
    await expect(page.locator('.nest .card')).toHaveText(a.mark)
    await routeSite(page, a)
    await signInAndOpen(page, '/admin/appearance', '[data-test="theme-card"]', 'Appearance')
    await openMenuItem(page, a.theme, 'Download…')
    const chosen = at(page, 'theme-export-page').filter({ hasText: `${a.title} (en)` })
    await chosen.getByRole('checkbox').click()
    await chosen
      .locator(
        '[data-test="theme-export-page-name"] input, input[data-test="theme-export-page-name"]',
      )
      .fill(NAME)
    await chosen
      .locator(
        '[data-test="theme-export-page-label"] input, input[data-test="theme-export-page-label"]',
      )
      .fill(LABEL)
    await at(page, 'theme-download').click()
    const review = at(page, 'theme-export-review')
    await expect(review).toBeVisible()
    const coming = page.waitForEvent('download')
    await at(page, 'theme-download').click()
    const download = await coming
    zip = info.outputPath(download.suggestedFilename())
    await download.saveAs(zip)
    await expect(page.getByRole('dialog')).toHaveCount(0)
  })

  await test.step('2. B is its own installation: another server, database and folder', async () => {
    expect(b.url).not.toBe(a.url)
    expect(b.key).not.toBe(a.key)
    expect(readFileSync(zip).subarray(0, 2).toString()).toBe('PK')
  })

  await test.step('3. B: the theme is uploaded and made live, and both blocks are offered', async () => {
    await page.unrouteAll({ behavior: 'ignoreErrors' })
    await routeAllTo(page, b)
    // Still signed in from step 1 (the session persists), so the login page would only bounce away;
    // every request now goes to B with B's own key.
    await page.goto('/admin/appearance')
    await expect(at(page, 'theme-card').first()).toBeVisible()
    await at(page, 'theme-upload').click()
    await page.getByRole('dialog').locator('input[type="file"]').setInputFiles(zip)
    await expect(at(page, 'theme-review')).toBeVisible()
    await expect(at(page, 'theme-review')).toContainText('Blocks this theme adds')
    await expect(at(page, 'theme-review')).toContainText(LABEL)
    await at(page, 'theme-name').fill(NAME)
    await at(page, 'theme-trust').click()
    await at(page, 'theme-install').click()
    const card = at(page, `theme-option-${NAME}`)
    await expect(card).toBeVisible()
    await card.click()
    await saveAppearance(page)
  })

  const { type, uuid } = await pageOnB(page)

  await test.step('4. B: the starter page goes in, its link is filled in, and it is published', async () => {
    await page.goto(`/admin/content/${type}/${uuid}/design/en`)
    await page.locator('[data-test="canvas-iframe"]').waitFor()
    await openBlocksTab(page)
    await expect(at(page, 'palette-card-lostcard')).toBeVisible()
    await expect(at(page, 'palette-card-lostnest')).toBeVisible()
    await at(page, 'palette-view-pages').click()
    const starter = at(page, `pattern-card-theme:${NAME}:${NAME}`)
    await starter.scrollIntoViewIfNeeded()
    await expect(starter).toContainText(LABEL)
    // A card that may not go in says why in its title.
    await expect
      .poll(async () =>
        (await starter.getAttribute('aria-disabled')) ? await starter.getAttribute('title') : 'ok',
      )
      .toBe('ok')
    await starter.click()
    await expect(stage(page).locator('.nest .card')).toHaveText(a.mark)
    const list = at(page, 'placeholder-list')
    await expect(list).toBeVisible()
    await list.getByText('About us').first().click()
    const url = page.locator('[data-test="block-inspector"] [data-block-field="url"]')
    // The row takes the author to the button's link (pattern-library.spec holds where the focus goes).
    await expect(url).toBeVisible()
    await url.locator('input').first().fill('/')
    await expect(list).not.toContainText('1 left')
    await at(page, 'canvas-publish').click()
    await expect(page.getByText('Published', { exact: true }).first()).toBeVisible()
  })

  await test.step('5. B: the public page has the blocks, its pictures are B’s, and nothing holds an id of A', async () => {
    await page.unrouteAll({ behavior: 'ignoreErrors' })
    // As a visitor, as A was seen: cookies go by host, not port, so the editor's preview session (on
    // 127.0.0.1, by Vite) would otherwise reach B's site and show the working copy, as it is meant to.
    await page.context().clearCookies()
    // The heading looks as the class made it look on A, with no class of A's; the link is B's own.
    const onB = await around(page, `${b.url}/${NAME}`)
    expect(onB.look).toEqual(onA!.look)
    expect(onB.href).toBe('/')
    const shown = await blocksOf(page, `${b.url}/${NAME}`)
    await expect(page.locator('.nest .card')).toHaveText(a.mark)
    const sources = await page
      .locator('.nest img')
      .evaluateAll((imgs) =>
        imgs.map((img) => (img as HTMLImageElement).currentSrc || (img as HTMLImageElement).src),
      )
    expect(sources.length).toBeGreaterThan(0)
    for (const src of sources) {
      expect(new URL(src, b.url).origin).toBe(b.url)
      expect(src).not.toContain(a.picture)
    }
    const kept = (await ask(`kept ${uuid}`)) as Kept
    expect(kept.pictures.length).toBeGreaterThan(0)
    // Each a copy in B's library, with the words A gave it.
    for (const picture of kept.pictures)
      expect(picture).toMatchObject({ library: true, disk: true, alt: a.alt })
    pictures = kept.pictures.map((picture) => picture.id)
    expect(kept.card).not.toContain('note')

    const found = (await ask('leaks')) as {
      leaks: { id: string; in: string }[]
      looked: { ids: number; rows: number; files: number }
    }
    expect(found.looked.ids).toBeGreaterThan(10)
    expect(found.looked.rows).toBeGreaterThan(100)
    expect(found.looked.files).toBeGreaterThan(10)
    expect(found.leaks).toEqual([])

    // Pixel for pixel, the page's blocks as A shows them and as B shows the copy.
    if (!shown.equals(original)) {
      await info.attach('A', { body: original, contentType: 'image/png' })
      await info.attach('B', { body: shown, contentType: 'image/png' })
    }
    expect(shown.equals(original), 'B draws the page as A does').toBe(true)
  })

  await test.step('6. B: a version with a field more replaces it; switched away and deleted, the page stays', async () => {
    const newer = (await ask(`newer ${zip} ${info.outputPath(`${NAME}-newer.zip`)}`)) as {
      zip: string
      version: string
    }
    await routeAllTo(page, b)
    await page.goto('/admin/appearance')
    await expect(at(page, 'theme-card').first()).toBeVisible()
    await openMenuItem(page, NAME, 'Replace…')
    await page.getByRole('dialog').locator('input[type="file"]').setInputFiles(newer.zip)
    await expect(at(page, 'theme-review')).toBeVisible()
    await expect(at(page, 'theme-live-box')).toBeVisible()
    await at(page, 'theme-trust').click()
    await at(page, 'theme-live-tick').click()
    await page.getByRole('button', { name: 'Replace live theme' }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(at(page, `theme-option-${NAME}`)).toContainText(newer.version)
    // The newer card has its field more on B.
    expect(((await ask(`kept ${uuid}`)) as Kept).card).toContain('note')

    await at(page, 'theme-option-default').click()
    // Default does not draw the two blocks: saving names them, and nothing is hidden until the owner
    // says so.
    await page.getByRole('button', { name: /^Save/ }).click()
    const loss = at(page, 'content-loss')
    await expect(loss).toContainText('Card')
    await expect(loss).toContainText('Nest')
    await expect(loss).toContainText(LABEL)
    await at(page, 'content-loss-tick').click()
    await saveAppearance(page)
    await openMenuItem(page, NAME, 'Delete…')
    await at(page, 'theme-action').click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(at(page, `theme-option-${NAME}`)).toHaveCount(0)

    const kept = (await ask(`kept ${uuid}`)) as Kept
    expect(kept.blocks).toEqual(expect.arrayContaining(['lostnest', 'lostcard', 'image']))
    expect(kept.card).toContain('note')
    // The same pictures as before, still in the library and on the disk.
    expect(kept.pictures.map((picture) => picture.id)).toEqual(pictures)
    for (const picture of kept.pictures)
      expect(picture).toMatchObject({ library: true, disk: true })
  })
})
