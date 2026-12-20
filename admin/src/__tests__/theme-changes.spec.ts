import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { PiniaColada } from '@pinia/colada'
import { config, flushPromises, mount } from '@vue/test-utils'
import {
  contentLoss,
  deleteReview,
  FakeUpload,
  lossRow,
  ok,
  refusal,
  review,
  themeServer,
  workspace,
  wouldHide,
} from './helpers/themeServer'
import DuplicateThemeDialog from '@/pages/templates/components/DuplicateThemeDialog.vue'
import ThemeUploadDialog from '@/pages/appearance/components/ThemeUploadDialog.vue'
import ThemeDownloadDialog from '@/pages/appearance/components/ThemeDownloadDialog.vue'
import ThemeActionDialog from '@/pages/appearance/components/ThemeActionDialog.vue'
import type { ThemeReview } from '@/queries/themes'
import type { ThemeCard } from '@/queries/templates'
import type { ContentLoss } from '@/queries/contentLoss'

// Replace, Restore and Delete of one theme, against the routes as the server answers them.
const notify = vi.hoisted(() => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }))
vi.mock('@/composables/useNotify', () => ({ useNotify: () => notify }))
const told = vi.hoisted(() => vi.fn())
vi.mock('@/composables/useAppearanceChanges', () => ({
  useAppearanceChanges: () => ({ notify: told, onChange: () => () => {}, dispose: () => {} }),
}))

const ID = 'a'.repeat(32)
const REPLACE_REVIEW = 'POST /themes/aurora/replace/review'
const REPLACE = 'POST /themes/aurora/replace'
const RESTORE_REVIEW = 'POST /themes/aurora/restore/review'
const RESTORE = 'POST /themes/aurora/restore'
const DELETE_REVIEW = 'POST /themes/aurora/delete/review'
const DELETE = 'DELETE /themes/aurora'
const manage = {
  allowed: true,
  writable: true,
  reason: null,
  max_bytes: 20 * 1024 * 1024,
  command: 'php glueful render:theme:install theme.zip',
}
const card: ThemeCard = {
  name: 'aurora',
  title: 'Aurora',
  version: '1.1.0',
  description: null,
  author: null,
  tags: [],
  colors: null,
  screenshot_url: null,
  has_previous: true,
}
const changed = () => ok({ theme: 'aurora', themes: ['default', 'aurora'] })
const going = (names: (string | null)[], before = 'aurora') =>
  names.map((name) => ({ workspace: workspace(name, { live: true }), before, after: 'aurora' }))

const q = (name: string) => document.querySelector<HTMLElement>(`[data-test="${name}"]`)
const said = () => document.querySelector('[role="dialog"]')?.textContent ?? ''
const press = async (name: string) => {
  q(name)!.click()
  await flushPromises()
}
/** What was asked for is so, by somebody else: said as news, with nothing left to press. */
const expectDone = (words: string) => {
  expect(q('theme-confirm-message')!.textContent).toContain(words)
  expect(q('theme-confirm-message')!.getAttribute('role')).toBe('status')
  expect(document.querySelector('[role="alert"]')).toBeNull()
  expect(q('theme-action')).toBeNull()
}
const isOff = (name: string) => (q(name) as HTMLButtonElement).disabled

const reload = vi.fn<() => Promise<ThemeCard[]>>()
beforeEach(() => {
  setActivePinia(createPinia())
  document.body.innerHTML = ''
  reload.mockReset().mockResolvedValue([card])
  for (const mock of [told, ...Object.values(notify)]) mock.mockReset()
})
afterEach(() => vi.unstubAllGlobals())

/** An answer that comes when the spec says so, or never does. */
function pending() {
  let answer: (r: Response) => void = () => {}
  let lose: (e: Error) => void = () => {}
  const promise = new Promise<Response>((yes, no) => ((answer = yes), (lose = no)))
  return { promise, answer: (r: Response) => answer(r), lose: () => lose(new TypeError('Failed')) }
}
/** A browser takes the focus from a button that is switched off; jsdom does not. */
const loseFocus = () => (document.activeElement as HTMLElement | null)?.blur()
const dialog = () => document.querySelector<HTMLElement>('[role="dialog"]')!

describe('Replace', () => {
  const replacement = (more: Partial<ThemeReview> = {}) =>
    review({ action: 'replace', token: 'replace-1', ...more })
  const open = async (replaces: ThemeCard = card) => {
    const w = mount(ThemeUploadDialog, {
      props: { open: true, manage, reload, replaces },
      attachTo: document.body,
    })
    await flushPromises()
    return w
  }
  async function send() {
    const input = document.querySelector<HTMLInputElement>('input[type="file"]')!
    const file = new File(['x'], 'aurora.zip', { type: 'application/zip' })
    Object.defineProperty(input, 'files', { value: [file], configurable: true })
    await import('@/stores/tenant')
    input.dispatchEvent(new Event('change', { bubbles: true }))
    await flushPromises()
  }
  /** @param zip the review of installing it, which is what an upload answers with */
  async function reviewing(zip: Partial<ThemeReview> = {}, replaces = card) {
    const w = await open(replaces)
    await send()
    FakeUpload.last.arrived()
    const first = review({ installable: false, taken: 'There is already a theme.', ...zip })
    await FakeUpload.last.answer(ok({ upload: ID, review: first }, 201))
    await flushPromises()
    return w
  }

  it('asks for the zip of that theme, and reviews it in that theme’s place only', async () => {
    const server = themeServer({ [REPLACE_REVIEW]: () => ok({ review: replacement() }) })
    await open()
    expect(said()).toContain('Replace Aurora')
    await send()
    FakeUpload.last.arrived()
    await FakeUpload.last.answer(ok({ upload: ID, review: review({ taken: 'Is taken.' }) }, 201))
    await flushPromises()
    expect(server.to(REPLACE_REVIEW).map((c) => c.body)).toEqual([{ upload: ID }])
    expect(said()).toContain('Replace Aurora')
    expect(said()).not.toContain('Is taken.')
    expect(q('theme-name')).toBeNull()
    // Where it goes to, and that there is a way back.
    expect(said()).toContain('1.1.0')
    expect(said()).toContain('Restore previous')
    expect(q('theme-other-zip')).toBeNull()
  })

  it('needs the trust box as Install does, and confirms that review for that theme', async () => {
    const server = themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement() }),
      [REPLACE]: changed,
    })
    const w = await reviewing()
    expect(said()).toContain('A theme can run code in your visitors’ browsers.')
    expect(q('theme-live-box')).toBeNull()
    expect(isOff('theme-install')).toBe(true)
    await press('theme-trust')
    expect(q('theme-install')!.textContent).toContain('Replace theme')
    q('theme-install')!.click()
    await press('theme-install') // twice
    expect(server.to(REPLACE).map((c) => c.body)).toEqual([
      { review: 'replace-1', trust: true, live: false },
    ])
    expect(w.emitted('replaced')).toEqual([[{ live: false }]])
    expect(w.emitted('installed')).toBeUndefined()
    expect(w.emitted('update:open')).toEqual([[false]])
    expect(server.to(`DELETE /themes/uploads/${ID}`)).toHaveLength(0)
  })

  it('names every site that gets it at once, and needs its tick: Replace live theme', async () => {
    const server = themeServer({
      [REPLACE_REVIEW]: () =>
        ok({
          review: replacement({
            goes_live_on: [...going(['Shop']), ...going(['Blog'], 'default')],
            // Chosen there, but it gets no other theme by this: no reason to ask.
            reserved: { render_theme: true, workspaces: [workspace('Elsewhere')] },
          }),
        }),
      [REPLACE]: changed,
    })
    const w = await reviewing()
    const box = q('theme-live-box')!.textContent!
    expect(box).toContain('Make it live on: Shop, Blog (shows “default” now)')
    expect(box).not.toContain('Elsewhere')
    expect(box).not.toContain('RENDER_THEME')
    expect(q('theme-install')!.textContent).toContain('Replace live theme')
    await press('theme-trust')
    expect(isOff('theme-install')).toBe(true)
    await press('theme-live-tick')
    await press('theme-install')
    expect(server.to(REPLACE)[0]!.body).toEqual({ review: 'replace-1', trust: true, live: true })
    expect(w.emitted('replaced')).toEqual([[{ live: true }]])
  })

  it('a name that is only chosen somewhere asks for nothing', async () => {
    themeServer({
      [REPLACE_REVIEW]: () =>
        ok({
          review: replacement({
            reserved: { render_theme: true, workspaces: [workspace('Shop')] },
          }),
        }),
    })
    await reviewing()
    await press('theme-trust')
    expect(isOff('theme-install')).toBe(false)
    expect(q('theme-install')!.textContent).not.toContain('live')
  })

  it('lists the edited files by site, the notices and the conflicts', async () => {
    const conflict = {
      workspace: workspace('Shop'),
      file: 'index.twig',
      line: 3,
      message: 'needs "_card.twig".',
      refuses: true,
    }
    themeServer({
      [REPLACE_REVIEW]: () =>
        ok({
          review: replacement({
            installable: false,
            overridden: [
              { workspace: workspace('Shop'), files: ['layout.twig'], more: 2 },
              { workspace: workspace('Blog'), files: ['entry.twig'], more: 0 },
            ],
            notices: ['The version that was in use is no longer on the server.'],
            keeps_current: false,
            conflicts: [conflict],
          }),
        }),
    })
    await reviewing()
    const edited = q('theme-overridden')!.textContent!
    expect(edited).toContain('In Shop (3)')
    expect(edited).toContain('In Blog (1)')
    expect(edited).toContain('are kept')
    expect(q('theme-notices')!.textContent).toContain('no longer on the server')
    // It says what Restore would go back to, so the page must not say something else.
    expect(q('theme-keeps')).toBeNull()
    expect(q('theme-conflicts')!.textContent).toContain('index.twig line 3')
    expect(q('theme-conflicts')!.textContent).toContain('Shop')
    expect(q('theme-conflicts')!.textContent).not.toContain('another name')
    expect(q('theme-install')).toBeNull()
  })

  it('a version whose blocks do not fit names the block, the field and both ways, with no button', async () => {
    const why =
      'shop_tile.mode. The new list leaves out c. Keep the old field and add a new field. Or in Settings › ' +
      'Block types, rename the old field to keep its values, or delete the field with what is in it. Then try again.'
    themeServer({
      [REPLACE_REVIEW]: () =>
        ok({
          review: replacement({
            installable: false,
            blocks: {
              added: [],
              changed: [],
              conflicts: [{ workspace: 'This site', block: 'shop_tile', field: 'mode', why }],
              lacking: [],
              migrated_away: [],
              more: {},
            },
          }),
        }),
    })
    await reviewing()
    const box = q('theme-block-conflicts')!.textContent!
    expect(box).toContain('shop_tile.mode')
    expect(box).toContain('Keep the old field and add a new field')
    expect(box).toContain('delete the field with what is in it')
    expect(q('theme-install')).toBeNull()
    expect(q('theme-trust')).toBeNull()
  })

  it('says what the new version does to the blocks: changed, new, left out and pages to fill in', async () => {
    themeServer({
      [REPLACE_REVIEW]: () =>
        ok({
          review: replacement({
            blocks: {
              added: [{ slug: 'shop_note', label: 'Note', workspace: 'Shop' }],
              changed: [
                {
                  slug: 'shop_tile',
                  label: 'Tile',
                  notices: ['The template no longer shows sub. The field and its contents stay.'],
                },
              ],
              conflicts: [],
              lacking: [{ slug: 'shop_tile', label: 'Tile', pages: 2, workspace: null }],
              migrated_away: [{ slug: 'shop_tile', label: 'Tile', field: 'old', workspace: null }],
              more: { added: 2 },
            },
          }),
        }),
    })
    await reviewing()
    const said = q('theme-blocks')!.textContent!
    expect(said).toContain('Note (in Shop)')
    expect(said).toContain('And 2 more.')
    expect(said).toContain('Tile: The template no longer shows sub.')
    expect(said).toContain('Tile › old')
    expect(said).toContain('2 published pages')
    expect(q('theme-block-conflicts')).toBeNull()
  })

  it('a new version with problems has no button', async () => {
    const problem = { file: 'templates/a.twig', line: 7, message: 'Not allowed.', refuses: true }
    themeServer({
      [REPLACE_REVIEW]: () =>
        ok({
          review: replacement({
            installable: false,
            check: { ...review().check, passes: false, problems: [problem] },
          }),
        }),
    })
    await reviewing()
    expect(q('theme-problems')!.textContent).toContain('templates/a.twig line 7')
    expect(q('theme-install')).toBeNull()
    expect(q('theme-trust')).toBeNull()
  })

  it('a zip of another theme says so before anything can be confirmed', async () => {
    const server = themeServer({ [REPLACE_REVIEW]: () => ok({ review: replacement() }) })
    await reviewing({ destination: 'birch', taken: null, installable: true })
    expect(q('theme-other-zip')!.textContent).toContain('birch')
    expect(q('theme-other-zip')!.textContent).toContain('aurora')
    expect(isOff('theme-install')).toBe(true)
    expect(server.to(REPLACE)).toHaveLength(0)
  })

  it('capitals in the folder’s name make it no other theme', async () => {
    const server = themeServer({
      'POST /themes/PinBirch/replace/review': () =>
        ok({ review: replacement({ destination: 'pinbirch' }) }),
      'POST /themes/PinBirch/replace': changed,
    })
    await reviewing({ destination: 'pinbirch' }, { ...card, name: 'PinBirch' })
    expect(q('theme-other-zip')).toBeNull()
    await press('theme-trust')
    await press('theme-install')
    expect(server.to('POST /themes/PinBirch/replace')).toHaveLength(1)
  })

  it('when the review does not come, it is asked for again without sending the zip again', async () => {
    let fails = true
    const server = themeServer({
      [REPLACE_REVIEW]: () => {
        if (fails) throw new TypeError('Failed to fetch')
        return ok({ review: replacement() })
      },
    })
    await reviewing()
    expect(q('theme-install')).toBeNull()
    expect(said()).toContain('could not be checked')
    fails = false
    await press('theme-review-again')
    expect(q('theme-review')).not.toBeNull()
    expect(FakeUpload.all).toHaveLength(1)
    expect(server.to(REPLACE_REVIEW)).toHaveLength(2)
  })

  it('a theme that was deleted meanwhile is said, and the upload is let go', async () => {
    const server = themeServer({
      [REPLACE_REVIEW]: () => refusal(422, 'invalid', 'There is no theme called "aurora".'),
    })
    await reviewing()
    expect(q('theme-upload-error')!.textContent).toContain('There is no theme called "aurora".')
    expect(reload).toHaveBeenCalled()
    expect(server.to(`DELETE /themes/uploads/${ID}`)).toHaveLength(1)
  })

  it('a 409 shows the new review and asks for both ticks again', async () => {
    const server = themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement() }),
      [REPLACE]: () =>
        refusal(409, 'changed', '"aurora" was replaced by someone else.', {
          review: replacement({ token: 'replace-2', goes_live_on: going(['Shop']) }),
        }),
    })
    await reviewing()
    await press('theme-trust')
    await press('theme-install')
    expect(q('theme-confirm-message')!.textContent).toContain('replaced by someone else')
    expect(q('theme-trust')!.getAttribute('aria-checked')).toBe('false')
    expect(isOff('theme-install')).toBe(true)
    await press('theme-trust')
    await press('theme-live-tick')
    await press('theme-install')
    expect(server.to(REPLACE)[1]!.body!.review).toBe('replace-2')
  })

  it('a lost answer can be sent again; closing then keeps the upload and reads the themes', async () => {
    const server = themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement() }),
      [REPLACE]: () => {
        throw new TypeError('Failed to fetch')
      },
    })
    await reviewing()
    await press('theme-trust')
    await press('theme-install')
    expect(q('theme-confirm-message')!.textContent).toContain('It is safe to press')
    await press('theme-install')
    expect(server.to(REPLACE).map((c) => c.body!.review)).toEqual(['replace-1', 'replace-1'])
    await press('theme-upload-cancel')
    expect(reload).toHaveBeenCalled()
    expect(server.to(`DELETE /themes/uploads/${ID}`)).toHaveLength(0)
  })

  it('when the upload is gone too, it looks whether the theme has changed', async () => {
    for (const [revision, words] of [
      ['two', 'has changed since'],
      ['one', 'Upload the theme again.'],
    ] as const) {
      const server = themeServer({
        [REPLACE_REVIEW]: () => ok({ review: replacement() }),
        [REPLACE]: () => refusal(409, 'changed', 'Unknown review.'),
      })
      const w = await reviewing({}, { ...card, revision: 'one' })
      server.routes[REPLACE_REVIEW] = () => refusal(404, 'gone', 'Upload the theme again.')
      reload.mockResolvedValue([{ ...card, revision }])
      await press('theme-trust')
      await press('theme-install')
      expect(said()).toContain(words)
      w.unmount()
    }
  })

  it('the same files put there by somebody else are no failure, and the themes are read', async () => {
    themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement() }),
      [REPLACE]: () => refusal(422, 'taken', '"aurora" is there already, with exactly the files.'),
    })
    await reviewing()
    await press('theme-trust')
    await press('theme-install')
    expectDone('is there already')
    expect(q('theme-install')).toBeNull()
    expect(q('theme-upload-cancel')!.textContent).toContain('Close')
    expect(reload).toHaveBeenCalledTimes(1)
  })

  it('keeps the focus in the dialog whatever comes of it', async () => {
    const answers = [
      () => {
        throw new TypeError('Failed to fetch')
      },
      () => refusal(409, 'changed', 'It changed.', { review: replacement({ token: 'replace-2' }) }),
    ]
    themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement() }),
      [REPLACE]: () => {
        loseFocus()
        return answers.shift()!()
      },
    })
    await reviewing()
    await press('theme-trust')
    await press('theme-install')
    expect(document.activeElement).toBe(q('theme-install'))
    await press('theme-install')
    expect(document.activeElement).toBe(dialog())
  })

  it('after that another zip can be chosen, and confirmed', async () => {
    themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement() }),
      [REPLACE]: () => refusal(422, 'taken', 'There is nothing left to do.'),
    })
    await reviewing()
    await press('theme-trust')
    await press('theme-install')
    expect(q('theme-install')).toBeNull()
    expect(q('theme-keeps')).toBeNull()
    await press('theme-upload-another')
    await send()
    FakeUpload.last.arrived()
    await FakeUpload.last.answer(ok({ upload: ID, review: review({ taken: 'Is taken.' }) }, 201))
    await flushPromises()
    expect(q('theme-install')).not.toBeNull()
  })

  it('promises a way back only for what can be confirmed', async () => {
    themeServer({
      [REPLACE_REVIEW]: () =>
        ok({
          review: replacement({
            installable: false,
            conflicts: [
              {
                workspace: workspace('Shop'),
                file: 'a.twig',
                line: 1,
                message: 'No.',
                refuses: true,
              },
            ] as never,
          }),
        }),
    })
    await reviewing()
    expect(q('theme-conflicts')).not.toBeNull()
    expect(q('theme-keeps')).toBeNull()
  })

  it('moves the focus to the review, and back to the menu at the end', async () => {
    const from = document.body.appendChild(document.createElement('button'))
    themeServer({ [REPLACE_REVIEW]: () => ok({ review: replacement() }) })
    const w = await reviewing()
    await w.setProps({ from })
    expect(document.activeElement).toBe(q('theme-review'))
    await w.setProps({ open: false })
    await vi.waitFor(() => expect(document.activeElement).toBe(from))
  })

  it('left while it is made, how it ended is said all the same', async () => {
    const answer = pending()
    const server = themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement({ goes_live_on: going(['Shop']) }) }),
      [REPLACE]: () => answer.promise,
    })
    const w = await reviewing()
    await press('theme-trust')
    await press('theme-live-tick')
    await press('theme-install')
    w.unmount()
    expect(notify.success).not.toHaveBeenCalled()
    answer.answer(changed())
    await flushPromises()
    expect(notify.success.mock.calls).toEqual([
      ['Aurora was replaced', 'Visitors see it on the next page view.'],
    ])
    expect(told.mock.calls).toEqual([['themes'], ['appearance']])
    expect(server.to(REPLACE)).toHaveLength(1)
  })

  it('closing while the review is made throws the upload away', async () => {
    const server = themeServer({ [REPLACE_REVIEW]: () => new Promise(() => {}) })
    const w = await reviewing()
    expect(said()).toContain('Checking')
    await press('theme-upload-cancel')
    expect(server.to(`DELETE /themes/uploads/${ID}`)).toHaveLength(1)
    expect(w.emitted('update:open')).toEqual([[false]])
  })
})

const openAction = async (
  action: 'restore' | 'delete',
  more: Record<string, unknown> = {},
): Promise<ReturnType<typeof mount>> => {
  const w = mount(ThemeActionDialog, {
    props: { open: true, action, card, reload, ...more },
    attachTo: document.body,
    global: { plugins: [createPinia(), PiniaColada] },
  })
  await flushPromises()
  return w as never
}

describe('Restore previous', () => {
  const previous = (more: Partial<ThemeReview> = {}) =>
    review({
      action: 'restore',
      card: { ...review().card, version: '1.0.0' },
      token: 'restore-1',
      ...more,
    })

  it('shows what comes back, and that it can be undone; no trust is asked for', async () => {
    const server = themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous() }),
      [RESTORE]: changed,
    })
    const w = await openAction('restore')
    expect(said()).toContain('Restore Aurora')
    expect(said()).toContain('1.0.0')
    expect(said()).toContain('1.1.0')
    expect(said()).toContain('undo')
    expect(q('theme-trust')).toBeNull()
    expect(q('theme-action')!.textContent).toContain('Restore previous version')
    q('theme-action')!.click()
    await press('theme-action') // twice
    expect(server.to(RESTORE).map((c) => c.body)).toEqual([{ review: 'restore-1', live: false }])
    expect(w.emitted('done')).toEqual([[{ live: false, left: null }]])
    expect(w.emitted('update:open')).toEqual([[false]])
  })

  it('of a live theme names the sites and needs the tick', async () => {
    const server = themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous({ goes_live_on: going([null]) }) }),
      [RESTORE]: changed,
    })
    const w = await openAction('restore')
    expect(q('theme-live-box')!.textContent).toContain('Make it live on: this site')
    expect(q('theme-action')!.textContent).toContain('Restore live theme')
    expect(isOff('theme-action')).toBe(true)
    const why = q('theme-action')!.getAttribute('aria-describedby')!
    expect(document.getElementById(why)!.textContent).toContain('Make it live on')
    await press('theme-live-tick')
    await press('theme-action')
    expect(server.to(RESTORE)[0]!.body).toEqual({ review: 'restore-1', live: true })
    expect(w.emitted('done')).toEqual([[{ live: true, left: null }]])
  })

  it('a hand-copied version comes back with problems that do not stop it', async () => {
    const problem = { file: 'templates/a.twig', line: 7, message: 'Not allowed.', refuses: true }
    themeServer({
      [RESTORE_REVIEW]: () =>
        ok({
          review: previous({ check: { ...review().check, passes: false, problems: [problem] } }),
        }),
    })
    await openAction('restore')
    expect(q('theme-problems')).toBeNull()
    expect(said()).toContain('Problems it has')
    expect(isOff('theme-action')).toBe(false)
  })

  it('one that does not work any more has no button', async () => {
    const problem = { file: 'theme.json', line: 1, message: 'Not valid.', refuses: true }
    themeServer({
      [RESTORE_REVIEW]: () =>
        ok({
          review: previous({
            installable: false,
            check: { ...review().check, passes: false, problems: [problem] },
          }),
        }),
    })
    await openAction('restore')
    expect(q('theme-problems')!.textContent).toContain('theme.json line 1')
    expect(q('theme-action')).toBeNull()
  })

  it('a 409 with a review shows that one and what changed; without one it asks', async () => {
    const answers = [
      refusal(409, 'changed', '"Shop" would now use "aurora" as its theme.', {
        review: previous({ token: 'restore-2', goes_live_on: going(['Shop']) }),
      }),
      refusal(409, 'changed', 'It may have changed already: look at it first.'),
      changed(),
    ]
    let reviews = 0
    const server = themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous({ token: `asked-${++reviews}` }) }),
      [RESTORE]: () => answers.shift()!,
    })
    await openAction('restore')
    await press('theme-action')
    expect(q('theme-confirm-message')!.textContent).toContain('would now use')
    expect(isOff('theme-action')).toBe(true)
    await press('theme-live-tick')
    await press('theme-action')
    // Not done again by itself: the owner looks, and presses.
    expect(q('theme-confirm-message')!.textContent).toContain('look at it first')
    expect(reload).toHaveBeenCalled()
    await press('theme-action')
    expect(server.to(RESTORE).map((c) => c.body!.review)).toEqual([
      'asked-1',
      'restore-2',
      'asked-2',
    ])
  })

  it('when somebody else did it first it is done, and no failure', async () => {
    themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous() }),
      [RESTORE]: () =>
        refusal(422, 'taken', '"aurora" is there already. There is nothing left to do.'),
    })
    await openAction('restore')
    await press('theme-action')
    expectDone('nothing left to do')
    expect(reload).toHaveBeenCalledTimes(1)
  })

  it('the list that is read again after that does not start the dialog afresh', async () => {
    const server = themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous() }),
      [RESTORE]: () => refusal(422, 'taken', 'There is nothing left to do.'),
    })
    const w = await openAction('restore')
    await press('theme-action')
    await w.setProps({ card: { ...card, version: '3.0.0' } }) // the same theme, read again
    await flushPromises()
    expectDone('nothing left to do')
    expect(server.to(RESTORE_REVIEW)).toHaveLength(1)
  })

  it('a previous version that cannot be used says why, though the menu offered it', async () => {
    const why = 'The previous version of "aurora" is not on the server any more, or cannot be read.'
    themeServer({ [RESTORE_REVIEW]: () => refusal(422, 'invalid', why) })
    expect(card.has_previous).toBe(true)
    await openAction('restore')
    expect(q('theme-action-error')!.textContent).toContain(why)
    expect(q('theme-action')).toBeNull()
    expect(q('theme-action-cancel')!.textContent).toContain('Close')
  })

  it('moves the focus to the review, and keeps it in the dialog whatever comes of it', async () => {
    const answers = [
      () => {
        throw new TypeError('Failed to fetch')
      },
      () =>
        refusal(409, 'changed', '"Shop" would now use it.', {
          review: previous({ token: 'restore-2', goes_live_on: going(['Shop']) }),
        }),
    ]
    themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous() }),
      [RESTORE]: () => {
        loseFocus()
        return answers.shift()!()
      },
    })
    await openAction('restore')
    expect(document.activeElement).toBe(q('theme-review'))
    q('theme-action')!.focus()
    await press('theme-action') // lost: it can be pressed again
    expect(document.activeElement).toBe(q('theme-action'))
    await press('theme-action') // 409: there is something to tick first
    expect(isOff('theme-action')).toBe(true)
    expect(document.activeElement).toBe(dialog())
  })

  it('promises that it can be undone only where it can be done', async () => {
    themeServer({
      [RESTORE_REVIEW]: () =>
        ok({
          review: previous({
            installable: false,
            conflicts: [
              {
                workspace: workspace('Shop'),
                file: 'a.twig',
                line: 1,
                message: 'No.',
                refuses: true,
              },
            ] as never,
          }),
        }),
    })
    await openAction('restore')
    expect(q('theme-conflicts')).not.toBeNull()
    expect(said()).not.toContain('can undo this')
  })

  it('left while it is made: a refusal, a lost answer and what is done already are said', async () => {
    for (const [end, kind, title, calls] of [
      [
        (a: ReturnType<typeof pending>) => a.answer(refusal(409, 'changed', 'It changed.')),
        'error',
        'Aurora was not restored',
        [['themes']],
      ],
      [
        (a: ReturnType<typeof pending>) => a.lose(),
        'warning',
        'It is not known whether Aurora was restored',
        [['themes'], ['appearance']],
      ],
      [
        (a: ReturnType<typeof pending>) => a.answer(refusal(422, 'taken', 'Nothing left to do.')),
        'success',
        'Nothing left to do.',
        [['themes']],
      ],
    ] as const) {
      for (const mock of [told, ...Object.values(notify)]) mock.mockReset()
      const answer = pending()
      const server = themeServer({
        [RESTORE_REVIEW]: () => ok({ review: previous() }),
        [RESTORE]: () => answer.promise,
      })
      const w = await openAction('restore')
      await press('theme-action')
      w.unmount()
      end(answer)
      await flushPromises()
      expect(JSON.stringify(notify[kind].mock.calls)).toContain(title)
      expect(Object.values(notify).flatMap((mock) => mock.mock.calls)).toHaveLength(1)
      expect(told.mock.calls).toEqual(calls)
      expect(server.to(RESTORE_REVIEW)).toHaveLength(1) // nobody is there to look at another
    }
  })

  it('a lost answer can be sent again; closing then reads the themes', async () => {
    const server = themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous() }),
      [RESTORE]: () => {
        throw new TypeError('Failed to fetch')
      },
    })
    const w = await openAction('restore')
    await press('theme-action')
    expect(said()).toContain('It is safe to press')
    await press('theme-action')
    expect(server.to(RESTORE).map((c) => c.body!.review)).toEqual(['restore-1', 'restore-1'])
    await press('theme-action-cancel')
    expect(w.emitted('update:open')).toEqual([[false]])
    await w.setProps({ open: false })
    w.unmount()
    expect(reload).toHaveBeenCalledTimes(1)
  })

  it('stays open while it works, and drops the review of a closed dialog', async () => {
    themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous() }),
      [RESTORE]: () => new Promise(() => {}),
    })
    const w = await openAction('restore')
    await press('theme-action')
    expect(isOff('theme-action-cancel')).toBe(true)
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await flushPromises()
    expect(w.emitted('update:open')).toBeUndefined()
    w.unmount()

    let late: (r: Response) => void = () => {}
    themeServer({ [RESTORE_REVIEW]: () => new Promise((yes) => (late = yes)) })
    const closed = await openAction('restore')
    await press('theme-action-cancel')
    expect(q('theme-action-error')).toBeNull() // it fades out: giving up is no failure
    await closed.setProps({ open: false })
    const first = late
    themeServer({ [RESTORE_REVIEW]: () => new Promise(() => {}) })
    await closed.setProps({ open: true })
    first(ok({ review: previous() }))
    await flushPromises()
    expect(q('theme-review')).toBeNull()
  })

  it('a review that does not come can be asked for again; one that cannot be says why', async () => {
    let answer = () => new Response('', { status: 500 })
    themeServer({ [RESTORE_REVIEW]: () => answer() })
    await openAction('restore')
    expect(q('theme-action')).toBeNull()
    answer = () => refusal(422, 'invalid', '"aurora" has no previous version to go back to.')
    await press('theme-review-again')
    expect(said()).toContain('has no previous version to go back to.')
    expect(q('theme-review-again')).toBeNull()
    expect(reload).toHaveBeenCalledTimes(1)
  })
})

describe('Delete', () => {
  const folder = 'The folder "themes/aurora" on the server is deleted too, with everything in it.'

  it('says what goes for good, offers Download first, and sends the review’s token', async () => {
    const server = themeServer({
      [DELETE_REVIEW]: () =>
        ok({
          review: deleteReview({
            token: 'delete-1',
            notices: [folder],
            overridden: [{ workspace: workspace('Shop'), files: ['layout.twig'], more: 0 }],
            // A site that is not active chose it. That is in the notices, and takes no tick.
            reserved: {
              render_theme: false,
              workspaces: [workspace('Old', { active: false })],
            },
          }),
        }),
      [DELETE]: () => ok({ theme: 'aurora', themes: ['default'], left_behind: null }),
    })
    const w = await openAction('delete')
    expect(said()).toContain('Delete Aurora')
    expect(said()).toContain('every version')
    expect(said()).toContain('cannot be undone')
    expect(q('theme-notices')!.textContent).toContain(folder)
    expect(q('theme-overridden')!.textContent).toContain('switched off')
    expect(q('theme-overridden')!.textContent).toContain('In Shop (1)')
    expect(said()).not.toContain('0 templates')
    expect(q('theme-live-box')).toBeNull()
    expect(q('theme-delete-download')).not.toBeNull()
    q('theme-action')!.click()
    await press('theme-action') // twice
    expect(server.to(DELETE).map((c) => c.body)).toEqual([{ review: 'delete-1' }])
    expect(w.emitted('done')).toEqual([[{ live: false, left: null }]])
    expect(w.emitted('update:open')).toEqual([[false]])
  })

  it('Download opens over it, and Delete is still there afterwards', async () => {
    const server = themeServer({
      [DELETE_REVIEW]: () => ok({ review: deleteReview() }),
      'GET /themes/aurora/download/check?overrides=1': () =>
        ok({ left_out: [], problems: [], more: { left_out: 0, problems: 0 } }),
    })
    await openAction('delete')
    await press('theme-delete-download')
    expect(q('theme-download')).not.toBeNull()
    expect(server.to('GET /themes/aurora/download/check?overrides=1')).toHaveLength(1)
    expect(q('theme-action')).not.toBeNull()
  })

  it('says what it said until it is closed', async () => {
    const server = themeServer({
      [DELETE_REVIEW]: () => ok({ review: deleteReview() }),
      [DELETE]: () => ok({ theme: 'aurora', themes: ['default'], left_behind: null }),
    })
    const w = await openAction('delete')
    await press('theme-action')
    expect(w.emitted('update:open')).toEqual([[false]])
    // The page has not closed it yet, as while it fades out.
    expect(said()).not.toContain('Looking where')
    expect(said()).toContain('This deletes the theme for good')
    await press('theme-action') // a second press, as it fades out
    expect(server.to(DELETE)).toHaveLength(1)
    await w.setProps({ open: false })
    await w.setProps({ open: true })
    await flushPromises()
    expect(q('theme-action')).not.toBeNull()
    expect(isOff('theme-action')).toBe(false)
  })

  it('left while it is made, what stayed on the server is said too', async () => {
    const answer = pending()
    themeServer({
      [DELETE_REVIEW]: () => ok({ review: deleteReview() }),
      [DELETE]: () => answer.promise,
    })
    const w = await openAction('delete')
    await press('theme-action')
    w.unmount()
    answer.answer(ok({ theme: 'aurora', themes: ['default'], left_behind: 'Some files stay.' }))
    await flushPromises()
    expect(notify.success.mock.calls).toEqual([['Aurora was deleted', 'Some files stay.']])
    expect(told.mock.calls).toEqual([['themes']])
  })

  it('refused, it does not say what would happen', async () => {
    themeServer({
      [DELETE_REVIEW]: () =>
        ok({
          review: deleteReview({
            installable: false,
            in_use: ['It is the chosen theme of "Shop".'],
            notices: ['The folder "themes/aurora" on the server is deleted too.'],
            overridden: [{ workspace: workspace('Shop'), files: ['a.twig'], more: 0 }] as never,
          }),
        }),
    })
    await openAction('delete')
    expect(q('theme-in-use')).not.toBeNull()
    expect(said()).not.toContain('switched off')
    expect(said()).not.toContain('What else happens')
    expect(said()).not.toContain('is deleted too')
  })

  it('the focus goes to the gallery where the menu is gone', async () => {
    themeServer({ [DELETE_REVIEW]: () => ok({ review: deleteReview() }) })
    const gallery = document.body.appendChild(document.createElement('div'))
    gallery.innerHTML = '<button tabindex="-1"></button><button tabindex="0"></button>'
    gallery.dataset.test = 'theme-gallery'
    const from = document.body.appendChild(document.createElement('button'))
    const w = await openAction('delete', { from })
    from.remove()
    await w.setProps({ open: false })
    await vi.waitFor(() => expect(document.activeElement).toBe(gallery.lastElementChild))
  })

  it('a download goes on when the list is read again', async () => {
    const CHECK = 'GET /themes/aurora/download/check?overrides=1'
    const server = themeServer({
      [CHECK]: () => ok({ left_out: [], problems: [], more: { left_out: 0, problems: 0 } }),
    })
    const w = mount(ThemeDownloadDialog, { props: { open: true, card }, attachTo: document.body })
    await flushPromises()
    await w.setProps({ card: { ...card, version: '3.0.0' } })
    await flushPromises()
    expect(server.to(CHECK)).toHaveLength(1)
    w.unmount()
  })

  it('a theme in use has no button, only what keeps it', async () => {
    themeServer({
      [DELETE_REVIEW]: () =>
        ok({
          review: deleteReview({
            installable: false,
            in_use: [
              'It is the chosen theme of "Shop".',
              'RENDER_THEME names it on the server.',
              'It is the chosen theme of "<b>x</b>".',
            ],
          }),
        }),
    })
    await openAction('delete')
    expect(q('theme-in-use')!.textContent).toContain('It is the chosen theme of "Shop".')
    expect(q('theme-in-use')!.textContent).toContain('RENDER_THEME names it on the server.')
    expect(q('theme-in-use')!.textContent).toContain('<b>x</b>')
    expect(q('theme-action')).toBeNull()
    expect(said()).not.toContain('cannot be undone')
    expect(q('theme-problems')).toBeNull()
  })

  it('what stays on the server is said until it is closed', async () => {
    const left =
      'Some of its files are still on the server: a page or a job is reading them, or they cannot be ' +
      'removed. A later change of a theme tries again.'
    themeServer({
      [DELETE_REVIEW]: () => ok({ review: deleteReview() }),
      [DELETE]: () => ok({ theme: 'aurora', themes: ['default'], left_behind: left }),
    })
    const w = await openAction('delete')
    await press('theme-action')
    expect(w.emitted('done')).toEqual([[{ live: false, left }]])
    expect(w.emitted('update:open')).toBeUndefined()
    expect(q('theme-left-behind')!.textContent).toContain(left)
    expect(said()).toContain('Aurora is deleted')
    expect(q('theme-left-behind')!.textContent).toContain('The theme is deleted')
    expect(q('theme-action')).toBeNull()
    await press('theme-action-cancel')
    expect(w.emitted('update:open')).toEqual([[false]])
  })

  it('used since the review: the new one says by whom, and has no button', async () => {
    themeServer({
      [DELETE_REVIEW]: () => ok({ review: deleteReview() }),
      [DELETE]: () =>
        refusal(409, 'changed', '"Shop" now uses "aurora" as its theme.', {
          review: deleteReview({
            installable: false,
            in_use: ['It is the chosen theme of "Shop".'],
          }),
        }),
    })
    await openAction('delete')
    await press('theme-action')
    expect(q('theme-confirm-message')!.textContent).toContain('now uses')
    expect(q('theme-in-use')).not.toBeNull()
    expect(q('theme-action')).toBeNull()
  })

  it('when somebody else deleted it first it is done, and no failure', async () => {
    themeServer({
      [DELETE_REVIEW]: () => ok({ review: deleteReview() }),
      [DELETE]: () =>
        refusal(422, 'taken', '"aurora" is deleted already. There is nothing left to do.'),
    })
    reload.mockResolvedValue([])
    await openAction('delete')
    await press('theme-action')
    expectDone('is deleted already')
    expect(said()).not.toContain('This deletes the theme')
    expect(reload).toHaveBeenCalledTimes(1)
  })

  it('deleted after all, though its answer was lost: it says so', async () => {
    let isGone = false
    themeServer({
      [DELETE_REVIEW]: () =>
        isGone
          ? refusal(422, 'invalid', 'There is no theme called "aurora".')
          : ok({ review: deleteReview() }),
      [DELETE]: () => {
        if (isGone) return refusal(409, 'changed', 'The theme may be gone already.')
        isGone = true
        throw new TypeError('Failed to fetch')
      },
    })
    reload.mockResolvedValue([])
    await openAction('delete')
    await press('theme-action')
    expect(said()).toContain('It is safe to press')
    await press('theme-action')
    expect(said()).toContain('There is no theme called "aurora".')
    expect(reload).toHaveBeenCalled()
    expect(q('theme-action')).toBeNull()
  })

  it('a refusal is said with its reason, and can be tried again', async () => {
    const server = themeServer({
      [DELETE_REVIEW]: () => ok({ review: deleteReview() }),
      [DELETE]: () => refusal(409, 'busy', 'Another theme is being changed. Try again.'),
    })
    await openAction('delete')
    await press('theme-action')
    expect(q('theme-confirm-message')!.textContent).toContain('Another theme is being changed')
    await press('theme-action')
    expect(server.to(DELETE)).toHaveLength(2)
  })
})

// The list itself, and what goes on by itself, are in contentLoss.spec: here it is what the dialogs make of it.
describe('content that would disappear', () => {
  const GO_ON = (search: string) => `POST /content-loss/${search}/continue`
  const searching = (more: Partial<ContentLoss> = {}) =>
    contentLoss({ complete: false, progress: 30, rows: [], ...more })
  const harmless = (more: Partial<ContentLoss> = {}) =>
    contentLoss({
      asks: false,
      totals: { seen: 0, drafts: 1, saved_sections: 0 },
      rows: [lossRow({ seen: false })],
      ...more,
    })
  const gone = () => refusal(404, 'gone', 'This search is not there any more. Start again.')
  const goingLive = { goes_live_on: going(['Shop']) }
  const isTicked = (name: string) => q(name)!.getAttribute('aria-checked') === 'true'
  /** Why the button is off, as a screen reader gets it. */
  const whyNot = (name: string) => {
    const id = q(name)!.getAttribute('aria-describedby')
    return id === null ? '' : document.getElementById(id)!.textContent!.trim()
  }
  const global = () => ({ plugins: [createPinia(), PiniaColada] })

  const stubs = { ...config.global.stubs }
  beforeEach(() => {
    config.global.stubs = {
      ...stubs,
      RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' },
    }
  })
  afterEach(() => {
    config.global.stubs = stubs
  })

  async function choose(destination = 'aurora') {
    const input = document.querySelector<HTMLInputElement>('input[type="file"]')!
    const file = new File(['x'], 'aurora.zip', { type: 'application/zip' })
    Object.defineProperty(input, 'files', { value: [file], configurable: true })
    await import('@/stores/tenant')
    input.dispatchEvent(new Event('change', { bubbles: true }))
    await flushPromises()
    FakeUpload.last.arrived()
    return async (first: Partial<ThemeReview> = {}) => {
      await FakeUpload.last.answer(
        ok({ upload: ID, review: review({ destination, ...first }) }, 201),
      )
      await flushPromises()
    }
  }
  async function openReplace() {
    const w = mount(ThemeUploadDialog, {
      props: { open: true, manage, reload, replaces: card },
      attachTo: document.body,
      global: global(),
    })
    await flushPromises()
    await (
      await choose()
    )()
    return w
  }
  async function openInstall(first: Partial<ThemeReview>) {
    const w = mount(ThemeUploadDialog, {
      props: { open: true, manage, reload },
      attachTo: document.body,
      global: global(),
    })
    await flushPromises()
    await (
      await choose()
    )(first)
    return w
  }
  const openRestore = () => openAction('restore', {})
  const replacement = (disappears: ContentLoss | null, more: Partial<ThemeReview> = {}) =>
    review({ action: 'replace', token: 'replace-1', ...goingLive, disappears, ...more })
  const previous = (disappears: ContentLoss | null, more: Partial<ThemeReview> = {}) =>
    review({ action: 'restore', token: 'restore-1', ...goingLive, disappears, ...more })
  const tickBoth = async () => {
    await press('theme-trust')
    await press('theme-live-tick')
  }

  it('is listed after the other ticks, and takes one of its own', async () => {
    const server = themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement(contentLoss()) }),
      [REPLACE]: changed,
    })
    const w = await openReplace()
    const notice = q('content-loss')!
    expect(notice.textContent).toContain('This version does not show the “Card” block.')
    expect(notice.textContent).toContain('It shows again if you restore the previous version.')
    expect(notice.textContent).toContain('About us')
    for (const before of ['theme-live-box', 'theme-trust-box']) {
      expect(q(before)!.compareDocumentPosition(notice)).toBe(Node.DOCUMENT_POSITION_FOLLOWING)
    }
    expect(whyNot('theme-install')).toContain('Tick the three boxes above')
    await tickBoth()
    expect(isOff('theme-install')).toBe(true)
    expect(whyNot('theme-install')).toBe(
      'Tick “Hide these blocks from visitors” above to replace it.',
    )
    await press('content-loss-tick')
    expect(whyNot('theme-install')).toBe('')
    await press('theme-install')
    expect(server.to(REPLACE).map((c) => c.body)).toEqual([
      { review: 'replace-1', trust: true, live: true, hide_blocks: 'search000001' },
    ])
    expect(w.emitted('replaced')).toEqual([[{ live: true }]])
  })

  it('is not spoken of where there is none', async () => {
    const server = themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement(null) }),
      [REPLACE]: changed,
    })
    await openReplace()
    expect(q('content-loss')).toBeNull()
    await tickBoth()
    await press('theme-install')
    expect(server.to(REPLACE)[0]!.body).toEqual({ review: 'replace-1', trust: true, live: true })
    expect(server.calls.some((c) => c.path.includes('locales'))).toBe(false)
  })

  it('is looked for to the end by itself, and the button waits', async () => {
    const first = pending()
    const server = themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous(searching()) }),
      [GO_ON('search000001')]: () => first.promise,
      [GO_ON('search000002')]: () => ok({ loss: contentLoss({ search: 'search000003' }) }),
      [RESTORE]: changed,
    })
    await openRestore()
    expect(q('content-loss')!.querySelector('[role="progressbar"]')).not.toBeNull()
    await press('theme-live-tick')
    expect(isOff('theme-action')).toBe(true)
    expect(whyNot('theme-action')).toContain('still looking')
    first.answer(ok({ loss: searching({ search: 'search000002', progress: 60 }) }))
    await flushPromises()
    expect(q('content-loss')!.textContent).toContain('It shows again if you restore again.')
    expect(isOff('theme-action')).toBe(true)
    expect(whyNot('theme-action')).toContain('Hide these blocks from visitors')
    expect(isTicked('theme-live-tick')).toBe(true)
    await press('content-loss-tick')
    await press('theme-action')
    expect(server.to(RESTORE).map((c) => c.body)).toEqual([
      { review: 'restore-1', live: true, hide_blocks: 'search000003' },
    ])
  })

  it('asks for nothing where visitors lose none of it, and changes nothing by itself', async () => {
    const server = themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous(searching()) }),
      [GO_ON('search000001')]: () => ok({ loss: harmless() }),
      [RESTORE]: changed,
    })
    await openRestore()
    expect(q('content-loss')).toBeNull()
    await press('theme-live-tick')
    expect(isOff('theme-action')).toBe(false)
    expect(server.to(RESTORE)).toHaveLength(0)
    await press('theme-action')
    expect(server.to(RESTORE)[0]!.body).toEqual({ review: 'restore-1', live: true })
  })

  it('says that the list has changed, and confirms the new one with its review', async () => {
    const newer = contentLoss({
      search: 'search000009',
      totals: { seen: 2, drafts: 0, saved_sections: 0 },
      rows: [lossRow(), lossRow({ title: 'Opening hours' })],
    })
    const answers = [wouldHide(newer, replacement(null, { token: 'replace-2' })), changed()]
    const server = themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement(contentLoss()) }),
      [REPLACE]: () => answers.shift()!,
    })
    await openReplace()
    await tickBoth()
    await press('content-loss-tick')
    await press('theme-install')
    expect(q('content-loss-note')!.textContent).toContain('The list has changed')
    expect(q('content-loss')!.textContent).toContain('Opening hours')
    expect(q('theme-confirm-message')!.textContent).toContain('nothing was changed yet')
    expect(document.activeElement).toBe(q('content-loss'))
    for (const tick of ['theme-trust', 'theme-live-tick', 'content-loss-tick']) {
      expect(isTicked(tick)).toBe(false)
    }
    expect(isOff('theme-install')).toBe(true)
    await tickBoth()
    await press('content-loss-tick')
    await press('theme-install')
    expect(server.to(REPLACE)[1]!.body).toEqual({
      review: 'replace-2',
      trust: true,
      live: true,
      hide_blocks: 'search000009',
    })
  })

  it('goes on by itself with what was confirmed, where no new review came', async () => {
    const found = pending()
    const answers = [wouldHide(searching({ search: 'search000005' }), null), changed()]
    const server = themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous(null) }),
      [RESTORE]: () => answers.shift()!,
      [GO_ON('search000005')]: () => found.promise,
    })
    const w = await openRestore()
    await press('theme-live-tick')
    await press('theme-action')
    expect(q('content-loss')!.textContent).toContain('Looking for content')
    expect(isOff('theme-action')).toBe(true)
    await press('theme-live-tick') // off: what was pressed is what counts
    found.answer(ok({ loss: harmless({ search: 'search000006' }) }))
    await flushPromises()
    expect(server.to(RESTORE).map((c) => c.body)).toEqual([
      { review: 'restore-1', live: true },
      { review: 'restore-1', live: true, hide_blocks: 'search000006' },
    ])
    expect(w.emitted('done')).toEqual([[{ live: true, left: null }]])
    expect(w.emitted('update:open')).toEqual([[false]])
  })

  it('that was complete already goes on at once, where no new review came', async () => {
    const answers = [wouldHide(harmless({ search: 'search000005' }), null), changed()]
    const server = themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous(null) }),
      [RESTORE]: () => answers.shift()!,
    })
    const w = await openRestore()
    await press('theme-live-tick')
    await press('theme-action')
    expect(server.to(RESTORE)[1]!.body!.hide_blocks).toBe('search000005')
    expect(w.emitted('done')).toHaveLength(1)
  })

  it('whose search is gone gets a new review, once', async () => {
    let reviews = 0
    const server = themeServer({
      [RESTORE_REVIEW]: () =>
        ok({ review: previous(searching(), { token: `restore-${++reviews}` }) }),
      [GO_ON('search000001')]: gone,
      [RESTORE]: changed,
    })
    await openRestore()
    expect(server.to(RESTORE_REVIEW)).toHaveLength(2)
    expect(server.to(RESTORE)).toHaveLength(0)
    expect(q('content-loss')!.textContent).toContain('This search is not there any more')
    expect(whyNot('theme-action')).toContain('could not finish looking')
    server.routes[GO_ON('search000001')] = () => ok({ loss: contentLoss() })
    await press('content-loss-again')
    expect(server.to(RESTORE_REVIEW)).toHaveLength(3)
    await press('theme-live-tick')
    await press('content-loss-tick')
    await press('theme-action')
    expect(server.to(RESTORE)[0]!.body!.review).toBe('restore-3')
  })

  it('whose list is too old is made again by the button', async () => {
    const places = { totals: { seen: 60, drafts: 0, saved_sections: 0 } }
    const next = contentLoss({ search: 'search000002', ...places })
    const server = themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous(contentLoss(places)) }),
      'GET /content-loss/search000001?offset=50&limit=200': gone,
      [RESTORE]: () => wouldHide(next, previous(null, { token: 'restore-2' })),
    })
    await openRestore()
    await press('theme-live-tick')
    await press('content-loss-all')
    expect(q('content-loss')!.textContent).toContain('nothing was changed')
    expect(q('content-loss')!.textContent).toContain('Press “Restore live theme” for a new one.')
    expect(isOff('theme-action')).toBe(false)
    await press('theme-action')
    expect(server.to(RESTORE)[0]!.body).toEqual({ review: 'restore-1', live: true })
    expect(q('content-loss-tick')).not.toBeNull()
    expect(isTicked('content-loss-tick')).toBe(false)
  })

  it('keeps the list and the tick where something else was in the way', async () => {
    const server = themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous(contentLoss()) }),
      [RESTORE]: () => refusal(409, 'busy', 'Content is being published just now.'),
    })
    await openRestore()
    await press('theme-live-tick')
    await press('content-loss-tick')
    await press('theme-action')
    expect(q('theme-confirm-message')!.textContent).toContain('being published just now')
    await press('theme-action')
    const [one, other] = server.to(RESTORE).map((c) => c.body)
    expect(one).toEqual({ review: 'restore-1', live: true, hide_blocks: 'search000001' })
    expect(other).toEqual(one)
  })

  it('belongs to the name: another one ends the search and starts with its own', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    try {
      const late = pending()
      const named = `POST /themes/uploads/${ID}/review`
      const server = themeServer({
        [named]: () =>
          ok({
            review: review({
              destination: 'birch',
              token: 'birch-1',
              ...goingLive,
              disappears: contentLoss({ search: 'birch0000001', blocks: { lostnest: 'Nest' } }),
            }),
          }),
        [GO_ON('search000001')]: () => late.promise,
        'POST /themes/install': changed,
      })
      const w = await openInstall({ ...goingLive, disappears: searching() })
      expect(q('content-loss')!.textContent).toContain('this theme would hide')
      const input = q('theme-name') as HTMLInputElement
      input.value = 'birch'
      input.dispatchEvent(new Event('input', { bubbles: true }))
      await flushPromises()
      expect(q('content-loss')).toBeNull()
      expect(isOff('theme-install')).toBe(true)
      vi.advanceTimersByTime(700)
      await flushPromises()
      late.answer(ok({ loss: contentLoss() }))
      await flushPromises()
      const notice = q('content-loss')!.textContent!
      expect(notice).toContain('This theme does not show the “Nest” block.')
      expect(notice).toContain('It shows again when a theme that has this block is used.')
      expect(q('content-loss-note')).toBeNull()
      await tickBoth()
      await press('content-loss-tick')
      await press('theme-install')
      expect(server.to('POST /themes/install')[0]!.body).toEqual({
        review: 'birch-1',
        trust: true,
        live: true,
        hide_blocks: 'birch0000001',
      })
      w.unmount()
    } finally {
      vi.useRealTimers()
    }
  })

  it('is there again where the name is put back before another one was asked about', async () => {
    const server = themeServer()
    await openInstall({ ...goingLive, disappears: contentLoss() })
    await press('content-loss-tick')
    for (const name of ['aurora2', 'aurora']) {
      const input = q('theme-name') as HTMLInputElement
      input.value = name
      input.dispatchEvent(new Event('input', { bubbles: true }))
      await flushPromises()
    }
    expect(q('content-loss')!.textContent).toContain('“Card”')
    expect(isTicked('content-loss-tick')).toBe(false)
    expect(server.to(`POST /themes/uploads/${ID}/review`)).toHaveLength(0)
  })

  it('ends with the zip it is about, and with the dialog', async () => {
    const answers = [pending(), pending()]
    let asked = 0
    const server = themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement(searching()) }),
      [GO_ON('search000001')]: () => answers[asked++]!.promise,
    })
    const w = await openReplace()
    await press('theme-upload-another')
    expect(q('content-loss')).toBeNull()
    answers[0]!.answer(ok({ loss: searching() }))
    await flushPromises()
    expect(server.to(GO_ON('search000001'))).toHaveLength(1)
    w.unmount()

    server.routes[RESTORE_REVIEW] = () => ok({ review: previous(searching()) })
    await openRestore()
    await press('theme-action-cancel')
    answers[1]!.answer(ok({ loss: searching() }))
    await flushPromises()
    expect(server.to(GO_ON('search000001'))).toHaveLength(2)
  })

  it('is not listed for what cannot be confirmed anyway', async () => {
    const server = themeServer()
    await openInstall({
      ...goingLive,
      installable: false,
      taken: 'Is taken.',
      disappears: searching(),
    })
    expect(q('content-loss')).toBeNull()
    expect(server.to(GO_ON('search000001'))).toHaveLength(0)
  })

  it('is asked about when a theme is duplicated, too', async () => {
    const copy = (more: Partial<ThemeReview> = {}) =>
      review({
        action: 'duplicate',
        destination: 'copy',
        source: 'aurora',
        token: 'copy-1',
        ...goingLive,
        disappears: contentLoss({ blocks: { lostcard: 'Card', lostnest: 'Nest' } }),
        ...more,
      })
    const server = themeServer({
      'POST /themes/duplicate/review': () => ok({ review: copy() }),
      'POST /themes': () => ok({ theme: 'copy', themes: ['aurora', 'copy'], notice: null }),
    })
    const w = mount(DuplicateThemeDialog, {
      props: { open: true, from: 'aurora' },
      attachTo: document.body,
      global: global(),
    })
    await flushPromises()
    const input = q('clone-theme-name') as HTMLInputElement
    input.value = 'copy'
    input.dispatchEvent(new Event('input', { bubbles: true }))
    await flushPromises()
    await press('clone-theme-submit')
    expect(q('content-loss')!.textContent).toContain(
      'They show again when a theme that has these blocks is used.',
    )
    expect(whyNot('clone-theme-submit')).toContain('Tick both boxes above')
    await press('theme-live-tick')
    expect(isOff('clone-theme-submit')).toBe(true)
    await press('content-loss-tick')
    await press('clone-theme-submit')
    expect(server.to('POST /themes').map((c) => c.body)).toEqual([
      { review: 'copy-1', live: true, hide_blocks: 'search000001' },
    ])
    expect(w.emitted('created')).toHaveLength(1)
  })

  const notice = 'The connection was lost in that moment. Look at your latest pages.'
  it.each([false, true])(
    'what may have been published meanwhile stays on the screen (page left: %s)',
    async (isLeft) => {
      const answer = pending()
      themeServer({
        [RESTORE_REVIEW]: () => ok({ review: previous(contentLoss()) }),
        [RESTORE]: () => answer.promise,
      })
      const w = await openRestore()
      await press('theme-live-tick')
      await press('content-loss-tick')
      await press('theme-action')
      if (isLeft) w.unmount()
      answer.answer(ok({ theme: 'aurora', themes: ['default', 'aurora'], notice }))
      await flushPromises()
      expect(notify.warning.mock.calls).toEqual([
        ['Look at your latest pages', notice, { stays: true }],
      ])
    },
  )

  it.each([
    ['busy', () => refusal(409, 'busy', 'Another theme is being changed.')],
    ['lock', () => refusal(503, 'lock', 'The database could not keep others out.')],
    [
      'no answer',
      () => {
        throw new TypeError('Failed to fetch')
      },
    ],
  ])(
    'does not wait for a search that is gone, where starting it again ends in %s',
    async (_, end) => {
      const answers = [() => wouldHide(searching(), null), end, changed]
      const server = themeServer({
        [RESTORE_REVIEW]: () => ok({ review: previous(null) }),
        [RESTORE]: () => answers.shift()!(),
        [GO_ON('search000001')]: gone,
      })
      const w = await openRestore()
      await press('theme-live-tick')
      await press('theme-action')
      expect(server.to(RESTORE)).toHaveLength(2)
      expect(q('content-loss')).toBeNull()
      expect(q('theme-confirm-message')).not.toBeNull()
      expect(isOff('theme-action')).toBe(false)
      await press('theme-action')
      expect(server.to(RESTORE)[2]!.body).toEqual({ review: 'restore-1', live: true })
      expect(w.emitted('done')).toHaveLength(1)
    },
  )

  it('goes on with its new review where the same name is typed again', async () => {
    const next = pending()
    const server = themeServer({
      [GO_ON('search000001')]: gone,
      [`POST /themes/uploads/${ID}/review`]: () => next.promise,
    })
    await openInstall({ ...goingLive, disappears: searching() })
    for (const name of ['aurora ', 'aurora']) {
      const input = q('theme-name') as HTMLInputElement
      input.value = name
      input.dispatchEvent(new Event('input', { bubbles: true }))
      await flushPromises()
    }
    next.answer(
      ok({ review: review({ token: 'token-2', ...goingLive, disappears: contentLoss() }) }),
    )
    await flushPromises()
    expect(server.to(`POST /themes/uploads/${ID}/review`)).toHaveLength(1)
    expect(q('content-loss-tick')).not.toBeNull()
  })

  it('promises the version of now back only where it is kept', async () => {
    for (const keeps_current of [false, null, undefined]) {
      themeServer({
        [REPLACE_REVIEW]: () => ok({ review: replacement(contentLoss(), { keeps_current }) }),
      })
      const w = await openReplace()
      expect(q('theme-keeps')).toBeNull()
      expect(q('content-loss')!.textContent).not.toContain('restore the previous version')
      expect(q('content-loss')!.textContent).toContain(
        'It shows again when a theme that has this block is used.',
      )
      w.unmount()
    }
    themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous(contentLoss(), { keeps_current: false }) }),
    })
    await openRestore()
    expect(said()).not.toContain('can undo this')
    expect(said()).not.toContain('if you restore again')
  })

  it('gets the focus where it comes without a review, complete or not', async () => {
    for (const found of [searching(), contentLoss()]) {
      themeServer({
        [RESTORE_REVIEW]: () => ok({ review: previous(null) }),
        [RESTORE]: () => wouldHide(found, null),
        [GO_ON('search000001')]: () => new Promise(() => {}),
      })
      const w = await openRestore()
      await press('theme-live-tick')
      await press('theme-action')
      expect(document.activeElement).toBe(q('content-loss'))
      w.unmount()
    }
  })

  const REVIEW_COPY = 'POST /themes/duplicate/review'
  const copyOf = (destination: string, more: Partial<ThemeReview> = {}) =>
    review({ action: 'duplicate', destination, source: 'aurora', token: destination, ...more })
  async function openDuplicate() {
    mount(DuplicateThemeDialog, {
      props: { open: true, from: 'aurora' },
      attachTo: document.body,
      global: global(),
    })
    await flushPromises()
  }
  async function copyTo(name: string) {
    const input = q('clone-theme-name') as HTMLInputElement
    input.value = name
    input.dispatchEvent(new Event('input', { bubbles: true }))
    await flushPromises()
    await press('clone-theme-submit')
  }

  it('gets the focus in Duplicate too, where no review was shown before', async () => {
    themeServer({
      [REVIEW_COPY]: () => ok({ review: copyOf('copy') }),
      'POST /themes': () => wouldHide(contentLoss(), null),
    })
    await openDuplicate()
    await copyTo('copy')
    expect(q('content-loss')).not.toBeNull()
    expect(document.activeElement).toBe(q('content-loss'))
  })

  it('keeps the review of another name in Duplicate when the late one of the first arrives', async () => {
    const late = pending()
    const reviews = [
      () => ok({ review: copyOf('copy', { ...goingLive, disappears: searching() }) }),
      () => late.promise,
      () => ok({ review: copyOf('other', { ...goingLive, disappears: contentLoss() }) }),
    ]
    themeServer({ [REVIEW_COPY]: () => reviews.shift()!(), [GO_ON('search000001')]: gone })
    await openDuplicate()
    await copyTo('copy')
    expect(reviews).toHaveLength(1)
    await copyTo('other')
    expect(q('content-loss-tick')).not.toBeNull()
    late.answer(ok({ review: copyOf('copy') }))
    await flushPromises()
    expect(q('content-loss-tick')).not.toBeNull()
  })

  it('says it where the search ends with nothing to ask', async () => {
    const found = pending()
    themeServer({
      [RESTORE_REVIEW]: () => ok({ review: previous(searching()) }),
      [GO_ON('search000001')]: () => found.promise,
    })
    await openRestore()
    const status = q('theme-loses-nothing')!
    expect(status.getAttribute('role')).toBe('status')
    expect(status.textContent!.trim()).toBe('')
    found.answer(ok({ loss: harmless() }))
    await flushPromises()
    // The same element: one that comes with its words is not read out.
    expect(q('theme-loses-nothing')).toBe(status)
    expect(status.textContent).toContain('Visitors would lose no content.')
  })

  it('shows what a workspace that is not active would lose as the other warnings', async () => {
    const resting =
      '"Old" is not active now and uses this theme. Once it is active again, its visitors will no ' +
      'longer see these blocks: Card.'
    themeServer({
      [REPLACE_REVIEW]: () => ok({ review: replacement(null, { notices: [resting] }) }),
    })
    const w = await openReplace()
    expect(q('theme-notices')!.textContent).toContain(resting)
    // That does not change that the version of now is kept.
    expect(q('theme-keeps')).not.toBeNull()
    w.unmount()
    await openInstall({ notices: [resting] })
    expect(q('theme-notices')!.textContent).toContain('Worth knowing first:')
  })
})
