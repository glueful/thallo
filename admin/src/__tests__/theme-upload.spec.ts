import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import {
  FakeUpload,
  liveReview,
  ok,
  refusal,
  review,
  themeServer,
  workspace,
} from './helpers/themeServer'
import ThemeUploadDialog from '@/pages/appearance/components/ThemeUploadDialog.vue'
import ThemeDownloadDialog from '@/pages/appearance/components/ThemeDownloadDialog.vue'
import { useSessionStore } from '@/stores/session'
import { useTenantStore } from '@/stores/tenant'
import type { ThemeReview } from '@/queries/themes'
import type { ThemeCard } from '@/queries/templates'

const ID = 'a'.repeat(32)
const REVIEW = `POST /themes/uploads/${ID}/review`
const INSTALL = 'POST /themes/install'
const manage = {
  allowed: true,
  writable: true,
  reason: null,
  max_bytes: 20 * 1024 * 1024,
  command: 'php glueful render:theme:install theme.zip',
}
const q = (name: string) => document.querySelector<HTMLElement>(`[data-test="${name}"]`)
const said = () => document.querySelector('[role="dialog"]')?.textContent ?? ''
const press = async (name: string) => {
  q(name)!.click()
  await flushPromises()
}
const tick = press
const isOff = (name: string) => (q(name) as HTMLButtonElement).disabled
const type = async (name: string) => {
  const input = document.querySelector<HTMLInputElement>('input[data-test="theme-name"]')!
  input.value = name
  input.dispatchEvent(new Event('input', { bubbles: true }))
  await flushPromises()
}
const pause = async () => {
  await vi.advanceTimersByTimeAsync(700)
  await flushPromises()
}
const zip = (size = 10, name = 'aurora.zip') => {
  const file = new File(['x'], name, { type: 'application/zip' })
  Object.defineProperty(file, 'size', { value: size })
  return file
}
async function choose(file: File) {
  const input = document.querySelector<HTMLInputElement>('input[type="file"]')!
  Object.defineProperty(input, 'files', { value: [file], configurable: true })
  await import('@/stores/tenant') // the request's headers load it
  input.dispatchEvent(new Event('change', { bubbles: true }))
  await flushPromises()
}

const reload = vi.fn<() => Promise<ThemeCard[]>>()
async function open(props: Record<string, unknown> = {}) {
  const wrapper = mount(ThemeUploadDialog, {
    props: { open: true, manage, reload, ...props },
    attachTo: document.body,
  })
  await flushPromises()
  return wrapper
}
/** The dialog with a theme uploaded and its review on the screen. */
async function reviewing(first: ThemeReview = review()) {
  const wrapper = await open()
  await choose(zip())
  FakeUpload.last.arrived()
  await FakeUpload.last.answer(ok({ upload: ID, review: first }, 201))
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
  setActivePinia(createPinia())
  document.body.innerHTML = ''
  reload.mockReset().mockResolvedValue([])
})
afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('sending a theme', () => {
  it('lists the blocks and starter pages the theme brings by label', async () => {
    themeServer()
    await reviewing(
      review({
        check: {
          ...review().check,
          parts: {
            blocks: [{ slug: 'shop_tile', label: 'Shop tile' }],
            pages: [{ name: 'home', label: 'Store homepage' }],
          },
        },
      }),
    )
    expect(said()).toContain('Blocks this theme adds')
    expect(said()).toContain('Shop tile')
    expect(said()).toContain('Starter pages')
    expect(said()).toContain('Store homepage')
  })

  it('names what each starter page needs, and says one whose extension is off appears when it goes on', async () => {
    themeServer()
    await reviewing(
      review({
        check: {
          ...review().check,
          parts: {
            blocks: [],
            pages: [
              { name: 'home', label: 'Store homepage', needs: [] },
              {
                name: 'shop',
                label: 'Shop',
                needs: [{ id: 'thallo.commerce', label: 'Commerce', enabled: false }],
              },
              {
                name: 'cart',
                label: 'Cart',
                needs: [{ id: 'thallo.commerce', label: 'Commerce', enabled: true }],
              },
            ],
          },
        },
      }),
    )
    expect(said()).toContain('Store homepage')
    expect(said()).not.toContain('Store homepage: needs')
    expect(said()).toContain(
      'Shop: needs Commerce. Commerce is off here, so it appears in the Templates library when switched on',
    )
    expect(said()).toContain('Cart: needs Commerce')
    expect(said()).not.toContain('Cart: needs Commerce. Commerce is off')
  })

  it('does not send a zip over the limit, and says both sizes', async () => {
    themeServer()
    await open()
    await choose(zip(31 * 1024 * 1024))
    expect(FakeUpload.all).toHaveLength(0)
    expect(q('theme-upload-error')!.textContent).toContain('31 MB')
    expect(q('theme-upload-error')!.textContent).toContain('20 MB')
    expect(q('theme-upload-error')!.getAttribute('role')).toBe('alert')
  })

  it('does not send what is no zip', async () => {
    themeServer()
    await open()
    await choose(zip(10, 'aurora.rar'))
    expect(FakeUpload.all).toHaveLength(0)
    expect(q('theme-upload-error')!.textContent).toContain('.zip')
  })

  it('says how far it is, and then that it is checked', async () => {
    themeServer()
    await open()
    await choose(zip())
    FakeUpload.last.progress(45, 100)
    await flushPromises()
    expect(q('theme-upload-status')!.textContent).toContain('45%')
    FakeUpload.last.arrived()
    await flushPromises()
    expect(q('theme-upload-status')!.textContent).toContain('Checking')
    expect(FakeUpload.last.url).toMatch(/\/render\/themes\/uploads$/)
    expect((FakeUpload.last.sent!.get('file') as File).name).toBe('aurora.zip')
  })

  it('says why the server refused a zip, and takes another', async () => {
    themeServer()
    await open()
    await choose(zip())
    await FakeUpload.last.answer(refusal(422, 'invalid', 'This is not a theme.'))
    await flushPromises()
    expect(q('theme-upload-error')!.textContent).toContain('This is not a theme.')
    expect(document.querySelector('input[type="file"]')).not.toBeNull()
  })

  it('says the limit when the web server itself refuses it, with a page of HTML', async () => {
    themeServer()
    await open()
    await choose(zip())
    await FakeUpload.last.answer(new Response('<html>413</html>', { status: 413 }))
    await flushPromises()
    expect(q('theme-upload-error')!.textContent).toContain('20 MB')
    expect(q('theme-upload-error')!.textContent).not.toContain('<html>')
  })

  it('a lost connection says so, and nothing is installed', async () => {
    themeServer()
    await open()
    await choose(zip())
    FakeUpload.last.fail()
    await flushPromises()
    expect(q('theme-upload-error')!.textContent).toContain('connection')
  })

  it('is sent by whoever is signed in, for their workspace, also after the token ran out', async () => {
    themeServer()
    const session = useSessionStore()
    session.accessToken = 'old'
    session.refresh = vi.fn(async () => {
      session.accessToken = 'new'
      return true
    })
    useTenantStore().selectedUuid = 'shop'
    await open()
    await choose(zip())
    expect(FakeUpload.last.headers).toMatchObject({
      authorization: 'Bearer old',
      'X-Tenant-Id': 'shop',
    })
    await FakeUpload.last.answer(new Response('{}', { status: 401 }))
    await flushPromises()
    expect(FakeUpload.all).toHaveLength(2)
    expect(FakeUpload.last.headers.authorization).toBe('Bearer new')
    await FakeUpload.last.answer(ok({ upload: ID, review: review() }, 201))
    await flushPromises()
    expect(q('theme-review')).not.toBeNull()
  })

  it('closing while it is sent stops it', async () => {
    themeServer()
    const w = await open()
    await choose(zip())
    await press('theme-upload-cancel')
    expect(FakeUpload.last.aborted).toBe(true)
    expect(w.emitted('update:open')).toEqual([[false]])
  })

  it('closing while it is checked discards the upload once the server names it', async () => {
    const server = themeServer()
    const w = await open()
    await choose(zip())
    FakeUpload.last.arrived()
    await press('theme-upload-cancel')
    expect(w.emitted('update:open')).toEqual([[false]])
    expect(FakeUpload.last.aborted).toBe(false) // it is there already: only its id can remove it
    await FakeUpload.last.answer(ok({ upload: ID, review: review() }, 201))
    await flushPromises()
    expect(server.to(`DELETE /themes/uploads/${ID}`)).toHaveLength(1)
  })

  it('closing a review discards the upload, and so does leaving the page', async () => {
    const server = themeServer()
    const w = await reviewing()
    await press('theme-upload-cancel')
    expect(server.to(`DELETE /themes/uploads/${ID}`)).toHaveLength(1)
    w.unmount()
    expect(server.to(`DELETE /themes/uploads/${ID}`)).toHaveLength(1)

    const left = await reviewing()
    left.unmount()
    await flushPromises()
    expect(server.to(`DELETE /themes/uploads/${ID}`)).toHaveLength(2)
  })
})

describe('the review', () => {
  it('says what the theme is, and shows its texts as text', async () => {
    themeServer()
    const evil = '<img src=x onerror=alert(1)>'
    await reviewing(
      review({
        card: { ...review().card, title: evil, description: evil },
        screenshot: 'data:image/png;base64,AAAA',
      }),
    )
    expect(said()).toContain(evil)
    expect(document.querySelector('[role="dialog"] img[src="x"]')).toBeNull()
    expect(said()).toContain('84 templates')
    expect(said()).toContain('by Studio North')
    expect(q('theme-screenshot')!.getAttribute('src')).toBe('data:image/png;base64,AAAA')
  })

  it('shows no screenshot from an address', async () => {
    themeServer()
    for (const screenshot of ['https://evil.test/a.png', 'data:image/svg+xml;base64,AAAA']) {
      const w = await reviewing(review({ screenshot }))
      expect(q('theme-screenshot')).toBeNull()
      w.unmount()
    }
  })

  it('a theme with problems lists each with its file and line, and has no Install', async () => {
    themeServer()
    const problems = [
      { file: 'templates/a.twig', line: 7, message: 'Filter "raw" is not allowed.', refuses: true },
      { file: 'theme', line: 1, message: 'takes too long to check.', refuses: true },
    ]
    await reviewing(
      review({
        installable: false,
        check: { ...review().check, passes: false, problems, more: { problems: 12 } },
      }),
    )
    const list = q('theme-problems')!.textContent!
    expect(list).toContain('templates/a.twig line 7')
    expect(list).toContain('Filter "raw" is not allowed.')
    expect(list).not.toContain('theme line 1')
    expect(list).toContain('12 more')
    expect(q('theme-install')).toBeNull()
    expect(q('theme-trust')).toBeNull()
  })

  it('Install needs the tick, and then sends the review’s token', async () => {
    const server = themeServer({ [INSTALL]: () => ok({ theme: 'aurora', themes: ['aurora'] }) })
    const w = await reviewing(
      review({
        check: {
          ...review().check,
          scripts: [
            { file: 'assets/menu.js', line: 1, what: 'script file' },
            { file: 'templates/layout.twig', line: 44, what: '<script>' },
          ],
        },
      }),
    )
    expect(said()).toContain('A theme can run code in your visitors’ browsers.')
    expect(said()).toContain('assets/menu.js')
    expect(said()).toContain('templates/layout.twig line 44')
    expect(isOff('theme-install')).toBe(true)
    const why = q('theme-install')!.getAttribute('aria-describedby')!
    expect(document.getElementById(why)!.textContent).toContain(
      'I trust where this theme came from',
    )
    await tick('theme-trust')
    expect(document.getElementById(why)).toBeNull()
    expect(isOff('theme-install')).toBe(false)
    q('theme-install')!.click()
    await press('theme-install') // twice
    expect(server.to(INSTALL)).toHaveLength(1)
    expect(server.to(INSTALL)[0]!.body).toEqual({ review: 'token-1', trust: true, live: false })
    expect(w.emitted('installed')).toEqual([[{ name: 'aurora', title: 'Aurora', live: false }]])
    expect(w.emitted('update:open')).toEqual([[false]])
    // It is no upload any more.
    expect(server.to(`DELETE /themes/uploads/${ID}`)).toHaveLength(0)
  })

  it('a name in use needs its own tick, and the button says what will happen', async () => {
    const server = themeServer({ [INSTALL]: () => ok({ theme: 'aurora', themes: ['aurora'] }) })
    await reviewing(
      liveReview('Shop', {
        reserved: {
          render_theme: true,
          workspaces: [workspace('Shop'), workspace('Old', { active: false })],
        },
      }),
    )
    expect(q('theme-live-box')!.textContent).toContain(
      'Make it live on: Shop, Old (not active now)',
    )
    expect(q('theme-live-box')!.textContent).toContain('RENDER_THEME')
    expect(q('theme-install')!.textContent).toContain('live')
    await tick('theme-trust')
    expect(isOff('theme-install')).toBe(true)
    await tick('theme-live-tick')
    await press('theme-install')
    expect(server.to(INSTALL)[0]!.body).toEqual({ review: 'token-1', trust: true, live: true })
  })

  it('a single site is called this site', async () => {
    themeServer()
    await reviewing(liveReview(null))
    expect(q('theme-live-box')!.textContent).toContain('Make it live on: this site')
  })

  it('what does not work with the Theme editor’s changes says where, and refuses only there', async () => {
    themeServer()
    const conflict = {
      workspace: workspace('Shop'),
      file: 'index.twig',
      line: 3,
      message: 'needs "_card.twig".',
      refuses: false,
    }
    const w = await reviewing(review({ conflicts: [conflict], more: { conflicts: 4 } }))
    expect(q('theme-conflicts')!.textContent).toContain('Shop')
    expect(q('theme-conflicts')!.textContent).toContain('index.twig line 3')
    expect(q('theme-conflicts')!.textContent).toContain('4 more')
    expect(q('theme-install')).not.toBeNull()
    w.unmount()
    await reviewing(review({ installable: false, conflicts: [{ ...conflict, refuses: true }] }))
    expect(q('theme-install')).toBeNull()
    // Another name is a way out.
    expect(document.querySelector('input[data-test="theme-name"]')).not.toBeNull()
  })
})

describe('the folder’s name', () => {
  it('typing turns Install off at once, and asks once when it pauses', async () => {
    const server = themeServer({
      [REVIEW]: (call) =>
        ok({ review: review({ token: 'token-2', destination: String(call.body!.name) }) }),
      [INSTALL]: () => ok({ theme: 'aurora-2', themes: [] }),
    })
    await reviewing()
    await tick('theme-trust')
    for (const name of ['aurora-', 'aurora-2']) {
      await type(name)
      expect(isOff('theme-install')).toBe(true)
    }
    expect(server.to(REVIEW)).toHaveLength(0)
    await pause()
    expect(server.to(REVIEW).map((c) => c.body)).toEqual([{ name: 'aurora-2' }])
    expect(isOff('theme-install')).toBe(false)
    await press('theme-install')
    expect(server.to(INSTALL)[0]!.body!.review).toBe('token-2')
  })

  it('an answer for an older name is dropped, also when it comes last', async () => {
    const waiting: Record<string, (r: Response) => void> = {}
    themeServer({
      [REVIEW]: (call) => new Promise((yes) => (waiting[String(call.body!.name)] = yes)),
    })
    await reviewing()
    await tick('theme-trust')
    await type('one')
    await pause()
    await type('two')
    await pause()
    waiting.two!(ok({ review: review({ token: 'two', destination: 'two', taken: null }) }))
    await flushPromises()
    expect(isOff('theme-install')).toBe(false)
    waiting.one!(ok({ review: review({ token: 'one', destination: 'one', taken: 'Is taken.' }) }))
    await flushPromises()
    expect(said()).not.toContain('Is taken.')
    expect(isOff('theme-install')).toBe(false)
  })

  it('typed back to what it was, the review on the screen is still the one', async () => {
    const server = themeServer()
    await reviewing()
    await tick('theme-trust')
    await type('aurora-2')
    await type('aurora')
    await pause()
    expect(server.to(REVIEW)).toHaveLength(0)
    expect(isOff('theme-install')).toBe(false)
  })

  it('a taken name, and one that cannot be one, are said at the field', async () => {
    themeServer({
      [REVIEW]: () => refusal(422, 'invalid', 'A theme’s name may have small letters.'),
    })
    await reviewing(
      review({ installable: false, taken: 'There is already a theme called "aurora".' }),
    )
    expect(said()).toContain('There is already a theme called "aurora".')
    expect(isOff('theme-install')).toBe(true)
    await type('Über')
    await pause()
    expect(said()).toContain('may have small letters')
    expect(said()).not.toContain('There is already')
    expect(isOff('theme-install')).toBe(true)
  })

  it('a live tick is for the name it was given for', async () => {
    themeServer({
      [REVIEW]: () => ok({ review: liveReview('Blog', { token: 'token-2', destination: 'blog' }) }),
    })
    await reviewing(liveReview('Shop'))
    await tick('theme-trust')
    await tick('theme-live-tick')
    expect(isOff('theme-install')).toBe(false)
    await type('blog')
    await pause()
    expect(q('theme-live-box')!.textContent).toContain('Blog')
    expect(isOff('theme-install')).toBe(true)
  })

  it('when the review does not come, it can be asked for again', async () => {
    let fails = true
    themeServer({
      [REVIEW]: () => {
        if (fails) throw new TypeError('Failed to fetch')
        return ok({ review: review({ token: 'token-2', destination: 'two' }) })
      },
    })
    await reviewing()
    await tick('theme-trust')
    await type('two')
    await pause()
    expect(isOff('theme-install')).toBe(true)
    fails = false
    await press('theme-review-again')
    expect(isOff('theme-install')).toBe(false)
  })
})

describe('a confirmation that is refused', () => {
  it('a 409 with a review shows that one and what changed, and clears the ticks', async () => {
    const server = themeServer({
      [INSTALL]: () =>
        refusal(409, 'changed', '"Shop" would now use "aurora" as its theme.', {
          review: liveReview('Shop', { token: 'token-9' }),
        }),
    })
    await reviewing()
    await tick('theme-trust')
    await press('theme-install')
    expect(q('theme-confirm-message')!.textContent).toContain('would now use "aurora"')
    expect(q('theme-live-box')).not.toBeNull()
    expect(q('theme-trust')!.getAttribute('aria-checked')).toBe('false')
    expect(isOff('theme-install')).toBe(true)
    await tick('theme-trust')
    await tick('theme-live-tick')
    await press('theme-install')
    expect(server.to(INSTALL)[1]!.body!.review).toBe('token-9')
  })

  it('a 409 without one asks for it, with the upload and the name there are', async () => {
    const server = themeServer({
      [INSTALL]: () => refusal(409, 'changed', 'This review was used.'),
      [REVIEW]: () => ok({ review: review({ token: 'token-3' }) }),
    })
    await reviewing()
    await tick('theme-trust')
    await press('theme-install')
    expect(server.to(REVIEW)[0]!.body).toEqual({ name: 'aurora' })
    expect(isOff('theme-install')).toBe(true)
    await tick('theme-trust')
    await press('theme-install')
    expect(server.to(INSTALL)[1]!.body!.review).toBe('token-3')
  })

  it('when the upload is gone too, it looks whether the theme is there', async () => {
    themeServer({
      [INSTALL]: () => refusal(409, 'changed', 'Unknown review.'),
      [REVIEW]: () =>
        refusal(404, 'gone', 'The upload is no longer there. Upload the theme again.'),
    })
    reload.mockResolvedValue([{ name: 'aurora', title: 'Aurora' } as ThemeCard])
    const there = await reviewing()
    await tick('theme-trust')
    await press('theme-install')
    expect(reload).toHaveBeenCalledTimes(1)
    expect(said()).toContain('“aurora” is among your themes')
    there.unmount()

    reload.mockResolvedValue([])
    await reviewing()
    await tick('theme-trust')
    await press('theme-install')
    expect(said()).toContain('Upload the theme again.')
    expect(document.querySelector('input[type="file"]')).not.toBeNull()
  })

  it('busy keeps the review and the ticks: the same confirmation is sent again', async () => {
    const server = themeServer({
      [INSTALL]: () =>
        refusal(409, 'busy', 'Another theme is being changed. Try again in a moment.'),
    })
    await reviewing()
    await tick('theme-trust')
    await press('theme-install')
    expect(q('theme-confirm-message')!.textContent).toContain('Try again')
    await press('theme-install')
    expect(server.to(INSTALL).map((c) => c.body!.review)).toEqual(['token-1', 'token-1'])
  })

  it('a lost answer can be sent again; closing then keeps the upload and reads the list', async () => {
    const server = themeServer({
      [INSTALL]: () => {
        throw new TypeError('Failed to fetch')
      },
    })
    await reviewing()
    await tick('theme-trust')
    await press('theme-install')
    expect(q('theme-confirm-message')!.textContent).toContain('It is safe to press')
    await press('theme-install')
    expect(server.to(INSTALL).map((c) => c.body!.review)).toEqual(['token-1', 'token-1'])
    await press('theme-upload-cancel')
    expect(reload).toHaveBeenCalled()
    expect(server.to(`DELETE /themes/uploads/${ID}`)).toHaveLength(0)
  })

  it('an answer cut short is a lost one', async () => {
    themeServer({ [INSTALL]: () => new Response('{"success":tr', { status: 200 }) })
    const w = await reviewing()
    await tick('theme-trust')
    await press('theme-install')
    expect(said()).toContain('It is safe to press')
    expect(isOff('theme-install')).toBe(false)
    expect(w.emitted('installed')).toBeUndefined()
  })

  it('a name that was taken meanwhile has the list read again, so the theme is seen there', async () => {
    const taken = () => review({ installable: false, taken: 'There is already a theme.' })
    for (const answer of [
      refusal(422, 'taken', 'There is already a theme.'),
      refusal(409, 'changed', 'Something changed.', { review: taken() }),
    ]) {
      reload.mockClear()
      themeServer({ [INSTALL]: () => answer })
      const w = await reviewing()
      await tick('theme-trust')
      await press('theme-install')
      expect(reload).toHaveBeenCalledTimes(1)
      w.unmount()
    }
  })

  it('leaving the page while it installs does not take the upload away from it', async () => {
    const server = themeServer({ [INSTALL]: () => new Promise<Response>(() => {}) })
    const w = await reviewing()
    await tick('theme-trust')
    await press('theme-install')
    w.unmount()
    await flushPromises()
    expect(server.calls.filter((c) => c.method === 'DELETE')).toHaveLength(0)
  })

  it('any other refusal is said with its list', async () => {
    themeServer({
      [INSTALL]: () =>
        refusal(422, 'problems', 'It has problems.', { list: ['a.twig:1 <b>x</b>'] }),
    })
    await reviewing()
    await tick('theme-trust')
    await press('theme-install')
    expect(q('theme-confirm-message')!.textContent).toContain('It has problems.')
    expect(q('theme-confirm-message')!.textContent).toContain('a.twig:1 <b>x</b>')
  })

  it('it stays open while it installs', async () => {
    themeServer({ [INSTALL]: () => new Promise(() => {}) })
    const w = await reviewing()
    await tick('theme-trust')
    await press('theme-install')
    expect(isOff('theme-upload-cancel')).toBe(true)
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await flushPromises()
    expect(w.emitted('update:open')).toBeUndefined()
  })
})

describe('a download', () => {
  const CHECK = 'GET /themes/aurora/download/check'
  const nothing = { left_out: [], problems: [], more: { left_out: 0, problems: 0 } }
  const card = { name: 'aurora', title: 'Aurora' } as never
  async function downloading() {
    const wrapper = mount(ThemeDownloadDialog, {
      props: { open: true, card },
      attachTo: document.body,
    })
    await flushPromises()
    return wrapper
  }

  it('says what is left out and what another site would refuse, and is given all the same', async () => {
    const saved: string[] = []
    vi.stubGlobal(
      'URL',
      Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL() {} }),
    )
    const click = vi
      .spyOn(HTMLAnchorElement.prototype, 'click')
      .mockImplementation(function (this: HTMLAnchorElement) {
        saved.push(this.download)
      })
    const server = themeServer({
      [`${CHECK}?overrides=1`]: () =>
        ok({
          left_out: ['"custom.css" is your site\'s own CSS, which is not part of a theme.'],
          problems: [{ file: 'templates/a.twig', line: 2, message: 'No.', refuses: true }],
          more: { left_out: 3, problems: 0 },
        }),
      [CHECK]: () => ok(nothing),
      'GET /themes/aurora/download': () =>
        new Response('PK', {
          headers: { 'content-disposition': 'attachment; filename=aurora-1.2.0.zip' },
        }),
    })
    const w = await downloading()
    expect(q('theme-left-out')!.textContent).toContain('custom.css')
    expect(q('theme-left-out')!.textContent).toContain('3 more')
    expect(q('theme-download-problems')!.textContent).toContain('templates/a.twig line 2')
    expect(isOff('theme-download')).toBe(false)

    await tick('theme-download-overrides') // without the changes
    expect(q('theme-left-out')).toBeNull()
    await press('theme-download')
    expect(server.to('GET /themes/aurora/download')).toHaveLength(1)
    expect(saved).toEqual(['aurora-1.2.0.zip'])
    expect(w.emitted('update:open')).toEqual([[false]])
    click.mockRestore()
  })

  it('a check cut short is one that failed', async () => {
    themeServer({
      'GET /themes/aurora/download/check?overrides=1': () => new Response('{', { status: 200 }),
    })
    mount(ThemeDownloadDialog, {
      props: { open: true, card: { name: 'aurora', title: 'Aurora' } as ThemeCard },
      attachTo: document.body,
    })
    await flushPromises()
    expect(said()).toContain('could not be checked')
  })

  it('a check that fails does not keep the owner from their theme', async () => {
    themeServer({ [`${CHECK}?overrides=1`]: () => new Response('', { status: 500 }) })
    await downloading()
    expect(said()).toContain('could not be checked')
    expect(isOff('theme-download')).toBe(false)
  })
})
