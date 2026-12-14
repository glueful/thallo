// Saving a theme that hides published content: the list of what disappears, and the tick. The page runs on
// its real queries; only the network is replaced, so a spec sees what was sent and says what comes back.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { PiniaColada } from '@pinia/colada'
import { config, flushPromises, mount } from '@vue/test-utils'
import type { ContentLoss } from '@/queries/contentLoss'
import { contentLoss, lossRow } from './helpers/themeServer'

const notify = vi.hoisted(() => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }))
vi.mock('@/composables/useNotify', () => ({ useNotify: () => notify }))
vi.mock('@/fields/components/AssetField.vue', () => ({
  default: {
    emits: ['update:modelValue'],
    template:
      '<button type="button" data-test="stub-logo" @click="$emit(\'update:modelValue\', \'blob00000042\')" />',
  },
}))
vi.mock('@/pages/appearance/components/AppearancePreview.vue', () => ({
  default: { template: '<div />' },
}))
vi.mock('@/pages/appearance/components/TypefacesCard.vue', () => ({
  default: { template: '<div />' },
}))
const nav = await vi.hoisted(async () => {
  const { reactive } = await import('vue')
  const route = reactive({ params: {}, query: {} as Record<string, string>, hash: '' })
  const go = (to: { query: Record<string, string> }) => {
    route.query = { ...to.query }
  }
  return { route, router: { push: go, replace: go, resolve: () => ({}) } }
})
vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => nav.route,
  useRouter: () => nav.router,
}))
vi.mock('vue-router/auto', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => nav.route,
  useRouter: () => nav.router,
}))

import AppearancePage from '@/pages/appearance/index.vue'
import ContentLossNotice from '@/components/ContentLossNotice.vue'
import { unsaved } from '@/composables/useUnsaved'

const RouterLink = { props: ['to'], template: '<a :href="to"><slot /></a>' }
config.global.stubs = {
  ...config.global.stubs,
  RouterLink,
  Tooltip: { template: '<div><slot /></div>' },
}

// ── The server ─────────────────────────────────────────────────────────────────────────────────
const SETTINGS = {
  site_name: 'Thallo',
  default_locale: 'en',
  homepage_entry: '',
  site_logo: '',
  site_logo_dark: '',
  site_favicon: '',
  theme: 'default',
  theme_accent: 'blue',
  theme_neutral: 'slate',
  theme_radius: 'round',
  theme_font: 'sans',
  theme_font_text_family: '',
  theme_font_headings_family: '',
  theme_background: 'plain',
  theme_color_mode: 'system',
}
const row = lossRow
const loss = contentLoss
const looking = (search: string, progress: number) =>
  loss({ search, progress, complete: false, rows: [] })

const ok = (data: unknown) =>
  new Response(JSON.stringify({ success: true, message: 'Success', data }), {
    headers: { 'content-type': 'application/json' },
  })
const no = (status: number, message: string, details?: unknown) =>
  new Response(JSON.stringify({ success: false, message, error: { code: status, details } }), {
    status,
    headers: { 'content-type': 'application/json' },
  })
const would = (found: ContentLoss) =>
  no(409, 'This theme does not show some of the blocks on your site. Nothing was saved yet.', {
    code: 'CONTENT_WOULD_DISAPPEAR',
    loss: found,
  })
/** The stored brand colours, where a spec has any. */
let brands: Record<string, string> = {}
const brandList = (revision: number, name: string) => ({
  theme_brand_colors: JSON.stringify({
    revision,
    colors: [{ id: 4, name, hex: '#8a6a2a' }],
    removed: [],
  }),
})
const saved = () => ok({ settings: { ...SETTINGS, ...brands } })
const gone = () => no(404, 'This search is not there any more. Start again.')

type Answer = Response | Promise<Response>
interface Call {
  method: string
  path: string
  body: Record<string, unknown> | null
}
let calls: Call[] = []
/** What the next requests of each kind get, in their order. One too many is an error of the spec. */
let answers: { save: Answer[]; goOn: Answer[]; rows: Answer[] }
const of = (method: string, path: string) =>
  calls.filter((call) => call.method === method && call.path.startsWith(path))
const saves = () => of('PUT', '/settings/general').map((call) => call.body!)
const goneOn = () => of('POST', '/content-loss/').map((call) => call.path)
const read = () => of('GET', '/content-loss/').map((call) => call.path)

const card = (name: string, title: string) => ({
  name,
  title,
  version: null,
  description: null,
  author: null,
  tags: [],
  colors: null,
  screenshot_url: null,
})
let noThemes = false
let languages = [{ code: 'en', name: 'English', enabled: true }]

beforeEach(() => {
  calls = []
  noThemes = false
  brands = {}
  answers = { save: [], goOn: [], rows: [] }
  languages = [{ code: 'en', name: 'English', enabled: true }]
  nav.route.query = {}
  for (const mock of Object.values(notify)) mock.mockReset()
  vi.stubGlobal(
    'fetch',
    vi.fn(async (input: Request | string, init?: RequestInit) => {
      const request = typeof input === 'string' ? new Request(input, init) : input
      const url = new URL(request.url)
      const call: Call = {
        method: request.method,
        path: url.pathname.replace('/v1/admin', '') + url.search,
        body: request.method === 'PUT' ? JSON.parse(await request.text()) : null,
      }
      calls.push(call)
      const next = (from: Answer[]) => {
        const answer = from.shift()
        if (!answer) throw new Error(`Not expected: ${call.method} ${call.path}`)
        return answer
      }
      if (call.method === 'PUT') return next(answers.save)
      if (call.path.startsWith('/content-loss/'))
        return next(call.method === 'POST' ? answers.goOn : answers.rows)
      if (call.path === '/settings/general') return saved()
      if (call.path === '/i18n/locales') return ok({ locales: languages })
      if (call.path === '/render/themes' && noThemes) return no(403, 'Forbidden.')
      if (call.path === '/render/themes')
        return ok({
          themes: [],
          active: 'default',
          cards: [card('default', 'Default'), card('aurora', 'Aurora'), card('nova', 'Nova')],
        })
      return ok({})
    }),
  )
})
afterEach(() => vi.unstubAllGlobals())

function pending() {
  let answer: (r: Response) => void = () => {}
  const promise = new Promise<Response>((yes) => (answer = yes))
  return { promise, answer: (r: Response) => answer(r) }
}

// ── The page ───────────────────────────────────────────────────────────────────────────────────
const settle = async () => {
  for (let i = 0; i < 6; i++) await flushPromises()
}
async function open() {
  const pinia = createPinia()
  setActivePinia(pinia)
  const page = mount(AppearancePage, {
    attachTo: document.body,
    global: { plugins: [pinia, PiniaColada] },
  })
  await vi.waitFor(() =>
    expect(page.find('[data-test="theme-option-aurora"]').exists()).toBe(!noThemes),
  )
  await settle()
  const at = (name: string) => page.find(`[data-test="${name}"]`)
  return {
    page,
    at,
    press: async (name: string) => {
      await at(name).trigger('click')
      await settle()
    },
    choose: async (theme: string) => {
      await at(`theme-option-${theme}`).trigger('click')
      await settle()
    },
    tick: async () => {
      await at('content-loss-tick').trigger('click')
      await settle()
    },
    isTicked: () => at('content-loss-tick').attributes('aria-checked') === 'true',
    isSaveOff: () => at('appearance-save').attributes('disabled') !== undefined,
    said: () => at('content-loss').text(),
  }
}
const SAVE = 'appearance-save'

describe('saving a theme', () => {
  it('is one press where nothing disappears', async () => {
    answers.save = [saved()]
    const { choose, press, at } = await open()
    await choose('aurora')
    await press(SAVE)
    expect(saves()).toHaveLength(1)
    expect(saves()[0]).toMatchObject({ theme: 'aurora' })
    expect(saves()[0]).not.toHaveProperty('hide_blocks')
    expect(at('content-loss').exists()).toBe(false)
    expect(notify.success).toHaveBeenCalledOnce()
    // Nor is anything asked for that only the notice needs.
    expect(of('GET', '/i18n/locales')).toEqual([])
  })

  it('that hides content shows the list, and waits for the tick', async () => {
    answers.save = [would(loss()), saved()]
    const { choose, press, tick, at, said, isSaveOff, isTicked } = await open()
    await press('stub-logo')
    await choose('aurora')
    await press(SAVE)

    expect(document.activeElement).toBe(at('content-loss').element)
    expect(at('content-loss').find('[role="status"]').text()).toContain('“Card”')
    expect(said()).toContain('About us')
    expect(said()).toMatch(/not deleted/)
    expect(notify.error).not.toHaveBeenCalled()
    expect(isTicked()).toBe(false)
    expect(isSaveOff()).toBe(true)

    await tick()
    expect(isSaveOff()).toBe(false)
    await press(SAVE)
    expect(saves()).toHaveLength(2)
    // Every other unsaved setting is still there, and goes with it.
    expect(saves()[1]).toEqual({ ...saves()[0], hide_blocks: 'search000001' })
    expect(saves()[1]).toMatchObject({ theme: 'aurora', site_logo: 'blob00000042' })
    expect(at('content-loss').exists()).toBe(false)
    expect(notify.success).toHaveBeenCalledOnce()
  })

  it('takes the tick back when it is taken off', async () => {
    answers.save = [would(loss())]
    const { choose, press, tick, isSaveOff } = await open()
    await choose('aurora')
    await press(SAVE)
    await tick()
    await tick()
    expect(isSaveOff()).toBe(true)
  })

  it('goes on looking by itself, always with the last search, and then shows the list', async () => {
    const [first, second] = [pending(), pending()]
    answers.save = [would(looking('search000001', 10)), saved()]
    answers.goOn = [first.promise, second.promise]
    const { choose, press, tick, at, isSaveOff } = await open()
    await choose('aurora')
    await press(SAVE)
    expect(goneOn()).toEqual(['/content-loss/search000001/continue'])
    expect(document.activeElement).toBe(at('content-loss').element)
    expect(at('content-loss').text()).toContain('10%')
    expect(at('content-loss-tick').exists()).toBe(false)
    expect(isSaveOff()).toBe(true)

    first.answer(ok({ loss: looking('search000002', 60) }))
    await settle()
    expect(goneOn()[1]).toBe('/content-loss/search000002/continue')
    expect(at('content-loss').text()).toContain('60%')
    expect(isSaveOff()).toBe(true)

    // Whoever went on working meanwhile keeps the focus.
    ;(at('theme-option-aurora').element as HTMLElement).focus()
    second.answer(ok({ loss: loss({ search: 'search000003' }) }))
    await settle()
    expect(document.activeElement).toBe(at('theme-option-aurora').element)
    expect(goneOn()).toHaveLength(2)
    await tick()
    await press(SAVE)
    expect(saves()[1]).toMatchObject({ hide_blocks: 'search000003' })
  })

  it.each(['at once', 'after a search'])(
    'goes on by itself where visitors lose nothing: %s',
    async (when) => {
      const nothing = loss({ asks: false, totals: { seen: 0, drafts: 1, saved_sections: 0 } })
      const last = pending()
      answers.save = [
        would(when === 'at once' ? nothing : looking('search000001', 50)),
        last.promise,
      ]
      answers.goOn = [ok({ loss: nothing })]
      const { choose, press, at } = await open()
      await choose('aurora')
      await press(SAVE)
      expect(saves()).toHaveLength(2)
      expect(saves()[1]).toMatchObject({ theme: 'aurora', hide_blocks: 'search000001' })
      expect(at('content-loss').exists()).toBe(false)
      last.answer(saved())
      await settle()
      expect(notify.success).toHaveBeenCalledOnce()
    },
  )

  it('does not go on by itself for ever', async () => {
    const nothing = () => would(loss({ asks: false }))
    answers.save = [nothing(), nothing(), nothing(), saved()]
    const { choose, press, said, isSaveOff } = await open()
    await choose('aurora')
    await press(SAVE)
    expect(saves()).toHaveLength(3)
    expect(said()).toContain('Press Save again')
    expect(isSaveOff()).toBe(false)
    await press(SAVE)
    expect(notify.success).toHaveBeenCalledOnce()
  })

  it.each([
    ['another theme', 'theme-option-nova'],
    ['the live theme again', 'content-loss-keep'],
  ])('ends all of it by choosing %s', async (_, button) => {
    answers.save = [would(loss()), saved()]
    const { choose, press, tick, at, isSaveOff } = await open()
    await press('stub-logo')
    await choose('aurora')
    await press(SAVE)
    await tick()
    await press(button)
    expect(at('content-loss').exists()).toBe(false)
    expect(isSaveOff()).toBe(false)
    await press(SAVE)
    expect(saves()[1]).not.toHaveProperty('hide_blocks')
    expect(saves()[1]).toMatchObject({
      theme: button === 'content-loss-keep' ? 'default' : 'nova',
      site_logo: 'blob00000042',
    })
  })

  it('ignores what a search for an earlier theme answers', async () => {
    const late = pending()
    answers.save = [would(looking('search000001', 10))]
    answers.goOn = [late.promise]
    const { choose, press, at } = await open()
    await choose('aurora')
    await press(SAVE)
    await choose('nova')
    await choose('aurora') // and back: it was ended all the same
    late.answer(ok({ loss: loss({ asks: false }) }))
    await settle()
    expect(at('content-loss').exists()).toBe(false)
    expect(goneOn()).toHaveLength(1)
    expect(saves()).toHaveLength(1)
  })

  it('shows no list for a theme that was given up while it was saved, but says that it was not', async () => {
    const late = pending()
    answers.save = [late.promise]
    const { choose, press, at } = await open()
    await choose('aurora')
    await press(SAVE)
    await choose('nova')
    late.answer(would(looking('search000001', 10)))
    await settle()
    expect(at('content-loss').exists()).toBe(false)
    expect(goneOn()).toEqual([])
    expect(notify.warning).toHaveBeenCalledOnce()
  })

  it('does not wait for a tick that the page has no place for', async () => {
    noThemes = true
    answers.save = [would(loss())]
    const { press, isSaveOff } = await open()
    await press(SAVE)
    expect(notify.warning).toHaveBeenCalledOnce()
    expect(isSaveOff()).toBe(false)
  })

  it('ends with the page', async () => {
    const late = pending()
    answers.save = [would(looking('search000001', 10))]
    answers.goOn = [late.promise]
    const { page, choose, press } = await open()
    await choose('aurora')
    await press(SAVE)
    page.unmount()
    late.answer(ok({ loss: loss({ asks: false }) }))
    await settle()
    expect(goneOn()).toHaveLength(1)
    expect(saves()).toHaveLength(1)
  })

  it('asks again where something was published after the tick', async () => {
    const more = loss({
      search: 'search000002',
      totals: { seen: 2, drafts: 0, saved_sections: 0 },
      rows: [row(), row({ id: 'entry0000002', title: 'Prices' })],
    })
    answers.save = [would(loss()), would(looking('search000002', 20)), saved()]
    answers.goOn = [ok({ loss: more })]
    const { choose, press, tick, at, said, isTicked, isSaveOff } = await open()
    await choose('aurora')
    await press(SAVE)
    expect(at('content-loss-note').exists()).toBe(false)
    await tick()
    await press(SAVE)
    expect(at('content-loss-note').text()).toContain('The list has changed')
    expect(said()).toContain('Prices')
    expect(isTicked()).toBe(false)
    expect(isSaveOff()).toBe(true)
    expect(document.activeElement).toBe(at('content-loss').element)
    await tick()
    await press(SAVE)
    expect(saves()[2]).toMatchObject({ hide_blocks: 'search000002' })
  })

  it('does not say that a list has changed which is the same', async () => {
    answers.save = [would(loss()), would(loss({ search: 'search000002' }))]
    const { choose, press, tick, at, isTicked } = await open()
    await choose('aurora')
    await press(SAVE)
    await tick()
    await press(SAVE)
    expect(at('content-loss-note').text()).toContain('was made again')
    expect(isTicked()).toBe(false)
  })

  it.each([
    ['busy', () => no(409, 'Content is being published just now. Nothing was saved; try again.')],
    ['lost', () => Promise.reject(new TypeError('Failed to fetch'))],
  ] as [string, () => Answer][])('keeps the list and the tick where it is %s', async (_, fails) => {
    answers.save = [would(loss())]
    const { choose, press, tick, isTicked } = await open()
    await press('stub-logo')
    await choose('aurora')
    await press(SAVE)
    await tick()
    answers.save = [fails(), saved()]
    await press(SAVE)
    expect(notify.error).toHaveBeenCalledOnce()
    expect(isTicked()).toBe(true)
    await press(SAVE)
    expect(saves()[2]).toMatchObject({ hide_blocks: 'search000001', site_logo: 'blob00000042' })
  })

  it('starts again once where the search is gone, and then says so', async () => {
    answers.save = [would(looking('search000001', 10)), would(looking('search000002', 5))]
    answers.goOn = [gone(), gone()]
    const { choose, press, said, at, isSaveOff } = await open()
    await choose('aurora')
    await press(SAVE)
    expect(saves()).toHaveLength(2)
    expect(saves()[1]).not.toHaveProperty('hide_blocks')
    expect(goneOn()).toHaveLength(2)
    expect(said()).toContain('This search is not there any more')
    expect(isSaveOff()).toBe(true)

    answers.save = [would(loss({ search: 'search000003' }))]
    await press('content-loss-again')
    expect(saves()).toHaveLength(3)
    expect(at('content-loss-tick').exists()).toBe(true)
    expect(document.activeElement).toBe(at('content-loss').element)
  })

  it('can be saved again where starting again failed', async () => {
    answers.save = [would(looking('search000001', 10)), no(500, 'Broken.')]
    answers.goOn = [gone()]
    const { choose, press, at, isSaveOff } = await open()
    await choose('aurora')
    await press(SAVE)
    expect(saves()).toHaveLength(2)
    expect(notify.error).toHaveBeenCalledOnce()
    expect(at('content-loss').exists()).toBe(false)
    expect(isSaveOff()).toBe(false)
  })

  it('goes on from where it was after the connection was lost', async () => {
    answers.save = [would(looking('search000001', 10))]
    const { choose, press, said, at } = await open()
    await choose('aurora')
    answers.goOn = [Promise.reject(new TypeError('Failed to fetch'))]
    await press(SAVE)
    expect(at('content-loss').find('[role="alert"]').text()).toContain('did not answer')
    answers.goOn = [ok({ loss: loss() })]
    await press('content-loss-again')
    expect(goneOn()).toEqual(Array(2).fill('/content-loss/search000001/continue'))
    expect(saves()).toHaveLength(1)
    expect(said()).toContain('About us')
  })

  it('opens the theme’s tab for it, and Save leads back to it', async () => {
    answers.save = [would(loss())]
    const { choose, press, at } = await open()
    await choose('aurora')
    nav.route.query = { tab: 'colours' }
    await settle()
    await press(SAVE)
    expect(nav.route.query).toEqual({})
    expect(document.activeElement).toBe(at('content-loss').element)

    nav.route.query = { tab: 'design' }
    await settle()
    const why = at(SAVE).attributes('aria-describedby')!
    expect(document.getElementById(why)!.textContent).toContain('Hide these blocks from visitors')
    await press('content-loss-show')
    expect(nav.route.query).toEqual({})
    expect(document.activeElement).toBe(at('content-loss').element)
  })

  it('shows fifty places and then all, counted with those that are not listed', async () => {
    const many = (from: number, to: number) =>
      Array.from({ length: to - from }, (_, i) =>
        row({ id: `entry${from + i}`, title: `Page ${from + i}`, link: `/content/${from + i}` }),
      )
    answers.save = [
      would(
        loss({
          totals: { seen: 250, drafts: 60, saved_sections: 5 },
          rows: many(0, 45),
          rows_hidden: 10,
        }),
      ),
      saved(),
    ]
    const { choose, press, tick, at, page } = await open()
    await choose('aurora')
    await press(SAVE)
    expect(at('content-loss-all').text()).toContain('305')

    answers.rows = [ok({ loss: loss({ rows: many(45, 240) }) }), no(500, 'Broken.')]
    await press('content-loss-all')
    expect(at('content-loss').find('[role="alert"]').text()).toContain('Broken.')
    expect(page.findAll('[data-test="content-loss-row"]')).toHaveLength(240)

    // Goes on where it stopped. The last answer is a short one.
    answers.rows = [ok({ loss: loss({ rows: many(240, 305) }) })]
    await tick()
    await press('content-loss-all')
    expect(read()).toEqual([
      '/content-loss/search000001?offset=50&limit=200',
      '/content-loss/search000001?offset=250&limit=200',
      '/content-loss/search000001?offset=250&limit=200',
    ])
    expect(page.findAll('[data-test="content-loss-row"]')).toHaveLength(305)
    expect(at('content-loss-all').exists()).toBe(false)
    expect(at('content-loss').find('[role="alert"]').exists()).toBe(false)
    await press(SAVE)
    expect(saves()[1]).toMatchObject({ hide_blocks: 'search000001' })
  })

  it('never saves by Show all: a list that is too old ends, and Save makes a new one', async () => {
    const long = { totals: { seen: 60, drafts: 0, saved_sections: 0 } }
    answers.save = [would(loss(long))]
    answers.rows = [gone()]
    const { choose, press, tick, at, said, isSaveOff, isTicked } = await open()
    await choose('aurora')
    await press(SAVE)
    await tick()
    await press('content-loss-all')
    expect(saves()).toHaveLength(1)
    expect(said()).toContain('too old')
    expect(said()).not.toContain('About us')
    for (const name of ['content-loss-all', 'content-loss-again', 'content-loss-tick']) {
      expect(at(name).exists(), name).toBe(false)
    }
    expect(isSaveOff()).toBe(false)
    expect(at('content-loss-show').attributes('aria-label')).toBe('The list is too old')

    answers.save = [would(loss({ ...long, search: 'search000002' }))]
    await press(SAVE)
    expect(saves()).toHaveLength(2)
    expect(saves()[1]).not.toHaveProperty('hide_blocks')
    expect(at('content-loss-note').text()).toContain('was made again')
    expect(isTicked()).toBe(false)
  })

  it('saves by itself only what there was when Save was pressed', async () => {
    const late = pending()
    const nothing = loss({ asks: false, totals: { seen: 0, drafts: 1, saved_sections: 0 } })
    answers.save = [would(looking('search000001', 10)), would(looking('search000002', 5)), saved()]
    answers.goOn = [gone(), late.promise]
    const { choose, press, at } = await open()
    await choose('aurora')
    await press(SAVE)
    await press('stub-logo') // tried out while it looks
    late.answer(ok({ loss: nothing }))
    await settle()
    expect(saves()).toHaveLength(3)
    expect(saves()[0]).toMatchObject({ site_logo: '' })
    // Started again, and then confirmed: both are that one press.
    expect(saves()[1]).toEqual(saves()[0])
    expect(saves()[2]).toEqual({ ...saves()[0], hide_blocks: 'search000001' })
    // What came later is still there, and unsaved.
    expect(notify.success).toHaveBeenCalledOnce()
    expect(at('appearance-tab-dirty-logos').exists()).toBe(true)
    answers.save = [saved()]
    await press(SAVE)
    expect(saves()[3]).toMatchObject({ theme: 'aurora', site_logo: 'blob00000042' })
  })

  it('keeps a brand colour unsaved that was changed while it looked', async () => {
    const late = pending()
    brands = brandList(1, 'Gold')
    answers.save = [would(looking('search000001', 10))]
    answers.goOn = [late.promise]
    const { choose, press, at } = await open()
    const rename = async (name: string) => {
      const field = at('brand-row-4-name')
      await (field.element.matches('input') ? field : field.find('input')).setValue(name)
      await settle()
    }
    await rename('Amber')
    await choose('aurora')
    await press(SAVE)
    await rename('Honey')
    brands = brandList(2, 'Amber')
    answers.save = [saved()]
    late.answer(ok({ loss: loss({ asks: false }) }))
    await settle()
    const names = () =>
      saves().map((body) => JSON.parse(String(body.theme_brand_colors)).colors[0].name)
    expect(names()).toEqual(['Amber', 'Amber'])
    expect(notify.success).toHaveBeenCalledOnce()
    expect(unsaved()).toEqual(['Appearance'])
    answers.save = [saved()]
    await press(SAVE)
    expect(names()[2]).toBe('Honey')
  })

  it('shows the new list where the old one was given up while it was saved', async () => {
    const [refusal, more] = [pending(), pending()]
    answers.save = [would(loss({ totals: { seen: 60, drafts: 0, saved_sections: 0 } }))]
    answers.rows = [more.promise]
    const { choose, press, tick, at, said, isSaveOff } = await open()
    await choose('aurora')
    await press(SAVE)
    await press('content-loss-all')
    await tick()
    answers.save = [refusal.promise]
    await press(SAVE)
    more.answer(gone())
    await settle()
    refusal.answer(would(loss({ search: 'search000002', rows: [row({ title: 'Prices' })] })))
    await settle()
    expect(said()).not.toContain('too old')
    expect(said()).toContain('Prices')
    expect(at('content-loss-tick').exists()).toBe(true)
    expect(isSaveOff()).toBe(true)
  })

  it('saves the form as it is by then, where Save is pressed after the tick', async () => {
    answers.save = [would(loss()), saved()]
    const { choose, press, tick } = await open()
    await choose('aurora')
    await press(SAVE)
    await press('stub-logo')
    await tick()
    await press(SAVE)
    expect(saves()[1]).toMatchObject({ site_logo: 'blob00000042', hide_blocks: 'search000001' })
  })

  it('says on every tab that a search failed', async () => {
    const late = pending()
    answers.save = [would(looking('search000001', 10))]
    answers.goOn = [late.promise]
    const { page, choose, press, at } = await open()
    const icon = () =>
      page
        .findAllComponents({ name: 'UButton' })
        .concat(page.findAllComponents({ name: 'Button' }))
        .find((button) => button.attributes('data-test') === 'content-loss-show')
        ?.props('icon')
    const why = () => document.getElementById(at(SAVE).attributes('aria-describedby')!)!.textContent
    await choose('aurora')
    await press(SAVE)
    nav.route.query = { tab: 'design' }
    await settle()
    expect(at('content-loss-show').attributes('aria-label')).toBe('Looking for content…')
    const searching = icon()
    late.answer(no(500, 'Broken.'))
    await settle()
    expect(at('content-loss-show').attributes('aria-label')).toBe('Could not finish looking')
    expect(why()).toContain('could not finish')
    expect(notify.warning).toHaveBeenCalledExactlyOnceWith('Could not finish looking', 'Broken.')
    expect(nav.route.query).toEqual({ tab: 'design' })

    // And that there is a list. On a phone the button has no words, so its icon differs as well.
    const failed = icon()
    answers.goOn = [ok({ loss: loss() })]
    await press('content-loss-again')
    expect(at('content-loss-show').attributes('aria-label')).toBe('See what disappears')
    expect(notify.warning).toHaveBeenCalledTimes(2)
    const icons = [searching, failed, icon()]
    expect(icons).not.toContain(undefined)
    expect(new Set(icons).size).toBe(3)
  })

  it('keeps the way to the notice while it has a problem to tell of', async () => {
    const nothing = () => would(loss({ asks: false }))
    answers.save = [nothing(), nothing(), nothing()]
    const { choose, press, at, isSaveOff } = await open()
    await choose('aurora')
    await press(SAVE)
    expect(isSaveOff()).toBe(false)
    expect(at('content-loss-show').exists()).toBe(true)
  })

  it('does not take whoever is typing to the list', async () => {
    const late = pending()
    answers.save = [late.promise]
    const { page, choose, press, at } = await open()
    await choose('aurora')
    nav.route.query = { tab: 'design' }
    await settle()
    await press(SAVE)
    const field = document.createElement('input')
    page.element.appendChild(field)
    field.focus()
    late.answer(would(loss()))
    await settle()
    expect(document.activeElement).toBe(field)
    expect(nav.route.query).toEqual({ tab: 'design' })
    expect(at('content-loss-show').exists()).toBe(true)
    expect(notify.warning).toHaveBeenCalledOnce()
    await press('content-loss-show')
    expect(document.activeElement).toBe(at('content-loss').element)
  })
})

describe('the notice', () => {
  async function show(found: ContentLoss, more: Record<string, unknown> = {}) {
    const pinia = createPinia()
    setActivePinia(pinia)
    const notice = mount(ContentLossNotice, {
      props: { loss: found, hide: false, ...more },
      global: { plugins: [pinia, PiniaColada] },
    })
    await settle()
    const rows = notice
      .findAll('[data-test="content-loss-row"]')
      .map((one) => one.text().replace(/\s+/g, ' '))
    return { notice, rows }
  }

  it('says what each place is, and links to it in a new tab', async () => {
    const at = '2030-01-01T09:30:00Z'
    const when = new Date(at).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
    const { notice, rows } = await show(
      loss({
        blocks: { lostcard: 'Card', lostnest: 'Nest' },
        totals: { seen: 5, drafts: 1, saved_sections: 2 },
        rows: [
          row({ blocks: ['Card', 'Nest'] }),
          row({ source: 'layout', id: 'entry:post', locale: null, title: 'Post', link: '/l' }),
          row({ source: 'region', id: 'header', locale: null, title: 'Header', link: '/regions' }),
          row({ source: 'region', id: 'footer', locale: null, title: 'Footer', link: '/regions' }),
          row({ source: 'entry_draft', title: 'Sale', scheduled_for: at }),
          row({ source: 'entry_draft', title: 'Ideas', seen: false }),
          row({ source: 'saved_section', title: 'Hero', link: null, locale: null, seen: false }),
          row({ source: 'saved_section', title: null, link: null, locale: null, seen: false }),
        ],
      }),
    )
    expect(rows[0]).toContain('About us')
    expect(rows[0]).toContain('Published')
    expect(rows[0]).toContain('Card, Nest')
    expect(rows[1]).toMatch(/Post.*Layout/)
    expect(rows[2]!.match(/Header/g)).toHaveLength(1)
    expect(rows[3]!.match(/Footer/g)).toHaveLength(1)
    expect(rows[4]).toContain(`Scheduled for ${when.replace(/\s+/g, ' ')}`)
    expect(rows[5]).toMatch(/Ideas.*Draft/)
    expect(rows[6]).toMatch(/Hero.*Saved section/)
    expect(rows[7]).toMatch(/Deleted.*Saved section/)

    const links = notice.findAll('[data-test="content-loss-row"] a')
    expect(links).toHaveLength(6)
    expect(links[0]!.attributes()).toMatchObject({
      href: '/content/page/entry0000001?locale=en',
      target: '_blank',
    })
    expect(links[0]!.text()).toContain('opens in a new tab')

    // What visitors see comes first, under a heading of its own.
    const lists = notice.findAll('ul')
    expect(lists.map((list) => list.findAll('li').length)).toEqual([5, 3])
    expect(notice.text()).toContain('not visible to visitors now (3)')
    // The site has one language: none is named.
    expect(notice.text()).not.toContain('English')
  })

  it('can say it of a version, and takes places that look the same', async () => {
    const said = vi.spyOn(console, 'warn')
    const { notice, rows } = await show(loss({ rows: [row(), row()] }), {
      subject: 'this version',
      later: 'It shows again if you restore the previous version.',
    })
    expect(rows).toHaveLength(2)
    expect(notice.text()).toContain('This version does not show the “Card” block.')
    expect(notice.text()).toContain('It shows again if you restore the previous version.')
    expect(notice.attributes('aria-label')).toContain('this version')
    expect(notice.text()).not.toMatch(/this theme|choose a theme/i)
    expect(said.mock.calls.flat().join()).not.toContain('Duplicate keys')
    said.mockRestore()
    await notice.setProps({ loss: looking('search000001', 30) })
    expect(notice.text()).toContain('Looking for content that this version would hide')
  })

  it('puts the places of each workspace together, and names it', async () => {
    const { notice } = await show(
      loss({
        totals: { seen: 5, drafts: 1, saved_sections: 0 },
        rows: [
          row({ workspace: 'Harbour Shop', title: 'Fish', link: null }),
          row({ workspace: 'Harbour Shop', title: 'Boats', link: null }),
          row({ title: 'About us' }),
          row({ workspace: 'Blog', title: 'Hello', link: null }),
          row({ workspace: 'Harbour Shop', title: 'Nets', link: null }),
          row({ workspace: 'Blog', title: 'Ideas', seen: false, link: null }),
        ],
      }),
    )
    const lists = notice.findAll('ul').map((list) => {
      const name = list.attributes('aria-labelledby')!.split(' ').pop()
      return [
        notice.find(`[id="${name}"]`).text(),
        list.findAll('li').map((one) => one.find('.font-medium').text().split(' (')[0]),
      ]
    })
    // The one that its owner is in comes first, then the others as they come.
    expect(lists).toEqual([
      ['This workspace', ['About us']],
      ['Harbour Shop', ['Fish', 'Boats', 'Nets']],
      ['Blog', ['Hello']],
      ['Blog', ['Ideas']],
    ])
    // What it has no link to can only be read.
    expect(notice.findAll('[data-test="content-loss-row"] a')).toHaveLength(1)
  })

  it('names no workspace where all of it is in this one', async () => {
    expect((await show(loss())).notice.text()).not.toMatch(/workspace/i)
  })

  it('names the language of another workspace by itself: this one’s list is not for it', async () => {
    languages = [
      { code: 'en', name: 'English (shop)', enabled: true },
      { code: 'fr', name: 'French (shop)', enabled: true },
    ]
    const there = { workspace: 'Blog', link: null }
    const { rows } = await show(
      loss({
        rows: [
          row({ locale: 'fr' }),
          row({ ...there, locale: 'fr' }),
          row({ ...there, locale: 'pt-BR' }),
          row({ ...there, locale: 'not a code' }),
          row({ ...there, source: 'layout', locale: null }),
        ],
      }),
    )
    expect(rows[0]).toContain('French (shop)')
    expect(rows[1]).toContain('Published · français ·')
    expect(rows[2]).toMatch(/português/)
    expect(rows[3]).toContain('not a code')
    expect(rows[4]).toContain('Layout · Hides')
  })

  it('names the language where the site has more than one', async () => {
    languages = [
      { code: 'en', name: 'English', enabled: true },
      { code: 'fr', name: 'French', enabled: true },
    ]
    const { rows } = await show(
      loss({ rows: [row(), row({ locale: 'fr' }), row({ source: 'layout', locale: null })] }),
    )
    expect(rows[0]).toContain('English')
    expect(rows[1]).toContain('French')
    expect(rows[2]).not.toMatch(/English|French/)
  })

  it('counts a language that is switched off as none', async () => {
    languages = [
      { code: 'en', name: 'English', enabled: true },
      { code: 'fr', name: 'French', enabled: false },
    ]
    expect((await show(loss())).rows[0]).not.toContain('English')
  })

  it.each([
    [1, '1 place is not listed'],
    [6, '6 places are not listed'],
  ])('says how many places may not be listed: %i', async (number, words) => {
    const { notice, rows } = await show(
      loss({
        rows: [],
        rows_hidden: number,
        totals: { seen: number, drafts: 0, saved_sections: 0 },
      }),
    )
    expect(rows).toEqual([])
    expect(notice.text()).toContain(words)
    expect(notice.find('ul').exists()).toBe(false)
    expect(notice.find('[data-test="content-loss-tick"]').exists()).toBe(true)
  })

  it('only shows and tells: whoever uses it does the rest', async () => {
    const { notice } = await show(loss(), { more: true })
    await notice.find('[data-test="content-loss-tick"]').trigger('click')
    await notice.find('[data-test="content-loss-all"]').trigger('click')
    expect(notice.emitted('update:hide')).toEqual([[true]])
    expect(notice.emitted('all')).toHaveLength(1)
    await notice.setProps({ loss: looking('search000001', 30), problem: 'It broke.' })
    await notice.find('[data-test="content-loss-again"]').trigger('click')
    expect(notice.emitted('again')).toHaveLength(1)
    expect(goneOn()).toEqual([]) // an earlier spec's page may still ask for its preview
  })
})
