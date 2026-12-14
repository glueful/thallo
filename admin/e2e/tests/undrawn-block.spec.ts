import { test, expect } from '@playwright/test'
import {
  applyNow,
  dragGripTo,
  historyLength,
  hooks,
  idsIn,
  openDesignPage,
  openOutline,
  selectOnStage,
  stage,
} from '../helpers'

// A block that the theme has no template for is a labelled box on the stage, and only there: it is
// selected, edited, moved and deleted as any other.
type Page = Parameters<typeof openDesignPage>[0]
const TILL = 'till00000001'
const box = (page: Page) => stage(page).locator(`[data-thallo-block="${TILL}"] > .thallo-undrawn`)

test('it is selected on the stage, edited in the panel, moved and deleted', async ({ page }) => {
  const recorded = await openDesignPage(page, { undrawn: true })
  await expect(box(page)).toHaveText('Till: the current theme cannot show this block')

  await selectOnStage(page, TILL)
  const inspector = page.locator('[data-test="block-inspector"]')
  await inspector.waitFor()
  expect((await hooks(page)).selection.ids).toEqual([TILL])
  const title = inspector.locator('input[name="title"]')
  await expect(title).toHaveValue('Counter one')
  await title.fill('Counter two')
  const edited = await historyLength(page, 1)
  expect(edited.history[0]!.ops[0]).toMatchObject({ type: 'SetField', block: TILL })
  expect((edited.document.body as { data: { title: string } }[])[1]!.data.title).toBe('Counter two')

  // Up by its button; the grip has a proof of its own.
  const tool = (action: string) => box(page).locator(`[data-action="${action}"]`)
  await tool('move-up').click()
  const up = await historyLength(page, 2)
  expect(idsIn(up.document, ['body'])).toEqual([TILL, 'tillhead0001', 'tillhead0002'])

  await tool('delete').click()
  await page.locator('[data-test="canvas-delete-confirm-yes"]').click()
  const gone = await historyLength(page, 3)
  expect(idsIn(gone.document, ['body'])).toEqual(['tillhead0001', 'tillhead0002'])
  const sent = await applyNow(page, recorded)
  expect(sent.operations.map((op) => op.type)).toEqual(['SetField', 'MoveBlock', 'RemoveBlock'])
})

test('it is dragged by its grip', async ({ page }) => {
  await openDesignPage(page, { undrawn: true })
  const grip = await selectOnStage(page, TILL)
  const after = stage(page).locator('[data-thallo-block="tillhead0002"] > *').first()
  await dragGripTo(page, grip, after, false)
  const target = (await after.boundingBox())!
  await page.mouse.move(target.x + target.width / 2, target.y + target.height - 2)
  await page.mouse.up()
  const h = await historyLength(page, 1)
  expect(idsIn(h.document, ['body'])).toEqual(['tillhead0001', 'tillhead0002', TILL])
})

test('nothing in the box can be written in, and the outline has the block inside it', async ({
  page,
}) => {
  await openDesignPage(page, { undrawn: true })
  await box(page).dblclick({ position: { x: 40, y: 12 } })
  await expect(stage(page).locator('[contenteditable="true"]')).toHaveCount(0)
  await expect(stage(page).locator('[data-thallo-block="tillinner001"]')).toHaveCount(0)
  await openOutline(page)
  await expect(page.locator('[data-test="canvas-outline-item-tillinner001"]')).toBeVisible()
})

test('the box reads on a light page and on a dark one', async ({ page }) => {
  await openDesignPage(page, { undrawn: true })
  for (const theme of ['light', 'dark']) {
    const [ink, paper] = await box(page).evaluate((el, name) => {
      document.documentElement.dataset.theme = name
      const context = document.createElement('canvas').getContext('2d')!
      // As the browser paints it, over what is behind it.
      const bright = (...colours: string[]) => {
        context.fillStyle = '#fff'
        context.fillRect(0, 0, 1, 1)
        for (const colour of colours) {
          context.fillStyle = colour
          context.fillRect(0, 0, 1, 1)
        }
        const [r, g, b] = context.getImageData(0, 0, 1, 1).data
        const linear = [r!, g!, b!].map((c) =>
          c <= 10 ? c / 3294.6 : ((c / 255 + 0.055) / 1.055) ** 2.4,
        )
        return 0.2126 * linear[0]! + 0.7152 * linear[1]! + 0.0722 * linear[2]!
      }
      const page = getComputedStyle(document.body).backgroundColor
      const style = getComputedStyle(el)
      return [bright(style.color), bright(page, style.backgroundColor)]
    }, theme)
    const contrast = (Math.max(ink!, paper!) + 0.05) / (Math.min(ink!, paper!) + 0.05)
    expect(contrast, theme).toBeGreaterThan(4.5)
    expect(ink! < paper!, `${theme} ink on ${theme} paper`).toBe(theme === 'light')
    if (process.env.UNDRAWN_SHOTS) {
      await page.screenshot({ path: `${process.env.UNDRAWN_SHOTS}/stage-${theme}.png` })
    }
  }
})
