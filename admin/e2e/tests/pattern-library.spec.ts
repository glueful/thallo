import { test, expect, type Page } from '@playwright/test'
import {
  dragCardTo,
  historyLength,
  hooks,
  idsIn,
  openBlocksTab,
  openDesignPage,
  selectOnStage,
  stage,
} from '../helpers'

// The section and page library, against the REAL library (the fixture is the server's own answer)
// and the thumbnails the admin ships. A section is one block and takes the palette's own paths —
// click and drag; a page is several sections and lands as one transaction.
const BODY = [
  'sect00000001',
  'sect00000002',
  'head0000000a',
  'head0000000b',
  'grid00000001',
  'ctaa00000001',
  'gridempty001',
  'gridspan0001',
  'prose0000001',
  // The hover preview's blocks (hover-preview.spec.ts).
  'hovlinks0001',
  'hovnest00001',
  'hovsocial001',
  'gridblock0e2',
]

async function openView(page: Page, view: 'sections' | 'pages'): Promise<void> {
  await openBlocksTab(page)
  await page.locator(`[data-test="palette-view-${view}"]`).click()
}

/** Every id in a block tree. */
function allIds(block: { id: string; data: Record<string, unknown> }): string[] {
  const nested = Object.values(block.data).flatMap((value) =>
    Array.isArray(value) && value.every((v) => v && typeof v === 'object' && 'type' in v)
      ? (value as (typeof block)[]).flatMap(allIds)
      : [],
  )
  return [block.id, ...nested]
}

test('a section is shown by its thumbnail and inserted with a click, as one block', async ({
  page,
}) => {
  await openDesignPage(page)
  await openView(page, 'sections')
  // Grouped as the library groups them, each with the picture the admin ships.
  await expect(page.locator('[data-test="pattern-group-Hero"]')).toBeVisible()
  const faq = page.locator('[data-test="pattern-card-faq"]')
  await faq.scrollIntoViewIfNeeded()
  await expect
    .poll(() => faq.locator('img').evaluate((img: HTMLImageElement) => img.naturalWidth))
    .toBe(600)

  await faq.click()
  const h = await historyLength(page, 1)
  const op = h.history[0]!.ops[0] as unknown as {
    type: string
    position: unknown
    block: { id: string; type: string; data: Record<string, unknown> }
  }
  expect(h.history[0]!.ops).toHaveLength(1)
  expect(op.type).toBe('InsertBlock')
  // Nothing selected, nothing armed: the page's default place, the end of the body.
  expect(op.position).toEqual({ parent: null, slot: 'body', index: BODY.length })
  expect(op.block.type).toBe('container')
  expect(op.block.data.element).toBe('section')
  // Fresh ids all the way down — the header's three blocks, the accordion and its five items.
  const ids = allIds(op.block)
  expect(ids.length).toBeGreaterThan(10)
  expect(new Set(ids).size).toBe(ids.length)
  for (const id of ids) expect(id).toMatch(/^[A-Za-z0-9_-]{12}$/)
  expect(idsIn(h.document, ['body'])).toEqual([...BODY, op.block.id])
  // It is the selection, like any block just added.
  expect(h.selection.ids).toEqual([op.block.id])
})

test('a section drags onto the stage like a tile, under its own name', async ({ page }) => {
  await openDesignPage(page)
  await openView(page, 'sections')
  const target = stage(page).locator('[data-thallo-block="head0000000b"] > *').first()
  await dragCardTo(page, '[data-test="pattern-card-cta-band"]', target, false)
  await expect(page.locator('.thallo-palette-ghost')).toHaveText('Call to action')
  await page.mouse.up()

  const h = await historyLength(page, 1)
  const op = h.history[0]!.ops[0] as unknown as {
    type: string
    position: { parent: string | null; slot: string; index: number }
    block: { type: string }
  }
  expect(op.type).toBe('InsertBlock')
  expect(op.block.type).toBe('container')
  expect(op.position.parent).toBeNull()
  // Beside the heading it was dropped on: before or after it, never somewhere else.
  expect([3, 4]).toContain(op.position.index)
})

test('a page lands whole, as one transaction', async ({ page }) => {
  await openDesignPage(page)
  await openView(page, 'pages')
  const pricing = page.locator('[data-test="pattern-card-page-pricing"]')
  await expect(pricing).toContainText('Pricing')
  await pricing.click()

  const h = await historyLength(page, 1)
  const all = h.history[0]!.ops as unknown as { type: string }[]
  // A page header, the plans, an FAQ and a call to action, then the page title hidden because the
  // header carries the heading: five operations, one undo.
  expect(all.map((op) => op.type)).toEqual([...Array(4).fill('InsertBlock'), 'SetPageSettings'])

  const ops = all.filter((op) => op.type === 'InsertBlock') as unknown as {
    position: { index: number }
    block: { id: string; type: string }
  }[]
  expect(ops.map((op) => op.position.index)).toEqual([0, 1, 2, 3].map((i) => BODY.length + i))
  expect(ops.map((op) => op.block.type)).toEqual(['hero', 'container', 'container', 'container'])
  expect(idsIn(h.document, ['body'])).toEqual([...BODY, ...ops.map((op) => op.block.id)])
  expect(
    (h.document as { _presentation?: { show_title?: boolean } })._presentation?.show_title,
  ).toBe(false)

  await page.keyboard.press('ControlOrMeta+z')
  await expect.poll(async () => idsIn((await hooks(page)).document, ['body'])).toEqual(BODY)
  // The one undo takes the hidden title back with the blocks.
  const undone = (await hooks(page)).document as { _presentation?: { show_title?: boolean } }
  expect(undone._presentation?.show_title).toBeUndefined()
})

test('a section that would nest too deep where it would land is refused, with the reason', async ({
  page,
}) => {
  await openDesignPage(page)
  // Beside a heading five blocks down: a section is three deep itself.
  await selectOnStage(page, 'head00000001')
  await openView(page, 'sections')
  const faq = page.locator('[data-test="pattern-card-faq"]')
  await expect(faq).toHaveAttribute('aria-disabled', 'true')
  await expect(faq).toHaveAttribute('title', /deep|nest|level/i)
  await faq.click({ force: true }) // a user can still click it; nothing may come of it
  await page.waitForTimeout(300)
  expect((await hooks(page)).history).toHaveLength(0)
})

// A theme's starter page (theme blocks and pages plan, Task 18): the library and the insert answer
// are the server's own, from a boot with a one-page theme in effect and an editor who may not
// upload — so the page comes without its picture, and says so.
const STARTER = '[data-test="pattern-card-theme:e2e-shop:home"]'

test('a theme’s starter page shows its picture, lands whole, and lists what to fill in', async ({
  page,
}) => {
  await openDesignPage(page, { starterPage: {} })
  await openView(page, 'pages')
  const card = page.locator(STARTER)
  await card.scrollIntoViewIfNeeded()
  await expect(card).toContainText('Shop home')
  // The theme's own picture of the page, found by the theme's name.
  await expect
    .poll(() => card.locator('img').evaluate((img: HTMLImageElement) => img.naturalWidth))
    .toBe(120)
  await card.click()

  const h = await historyLength(page, 1)
  const all = h.history[0]!.ops as unknown as { type: string }[]
  // Three blocks, one transaction: one undo takes the page back out.
  expect(all.map((op) => op.type)).toEqual(Array(3).fill('InsertBlock'))
  const blocks = (
    all.filter((op) => op.type === 'InsertBlock') as unknown as {
      block: { id: string; type: string; data: Record<string, unknown> }
    }[]
  ).map((op) => op.block)
  expect(blocks.map((b) => b.type)).toEqual(['heading', 'button', 'image'])
  for (const b of blocks) expect(b.id).toMatch(/^[A-Za-z0-9_-]{12}$/)
  expect(new Set(blocks.map((b) => b.id)).size).toBe(3)
  expect(idsIn(h.document, ['body'])).toEqual([...BODY, ...blocks.map((b) => b.id)])
  await expect(page.getByText('Inserted without its pictures').first()).toBeVisible()

  // What is left to fill in: each row takes the author to its block and field.
  const list = page.locator('[data-test="placeholder-list"]')
  await expect(list).toContainText('2 left')
  await list.getByText('The shop front').click()
  await expect.poll(async () => (await hooks(page)).selection.ids).toEqual([blocks[2]!.id])
  await expect(
    page.locator('[data-test="block-inspector"] [data-block-field="image"]'),
  ).toBeVisible()

  await list.getByText('Where “Shop now” goes').click()
  await expect.poll(async () => (await hooks(page)).selection.ids).toEqual([blocks[1]!.id])
  const url = page.locator('[data-test="block-inspector"] [data-block-field="url"]')
  await expect(url).toBeVisible()
  // The field has the focus: what the author types goes into it.
  await expect.poll(() => url.evaluate((row) => row.contains(document.activeElement))).toBe(true)
  await page.keyboard.press('ControlOrMeta+a')
  await page.keyboard.type('/shop')
  await expect(list).toContainText('1 left')

  await list.locator('[data-test="placeholder-close"]').click()
  await expect(list).toHaveCount(0)
})

test('a starter page whose picture cannot be copied inserts nothing, and says why', async ({
  page,
}) => {
  await openDesignPage(page, { starterPage: { insertFails: true } })
  await openView(page, 'pages')
  await page.locator(STARTER).click()
  await expect(page.getByText(/could not be copied/).first()).toBeVisible()
  await page.waitForTimeout(300)
  expect((await hooks(page)).history).toHaveLength(0)
  await expect(page.locator('[data-test="placeholder-list"]')).toHaveCount(0)
})
