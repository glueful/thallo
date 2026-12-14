import { describe, it, expect, vi, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useQueryCache } from '@pinia/colada'
import { qk } from '@/queries/keys'
import { mount, flushPromises } from '@vue/test-utils'
import { ApiError } from '@/api/errors'
import type { TemplateDetail, TemplateRow } from '@/queries/templates'

const notify = vi.hoisted(() => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }))
const fetchTemplatesMock = vi.hoisted(() => vi.fn())
const fetchTemplateMock = vi.hoisted(() => vi.fn())
const saveTemplateMock = vi.hoisted(() => vi.fn())
const reviewCopyMock = vi.hoisted(() => vi.fn())
const copyThemeMock = vi.hoisted(() => vi.fn())
const routeState = vi.hoisted(() => ({
  path: '/templates',
  params: {},
  query: {} as Record<string, string>,
}))

vi.mock('@/queries/templates', async (importOriginal) => ({
  // violationsFrom (pure) comes from the real module; the fetchers are mocked.
  ...(await importOriginal<typeof import('@/queries/templates')>()),
  fetchTemplates: fetchTemplatesMock,
  fetchTemplate: fetchTemplateMock,
  saveTemplate: saveTemplateMock,
  deleteTemplate: vi.fn(),
}))
vi.mock('@/queries/themes', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/queries/themes')>()),
  reviewThemeCopy: reviewCopyMock,
  copyTheme: copyThemeMock,
}))
// A single site: there are no workspaces.
vi.mock('@/queries/tenants', () => ({ fetchMyTenants: vi.fn().mockResolvedValue([]) }))
vi.mock('@/composables/useNotify', () => ({
  useNotify: () => notify,
}))
// Nuxt UI's Link override pulls useRoute from vue-router/auto (UButton renders through it).
vi.mock('vue-router/auto', () => ({
  useRoute: () => routeState,
  useRouter: () => ({ push: vi.fn(), resolve: vi.fn() }),
}))

// What another tab of the admin says.
const told = vi.hoisted(() => vi.fn())
const heard = vi.hoisted(() => ({ listeners: [] as ((change: { kind: string }) => void)[] }))
vi.mock('@/composables/useAppearanceChanges', () => ({
  useAppearanceChanges: () => ({
    notify: told,
    onChange: (listener: (change: { kind: string }) => void) => heard.listeners.push(listener),
    dispose: vi.fn(),
  }),
}))

import { liveReview, review } from './helpers/themeServer'
import TemplatesPage from '@/pages/templates/index.vue'

const liveOnShop = () => {
  const { reserved, goes_live_on } = liveReview('Shop')
  return { reserved, goes_live_on }
}

const rows = (): TemplateRow[] => [
  { path: 'entry.twig', origin: 'default', overridden: false, updated_at: null },
  { path: 'entry/blog.twig', origin: 'db', overridden: true, updated_at: '2026-07-03 10:00:00' },
]

const detail = (): TemplateDetail => ({
  path: 'entry.twig',
  theme: 'default',
  origin: 'default',
  source: '{% extends "layout.twig" %}',
  version_uuid: null,
})

// CodeMirror needs real DOM APIs jsdom lacks; the editor is stubbed — the page's
// logic (list, open, save, violations) is what's under test.
const mountPage = () =>
  mount(TemplatesPage, { global: { stubs: { TemplateEditor: true, HistoryPanel: true } } })

describe('templates page', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    notify.success.mockClear()
    notify.error.mockClear()
    fetchTemplatesMock
      .mockReset()
      .mockResolvedValue({ theme: 'default', themes: ['default'], templates: rows() })
    fetchTemplateMock.mockReset().mockResolvedValue(detail())
    saveTemplateMock.mockReset()
    reviewCopyMock.mockReset()
    copyThemeMock.mockReset()
    routeState.query = {}
    document.body.innerHTML = ''
  })

  it('opens the template a link names', async () => {
    routeState.query = { path: 'entry.twig' }
    mountPage()
    await flushPromises()

    expect(fetchTemplateMock).toHaveBeenCalledWith('entry.twig', 'default')
  })

  it('a block template that does not exist yet opens as a starter that emits the style settings', async () => {
    // The block type page links here; before, a block's template could not be started in the admin.
    routeState.query = { path: 'blocks/hero-banner.twig' }
    const starterSource =
      "<div class=\"thallo-block thallo-block-hero-banner{{ style_classes('root') }}\"{{ style_attrs('root') }}>\n</div>\n"
    fetchTemplateMock.mockResolvedValue({
      path: 'blocks/hero-banner.twig',
      theme: 'default',
      origin: 'starter',
      source: starterSource,
      version_uuid: null,
    })
    saveTemplateMock.mockResolvedValue({ version_uuid: 'v1' })
    const wrapper = mountPage()
    await flushPromises()

    const editor = wrapper.findComponent({ name: 'TemplateEditor' })
    const starter = String(editor.props('modelValue'))
    expect(starter).toContain("style_attrs('root')")
    expect(starter).toContain("style_classes('root')")
    expect(starter).toContain('thallo-block-hero-banner')
    expect(notify.error).not.toHaveBeenCalled()

    await wrapper.find('[data-test="save-template"]').trigger('click')
    await flushPromises()
    expect(saveTemplateMock).toHaveBeenCalledWith('blocks/hero-banner.twig', starter, 'default')
  })

  it("lists a save's warnings beside the editor, and a clean save clears them", async () => {
    // Custom style values spec §3.4: an element still drawn with style_classes() saves, and the
    // author is told custom values will not apply there.
    routeState.query = { path: 'entry.twig' }
    const warning = 'root: custom values will not apply until this element uses style_element()'
    saveTemplateMock.mockResolvedValue({ version_uuid: 'v1', warnings: [warning] })
    const wrapper = mountPage()
    await flushPromises()

    await wrapper.find('[data-test="save-template"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="save-warnings"]').text()).toContain(warning)
    expect(notify.success).toHaveBeenCalled()

    saveTemplateMock.mockResolvedValue({ version_uuid: 'v2', warnings: [] })
    await wrapper.find('[data-test="save-template"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="save-warnings"]').exists()).toBe(false)
  })

  it('a save refreshes the block types, whose Custom availability follows the template', async () => {
    routeState.query = { path: 'entry.twig' }
    saveTemplateMock.mockResolvedValue({ version_uuid: 'v1', warnings: [] })
    const wrapper = mountPage()
    await flushPromises()
    const invalidate = vi.spyOn(useQueryCache(), 'invalidateQueries')

    await wrapper.find('[data-test="save-template"]').trigger('click')
    await flushPromises()
    expect(invalidate).toHaveBeenCalledWith({ key: qk.blockTypes() })
  })

  it('lists templates grouped by family with origin badges', async () => {
    const wrapper = mountPage()
    await flushPromises()

    expect(wrapper.find('[data-test="template-item-entry.twig"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="template-item-entry/blog.twig"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('Select a template to view or override it.')
  })

  it('search filters files and force-opens matching folders', async () => {
    const wrapper = mountPage()
    await flushPromises()

    const search = wrapper.find(
      '[data-test="template-search"] input, input[data-test="template-search"]',
    )
    await search.setValue('blog')
    expect(wrapper.find('[data-test="template-item-entry/blog.twig"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="template-item-entry.twig"]').exists()).toBe(false)
    // The matching folder is force-open while searching.
    expect(wrapper.find('[data-test="template-group-entry"]').attributes('aria-expanded')).toBe(
      'true',
    )

    await search.setValue('zzz')
    expect(wrapper.text()).toContain('No templates match')
  })

  describe('Duplicate', () => {
    const copyReview = (more: Parameters<typeof review>[0] = {}) =>
      review({ action: 'duplicate', destination: 'corporate', source: 'default', ...more })
    const at = (name: string) => document.querySelector<HTMLElement>(`[data-test="${name}"]`)
    const click = async (name: string) => {
      at(name)!.dispatchEvent(new MouseEvent('click', { bubbles: true }))
      await flushPromises()
    }
    const type = async (name: string) => {
      const input = document.querySelector(
        'input[data-test="clone-theme-name"]',
      ) as HTMLInputElement
      input.value = name
      input.dispatchEvent(new Event('input', { bubbles: true }))
      await flushPromises()
      return input
    }
    async function openDialog() {
      const wrapper = mount(TemplatesPage, {
        global: { stubs: { TemplateEditor: true, HistoryPanel: true } },
        attachTo: document.body,
      })
      await flushPromises()
      // The modal teleports — reach it through the document (house rules).
      await wrapper.find('[data-test="clone-theme-open"]').trigger('click')
      await flushPromises()
      return wrapper
    }
    const copied = { theme: 'corporate', themes: ['default', 'corporate'] }

    it('copies the CURRENT theme in one step and switches editing to the copy', async () => {
      reviewCopyMock.mockResolvedValue(copyReview())
      copyThemeMock.mockResolvedValue(copied)
      await openDialog()
      await type('corporate')
      await click('clone-theme-submit')
      expect(reviewCopyMock).toHaveBeenCalledWith('default', 'corporate')
      expect(copyThemeMock).toHaveBeenCalledWith('token-1', false, null)
      expect(notify.success).toHaveBeenCalled()
      // Switching to the copy reloads the listing under ?theme=corporate.
      expect(fetchTemplatesMock).toHaveBeenLastCalledWith('corporate')
    })

    it('is not there for whoever may not change themes, and waits until the theme is known', async () => {
      const listing = { theme: 'default', themes: ['default'], templates: [] }
      const mountPage = () =>
        mount(TemplatesPage, { global: { stubs: { TemplateEditor: true, HistoryPanel: true } } })
      let answer: (listing: unknown) => void = () => {}
      fetchTemplatesMock.mockReturnValueOnce(new Promise((yes) => (answer = yes)))
      const w = mountPage()
      await flushPromises()
      expect(w.find('[data-test="clone-theme-open"]').attributes('disabled')).toBeDefined()
      answer(listing) // from before `manage` was there
      await flushPromises()
      expect(w.find('[data-test="clone-theme-open"]').attributes('disabled')).toBeUndefined()

      fetchTemplatesMock.mockResolvedValueOnce({
        ...listing,
        manage: { allowed: false, download: true },
      })
      const other = mountPage()
      await flushPromises()
      expect(other.find('[data-test="clone-theme-open"]').exists()).toBe(false)
    })

    it('a name taken meanwhile has the list of themes read again', async () => {
      reviewCopyMock.mockResolvedValue(copyReview())
      copyThemeMock.mockRejectedValue(
        new ApiError(
          'Is taken.',
          422,
          {},
          { error: { details: { reason: 'taken', message: 'Is taken.', list: [], review: null } } },
        ),
      )
      await openDialog()
      await type('corporate')
      fetchTemplatesMock.mockClear()
      await click('clone-theme-submit')
      expect(fetchTemplatesMock).toHaveBeenCalledTimes(1)
      expect(document.querySelector('[role="dialog"]')!.textContent).toContain('Is taken.')
    })

    it('Enter does the same, and only once', async () => {
      reviewCopyMock.mockResolvedValue(copyReview())
      copyThemeMock.mockResolvedValue(copied)
      await openDialog()
      const input = await type('corporate')
      for (let i = 0; i < 2; i++) {
        input.dispatchEvent(new KeyboardEvent('keyup', { key: 'Enter', bubbles: true }))
      }
      await flushPromises()
      expect(reviewCopyMock).toHaveBeenCalledTimes(1)
      expect(copyThemeMock).toHaveBeenCalledTimes(1)
    })

    it('a name in use is said first, and takes its own tick', async () => {
      reviewCopyMock.mockResolvedValue(copyReview(liveOnShop()))
      copyThemeMock.mockResolvedValue(copied)
      await openDialog()
      await type('corporate')
      await click('clone-theme-submit')
      expect(copyThemeMock).not.toHaveBeenCalled()
      expect(at('theme-live-box')!.textContent).toContain('Make it live on: Shop')
      expect(at('theme-trust')).toBeNull() // it is here already
      const button = at('clone-theme-submit') as HTMLButtonElement
      expect(button.textContent).toContain('live')
      expect(button.disabled).toBe(true)
      await click('theme-live-tick')
      await click('clone-theme-submit')
      expect(reviewCopyMock).toHaveBeenCalledTimes(1)
      expect(copyThemeMock).toHaveBeenCalledWith('token-1', true, null)
    })

    it('another name starts over: what was reviewed is not for it', async () => {
      reviewCopyMock.mockResolvedValueOnce(copyReview({ taken: 'Is taken.', installable: false }))
      reviewCopyMock.mockResolvedValueOnce(copyReview({ token: 'token-2', destination: 'other' }))
      copyThemeMock.mockResolvedValue({ theme: 'other', themes: ['default', 'other'] })
      await openDialog()
      await type('corporate')
      await click('clone-theme-submit')
      expect(document.body.textContent).toContain('Is taken.')
      await type('other')
      expect(document.body.textContent).not.toContain('Is taken.')
      await click('clone-theme-submit')
      expect(copyThemeMock).toHaveBeenCalledWith('token-2', false, null)
    })

    it('what else is in the way is shown before anything is made', async () => {
      reviewCopyMock.mockResolvedValue(
        copyReview({ notices: ['"img" is a link to a folder. The copy gets it empty.'] }),
      )
      copyThemeMock.mockResolvedValue(copied)
      await openDialog()
      await type('corporate')
      await click('clone-theme-submit')
      expect(copyThemeMock).not.toHaveBeenCalled()
      expect(at('theme-notices')!.textContent).toContain('link to a folder')
      await click('clone-theme-submit')
      expect(copyThemeMock).toHaveBeenCalledWith('token-1', false, null)
    })

    it('what changed meanwhile is shown with its new review', async () => {
      const changed = (next: unknown) =>
        new ApiError(
          'Changed.',
          409,
          {},
          {
            error: { details: { reason: 'changed', message: 'Changed.', list: [], review: next } },
          },
        )
      reviewCopyMock.mockResolvedValue(copyReview({ token: 'token-8' }))
      copyThemeMock
        .mockRejectedValueOnce(changed(copyReview({ token: 'token-7' })))
        .mockRejectedValueOnce(changed(null))
        .mockResolvedValue(copied)
      await openDialog()
      await type('corporate')
      await click('clone-theme-submit')
      expect(document.body.textContent).toContain('Changed.')
      await click('clone-theme-submit') // the one it came with; refused with none
      expect(copyThemeMock).toHaveBeenLastCalledWith('token-7', false, null)
      expect(reviewCopyMock).toHaveBeenCalledTimes(2)
      await click('clone-theme-submit')
      expect(copyThemeMock).toHaveBeenLastCalledWith('token-8', false, null)
    })

    it('a refused name is said in the dialog, which stays open', async () => {
      reviewCopyMock.mockRejectedValue(new ApiError('Small letters only.', 422, {}, null))
      await openDialog()
      await type('Über')
      await click('clone-theme-submit')
      expect(document.querySelector('[role="dialog"]')!.textContent).toContain(
        'Small letters only.',
      )
      expect(copyThemeMock).not.toHaveBeenCalled()
    })

    it('left while it is made, how it ended is said; left while it is looked at, nothing is', async () => {
      let answer: (made: unknown) => void = () => {}
      copyThemeMock.mockReturnValue(new Promise((yes) => (answer = yes)))
      reviewCopyMock.mockResolvedValue(copyReview())
      let w = await openDialog()
      await type('corporate')
      await click('clone-theme-submit')
      w.unmount()
      told.mockClear()
      answer({ theme: 'corporate', themes: ['default', 'corporate'] })
      await flushPromises()
      expect(String(notify.success.mock.calls[0])).toContain('Theme “corporate” was created')
      expect(told.mock.calls).toEqual([['themes']])

      copyThemeMock.mockClear()
      let reviewed: (r: unknown) => void = () => {}
      reviewCopyMock.mockReturnValue(new Promise((yes) => (reviewed = yes)))
      w = await openDialog()
      await type('corporate')
      await click('clone-theme-submit')
      w.unmount()
      reviewed(copyReview())
      await flushPromises()
      expect(copyThemeMock).not.toHaveBeenCalled()
    })

    it('a lost answer leaves the focus in the dialog, and leaving then tells the other tabs', async () => {
      reviewCopyMock.mockResolvedValue(copyReview())
      copyThemeMock.mockImplementation(() => {
        ;(document.activeElement as HTMLElement | null)?.blur()
        return Promise.reject(new TypeError('Failed to fetch'))
      })
      const w = await openDialog()
      await type('corporate')
      await click('clone-theme-submit')
      expect(document.activeElement).toBe(
        document.querySelector('[data-test="clone-theme-submit"]'),
      )
      told.mockClear()
      w.unmount()
      expect(told.mock.calls).toEqual([['themes'], ['appearance']])
    })

    it('a copy is told to the lists of the other tabs', async () => {
      reviewCopyMock.mockResolvedValue(copyReview())
      copyThemeMock.mockResolvedValue({ theme: 'corporate', themes: ['default', 'corporate'] })
      await openDialog()
      told.mockClear()
      await type('corporate')
      await click('clone-theme-submit')
      expect(told.mock.calls).toEqual([['themes']])
    })

    it('closed while it is looked at, nothing is made', async () => {
      let answer: (r: unknown) => void = () => {}
      reviewCopyMock.mockReturnValue(new Promise((yes) => (answer = yes)))
      await openDialog()
      await type('corporate')
      await click('clone-theme-submit')
      await click('clone-theme-cancel')
      answer(copyReview())
      await flushPromises()
      expect(copyThemeMock).not.toHaveBeenCalled()
    })
  })

  describe('themes that were changed in another tab', () => {
    const change = async (kind = 'themes') => {
      heard.listeners.forEach((listener) => listener({ kind }))
      await flushPromises()
    }
    const opened = async () => {
      heard.listeners = []
      routeState.query = { path: 'entry.twig' }
      fetchTemplatesMock.mockResolvedValue({
        theme: 'aurora',
        themes: ['default', 'aurora'],
        templates: rows(),
      })
      const w = mountPage()
      await flushPromises()
      return w
    }
    const editor = (w: ReturnType<typeof mountPage>) => w.findComponent({ name: 'TemplateEditor' })
    const isGone = (theme = '') =>
      theme === 'aurora'
        ? Promise.reject(new ApiError('Unknown theme.', 404, {}, null))
        : Promise.resolve({ theme: 'default', themes: ['default'], templates: rows() })

    it('have the list read again, and what is being typed stays', async () => {
      const w = await opened()
      editor(w).vm.$emit('update:modelValue', 'typed')
      fetchTemplatesMock.mockClear()
      fetchTemplateMock.mockClear()
      await change('appearance')
      expect(fetchTemplatesMock).not.toHaveBeenCalled()
      await change()
      expect(fetchTemplatesMock).toHaveBeenCalledWith('aurora')
      expect(editor(w).props('modelValue')).toBe('typed')
      expect(w.find('[data-test="template-changed"]').exists()).toBe(false)
    })

    it('show the text of now where nothing was typed, and Undo does not bring back the old', async () => {
      const w = await opened()
      const before = editor(w).vm
      await change() // the same text: nothing moves
      expect(editor(w).vm).toBe(before)
      fetchTemplateMock.mockResolvedValue({ ...detail(), source: 'of 2.0.0' })
      await change()
      expect(editor(w).props('modelValue')).toBe('of 2.0.0')
      expect(editor(w).vm).not.toBe(before) // another editor has another history
      expect(w.find('[data-test="template-changed"]').exists()).toBe(false)
    })

    it('say so where something was typed, until it is the same again', async () => {
      const w = await opened()
      editor(w).vm.$emit('update:modelValue', 'typed')
      fetchTemplateMock.mockResolvedValue({ ...detail(), source: 'of 2.0.0' })
      await change()
      expect(editor(w).props('modelValue')).toBe('typed')
      expect(w.find('[data-test="template-changed"]').text()).toContain('earlier version')
      fetchTemplateMock.mockResolvedValue(detail())
      await change()
      expect(w.find('[data-test="template-changed"]').exists()).toBe(false)
    })

    it('do not undo a Save that was made while they were read', async () => {
      const w = await opened()
      const save = () => w.find('[data-test="save-template"]').trigger('click')
      const hold = () => {
        let answer: (d: TemplateDetail) => void = () => {}
        fetchTemplateMock.mockReturnValueOnce(new Promise((yes) => (answer = yes)))
        return (source: string) => answer({ ...detail(), source })
      }
      // Saved, and then comes what was there before.
      let late = hold()
      editor(w).vm.$emit('update:modelValue', 'typed')
      saveTemplateMock.mockResolvedValue({ version_uuid: 'v1' })
      await change()
      await save()
      await flushPromises()
      late(detail().source)
      await flushPromises()
      expect(editor(w).props('modelValue')).toBe('typed')

      // Still being saved.
      fetchTemplateMock.mockResolvedValue({ ...detail(), source: 'typed' })
      late = hold()
      await change()
      let saved: (v: unknown) => void = () => {}
      saveTemplateMock.mockReturnValueOnce(new Promise((yes) => (saved = yes)))
      await save()
      await flushPromises()
      late('of 2.0.0')
      await flushPromises()
      expect(editor(w).props('modelValue')).toBe('typed')
      saved({ version_uuid: 'v2' })
      await flushPromises()
    })

    it('drop the list of a theme when another one was chosen since', async () => {
      const w = await opened()
      const page = w.vm as unknown as { switchTheme: (t: string) => Promise<void>; theme: string }
      const held: { yes: (l: unknown) => void; no: (e: Error) => void }[] = []
      fetchTemplatesMock.mockImplementation(() => new Promise((yes, no) => held.push({ yes, no })))
      const list = (theme: string) => ({ theme, themes: ['default', 'aurora', 'x'], templates: [] })
      for (const next of ['default', 'x', 'aurora']) void page.switchTheme(next)
      held[0]!.yes(list('default'))
      held[1]!.no(new Error('offline'))
      await flushPromises()
      expect(page.theme).toBe('aurora')
      expect(notify.error).not.toHaveBeenCalled()
      held[2]!.yes(list('aurora'))
      await flushPromises()
      expect(page.theme).toBe('aurora')
    })

    it('close a template that the theme does not have any more, unless something was typed', async () => {
      for (const typed of [false, true]) {
        const w = await opened()
        if (typed) editor(w).vm.$emit('update:modelValue', 'typed')
        fetchTemplateMock.mockRejectedValue(new ApiError('No such template.', 404, {}, null))
        await change()
        expect(editor(w).exists()).toBe(typed)
        expect(w.find('[data-test="template-changed"]').exists()).toBe(typed)
        fetchTemplateMock.mockReset().mockResolvedValue(detail())
        w.unmount()
      }
    })

    it('drop an answer that comes after another template was opened, or another theme', async () => {
      const w = await opened()
      let late: (d: TemplateDetail) => void = () => {}
      fetchTemplateMock.mockReturnValueOnce(new Promise((yes) => (late = yes)))
      await change()
      fetchTemplateMock.mockResolvedValue({ ...detail(), path: 'entry/blog.twig', source: 'blog' })
      await w.find('[data-test="template-item-entry/blog.twig"]').trigger('click')
      await flushPromises()
      late({ ...detail(), source: 'of 2.0.0' })
      await flushPromises()
      expect(editor(w).props('modelValue')).toBe('blog')

      // The themes of now, after another one was chosen.
      let lateList: (l: unknown) => void = () => {}
      fetchTemplatesMock.mockReturnValueOnce(new Promise((yes) => (lateList = yes)))
      await change()
      fetchTemplatesMock.mockResolvedValue({
        theme: 'default',
        themes: ['default', 'aurora'],
        templates: [],
      })
      await (w.vm as unknown as { switchTheme: (t: string) => Promise<void> }).switchTheme(
        'default',
      )
      lateList({ theme: 'aurora', themes: ['aurora'], templates: rows() })
      await flushPromises()
      expect(w.find('[data-test="theme-select"]').text()).toContain('default')
      expect((w.vm as unknown as { themeItems: string[] }).themeItems).toContain('default')
    })

    it('where this one was deleted, the text stays to be copied, and the others can be chosen', async () => {
      const w = await opened()
      editor(w).vm.$emit('update:modelValue', 'typed')
      fetchTemplatesMock.mockImplementation(isGone)
      await change()
      expect(editor(w).props('modelValue')).toBe('typed')
      expect(w.find('[data-test="theme-gone"]').text()).toContain('aurora')
      expect((w.vm as unknown as { themeItems: string[] }).themeItems).toEqual(['default'])
      expect(notify.error).not.toHaveBeenCalled()
    })

    it('where this one was deleted and nothing was typed, the live one is opened', async () => {
      const w = await opened()
      fetchTemplatesMock.mockImplementation(isGone)
      await change()
      expect(editor(w).exists()).toBe(false)
      expect(w.find('[data-test="theme-gone"]').exists()).toBe(false)
      expect(w.find('[data-test="theme-select"]').text()).toContain('default')
    })
  })

  describe('a Save over something that was changed meanwhile', () => {
    const at = (w: ReturnType<typeof mountPage>, name: string) => w.find(`[data-test="${name}"]`)
    const editor = (w: ReturnType<typeof mountPage>) => w.findComponent({ name: 'TemplateEditor' })
    const press = async (w: ReturnType<typeof mountPage>, name: string) => {
      await at(w, name).trigger('click')
      await flushPromises()
    }
    const typed = async (path = 'entry.twig') => {
      routeState.query = { path }
      saveTemplateMock.mockResolvedValue({ version_uuid: 'v1', warnings: [] })
      const w = mountPage()
      await flushPromises()
      editor(w).vm.$emit('update:modelValue', 'typed')
      await flushPromises()
      return w
    }

    it('is not made; the text stays until one is chosen', async () => {
      const w = await typed()
      fetchTemplateMock.mockResolvedValue({ ...detail(), source: 'of 2.0.0' })
      await press(w, 'save-template')
      expect(saveTemplateMock).not.toHaveBeenCalled()
      expect(at(w, 'template-changed').text()).toContain('not saved')
      expect(editor(w).props('modelValue')).toBe('typed')
      expect(at(w, 'save-template').attributes('disabled')).toBeUndefined()
      await press(w, 'save-template') // pressed again, it says the same
      expect(saveTemplateMock).not.toHaveBeenCalled()

      await press(w, 'save-anyway')
      expect(saveTemplateMock).toHaveBeenCalledExactlyOnceWith('entry.twig', 'typed', 'default')
      expect(at(w, 'template-changed').exists()).toBe(false)
    })

    it('asks nothing where what is there now is what was typed', async () => {
      const w = await typed()
      fetchTemplateMock.mockResolvedValue({ ...detail(), source: 'typed' })
      await press(w, 'save-template')
      expect(saveTemplateMock).toHaveBeenCalledTimes(1)
    })

    it('asks again where it was changed once more', async () => {
      const w = await typed()
      fetchTemplateMock.mockResolvedValue({ ...detail(), source: 'of 2.0.0' })
      await press(w, 'save-template')
      fetchTemplateMock.mockResolvedValue({ ...detail(), source: 'of 3.0.0' })
      await press(w, 'save-anyway')
      expect(saveTemplateMock).not.toHaveBeenCalled()
      expect(at(w, 'template-changed').exists()).toBe(true)
    })

    it('the new one can be opened in its place', async () => {
      const w = await typed()
      const before = editor(w).vm
      fetchTemplateMock.mockResolvedValue({ ...detail(), source: 'of 2.0.0' })
      await press(w, 'save-template')
      await press(w, 'open-new')
      expect(editor(w).props('modelValue')).toBe('of 2.0.0')
      expect(editor(w).vm).not.toBe(before)
      expect(at(w, 'template-changed').exists()).toBe(false)
      expect(saveTemplateMock).not.toHaveBeenCalled()
      await press(w, 'save-template') // what is there now is what was opened
      expect(saveTemplateMock).toHaveBeenCalledTimes(1)
    })

    it('asks nothing where it is the same, or where it cannot be read', async () => {
      const w = await typed()
      await press(w, 'save-template')
      expect(saveTemplateMock).toHaveBeenCalledTimes(1)
      // Then it is what was just saved.
      fetchTemplateMock.mockResolvedValue({ ...detail(), origin: 'db', source: 'typed' })
      editor(w).vm.$emit('update:modelValue', 'typed more')
      await press(w, 'save-template')
      expect(saveTemplateMock).toHaveBeenCalledTimes(2)
      fetchTemplateMock.mockRejectedValue(new TypeError('Failed to fetch'))
      await press(w, 'save-template')
      expect(saveTemplateMock).toHaveBeenCalledTimes(3)
    })

    it('custom.css that nobody saved is empty, and one that somebody saved is another', async () => {
      const none = new ApiError('Not found.', 404, {}, null)
      const w = await typed()
      fetchTemplateMock.mockRejectedValue(none)
      await press(w, 'template-item-custom.css')
      editor(w).vm.$emit('update:modelValue', '.a {}')
      await press(w, 'save-template')
      expect(saveTemplateMock).toHaveBeenCalledExactlyOnceWith('custom.css', '.a {}', 'default')

      await press(w, 'template-item-custom.css')
      fetchTemplateMock.mockResolvedValue({ ...detail(), path: 'custom.css', source: '.b {}' })
      editor(w).vm.$emit('update:modelValue', '.c {}')
      await press(w, 'save-template')
      expect(saveTemplateMock).toHaveBeenCalledTimes(1)
      expect(at(w, 'template-changed').exists()).toBe(true)
    })

    it('is said to be not saved where another template was opened meanwhile', async () => {
      const w = await typed()
      let answer: (d: TemplateDetail) => void = () => {}
      fetchTemplateMock.mockReturnValueOnce(new Promise((yes) => (answer = yes)))
      await press(w, 'save-template')
      fetchTemplateMock.mockResolvedValue({ ...detail(), path: 'entry/blog.twig', source: 'blog' })
      await press(w, 'template-item-entry/blog.twig')
      answer({ ...detail(), source: 'of 2.0.0' })
      await flushPromises()
      expect(saveTemplateMock).not.toHaveBeenCalled()
      expect(notify.error.mock.calls[0]![1]).toContain('entry.twig was not saved')
      expect(at(w, 'template-changed').exists()).toBe(false)
    })
  })

  it('the theme switcher is always visible and carries the active theme', async () => {
    // Always rendered — even with one theme it shows WHERE switching lives.
    const wrapper = mountPage()
    await flushPromises()
    const select = wrapper.find('[data-test="theme-select"]')
    expect(select.exists()).toBe(true)
    expect(select.text()).toContain('default')
  })

  it('read-only theme files open as viewers without save/history controls', async () => {
    fetchTemplatesMock.mockResolvedValue({
      theme: 'default',
      themes: ['default'],
      templates: [
        ...rows(),
        {
          path: 'assets/site.css',
          origin: 'default',
          overridden: false,
          updated_at: null,
          readonly: true,
        },
      ],
    })
    fetchTemplateMock.mockResolvedValue({
      path: 'assets/site.css',
      theme: 'default',
      origin: 'default',
      source: '.site-header { display: flex; }',
      version_uuid: null,
      readonly: true,
    })
    const wrapper = mountPage()
    await flushPromises()

    const row = wrapper.find('[data-test="template-item-assets/site.css"]')
    expect(row.exists()).toBe(true)
    expect(row.text()).toContain('read-only')

    await row.trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="readonly-note"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="readonly-badge"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="save-template"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="history-button"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="delete-override"]').exists()).toBe(false)
  })

  it('disk-only rows show the pinned reason in the read-only note', async () => {
    fetchTemplatesMock.mockResolvedValue({
      theme: 'default',
      themes: ['default'],
      templates: [
        ...rows(),
        {
          path: 'blocks/html.twig',
          origin: 'default',
          overridden: false,
          updated_at: null,
          readonly: true,
        },
      ],
    })
    fetchTemplateMock.mockResolvedValue({
      path: 'blocks/html.twig',
      theme: 'default',
      origin: 'default',
      source: '{{ html|raw }}',
      version_uuid: null,
      readonly: true,
      readonly_reason: 'Raw-HTML escape hatch — |raw by design; disk-only.',
    })
    const wrapper = mountPage()
    await flushPromises()

    await wrapper.find('[data-test="template-item-blocks/html.twig"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="readonly-badge"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="save-template"]').exists()).toBe(false)
    const note = wrapper.find('[data-test="readonly-note"]')
    expect(note.exists()).toBe(true)
    expect(note.text()).toContain('Raw-HTML escape hatch')
  })

  it('the pinned custom.css entry opens the empty state on 404 without an error toast', async () => {
    const wrapper = mountPage()
    await flushPromises()

    const pinned = wrapper.find('[data-test="template-item-custom.css"]')
    expect(pinned.exists()).toBe(true) // always visible, even before the first save
    expect(pinned.text()).toContain('empty')

    fetchTemplateMock.mockRejectedValueOnce(new ApiError('Not Found', 404, {}, {}))
    await pinned.trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="template-detail"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="custom-css-note"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="fs-origin-note"]').exists()).toBe(false)
    expect(notify.error).not.toHaveBeenCalled()
  })

  it('a saved custom.css row flips the badge to db and never joins folder groups', async () => {
    fetchTemplatesMock.mockResolvedValue({
      theme: 'default',
      themes: ['default'],
      templates: [
        ...rows(),
        { path: 'custom.css', origin: 'db', overridden: true, updated_at: '2026-07-05 09:00:00' },
      ],
    })
    const wrapper = mountPage()
    await flushPromises()

    expect(wrapper.find('[data-test="template-item-custom.css"]').text()).toContain('db')
    // No 'root' folder entry for it — the pinned Site entry owns the path.
    expect(wrapper.findAll('[data-test="template-item-custom.css"]')).toHaveLength(1)
  })

  it('folders collapse by default except root, and expand independently', async () => {
    const wrapper = mountPage()
    await flushPromises()

    const rootGroup = wrapper.find('[data-test="template-group-root"]')
    const entryGroup = wrapper.find('[data-test="template-group-entry"]')
    expect(rootGroup.exists()).toBe(true)
    expect(entryGroup.exists()).toBe(true)
    expect(rootGroup.attributes('aria-expanded')).toBe('true') // root opens by default
    expect(entryGroup.attributes('aria-expanded')).toBe('false')

    await entryGroup.trigger('click')
    expect(entryGroup.attributes('aria-expanded')).toBe('true')

    await rootGroup.trigger('click') // root still toggles closed
    expect(rootGroup.attributes('aria-expanded')).toBe('false')
  })

  it('opening a filesystem template shows the copy-from-disk note', async () => {
    const wrapper = mountPage()
    await flushPromises()
    await wrapper.find('[data-test="template-item-entry.twig"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="template-detail"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="fs-origin-note"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="delete-override"]').exists()).toBe(false) // fs: nothing to delete
  })

  it('groups package templates into their folder and badges the origin', async () => {
    fetchTemplatesMock.mockResolvedValue({
      theme: 'default',
      themes: ['default'],
      templates: [
        ...rows(),
        { path: 'shop/checkout.twig', origin: 'package', overridden: false, updated_at: null },
      ],
    })
    const wrapper = mountPage()
    await flushPromises()

    expect(wrapper.text()).toContain('shop')
    await wrapper.find('[data-test="template-group-shop"]').trigger('click')
    await flushPromises()

    const row = wrapper.find('[data-test="template-item-shop/checkout.twig"]')
    expect(row.exists()).toBe(true)
    expect(row.text()).toContain('package')
    expect(wrapper.find('[data-test="package-origin-note"]').exists()).toBe(false) // not selected yet
  })

  it('shows the immutable-baseline note for a selected package template', async () => {
    fetchTemplatesMock.mockResolvedValue({
      theme: 'default',
      themes: ['default'],
      templates: [
        ...rows(),
        { path: 'shop/checkout.twig', origin: 'package', overridden: false, updated_at: null },
      ],
    })
    fetchTemplateMock.mockResolvedValue({
      path: 'shop/checkout.twig',
      theme: 'default',
      origin: 'package',
      source: '{{ product.name }}',
      version_uuid: null,
    })
    const wrapper = mountPage()
    await flushPromises()

    await wrapper.find('[data-test="template-group-shop"]').trigger('click')
    await flushPromises()
    await wrapper.find('[data-test="template-item-shop/checkout.twig"]').trigger('click')
    await flushPromises()

    const note = wrapper.find('[data-test="package-origin-note"]')
    expect(note.exists()).toBe(true)
    expect(note.text()).toContain('Package template')
    expect(note.text()).toContain('never modified')
  })

  it('a read-only package template shows the read-only note, not the package note', async () => {
    fetchTemplatesMock.mockResolvedValue({
      theme: 'default',
      themes: ['default'],
      templates: [
        ...rows(),
        {
          path: 'shop/checkout.twig',
          origin: 'package',
          overridden: false,
          updated_at: null,
          readonly: true,
        },
      ],
    })
    fetchTemplateMock.mockResolvedValue({
      path: 'shop/checkout.twig',
      theme: 'default',
      origin: 'package',
      source: '{{ product.name }}',
      version_uuid: null,
      readonly: true,
      readonly_reason: 'Package-pinned checkout flow — override via the database instead.',
    })
    const wrapper = mountPage()
    await flushPromises()

    await wrapper.find('[data-test="template-group-shop"]').trigger('click')
    await flushPromises()
    await wrapper.find('[data-test="template-item-shop/checkout.twig"]').trigger('click')
    await flushPromises()

    const readonlyNote = wrapper.find('[data-test="readonly-note"]')
    expect(readonlyNote.exists()).toBe(true)
    expect(readonlyNote.text()).toContain('Package-pinned checkout flow')
    expect(wrapper.find('[data-test="package-origin-note"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="save-template"]').exists()).toBe(false)
  })

  it('a 422 save renders the linter violations at their lines', async () => {
    saveTemplateMock.mockRejectedValue(
      new ApiError(
        'Template policy violations.',
        422,
        {},
        {
          success: false,
          message: 'Template policy violations.',
          errors: [{ line: 2, message: 'Filter "raw" is not allowed.' }],
        },
      ),
    )
    const wrapper = mountPage()
    await flushPromises()
    await wrapper.find('[data-test="template-item-entry.twig"]').trigger('click')
    await flushPromises()
    await wrapper.find('[data-test="save-template"]').trigger('click')
    await flushPromises()

    const violations = wrapper.findAll('[data-test="violation"]')
    expect(violations).toHaveLength(1)
    expect(violations[0]!.text()).toContain('Line 2')
    expect(violations[0]!.text()).toContain('raw')
    expect(notify.error).not.toHaveBeenCalled() // violations render inline, not as a toast
  })

  describe('a stored edit that breaks the rules', () => {
    const stored = (violations?: { line: number; message: string }[]) => ({
      path: 'entry.twig',
      theme: 'default',
      origin: 'db',
      source: 'stored',
      version_uuid: 'v00000000001',
      ...(violations ? { violations } : {}),
    })
    const broken = stored([{ line: 3, message: 'Filter "raw" is not allowed.' }])
    const lines = (wrapper: ReturnType<typeof mountPage>) =>
      wrapper.findAll('[data-test="violation"]').map((line) => line.text())
    const note = (wrapper: ReturnType<typeof mountPage>) => wrapper.find('[data-test="not-used"]')
    async function openIt(detail: unknown) {
      fetchTemplateMock.mockResolvedValue(detail)
      const wrapper = mountPage()
      await flushPromises()
      await wrapper.find('[data-test="template-item-entry.twig"]').trigger('click')
      await flushPromises()
      return wrapper
    }
    async function saveIt(wrapper: ReturnType<typeof mountPage>) {
      await wrapper.find('[data-test="save-template"]').trigger('click')
      await flushPromises()
    }

    it('is said when it is opened, until it is saved', async () => {
      const wrapper = await openIt(broken)
      expect(note(wrapper).text()).toBe(
        'The site may not be using this edit. Correct these lines and save:',
      )
      expect(lines(wrapper)).toEqual(['Line 3: Filter "raw" is not allowed.'])
      saveTemplateMock.mockResolvedValue({ version_uuid: 'v00000000002' })
      await saveIt(wrapper)
      expect(note(wrapper).exists()).toBe(false)
      expect(lines(wrapper)).toEqual([])
    })

    it('a save that did not get through leaves it; a refused one names the lines of now', async () => {
      const wrapper = await openIt(broken)
      saveTemplateMock.mockRejectedValue(new ApiError('Offline', 0, {}, null))
      await saveIt(wrapper)
      expect(lines(wrapper)).toEqual(['Line 3: Filter "raw" is not allowed.'])
      const errors = [{ line: 7, message: 'Another.' }]
      saveTemplateMock.mockRejectedValue(new ApiError('Refused', 422, {}, { errors }))
      await saveIt(wrapper)
      expect(note(wrapper).exists()).toBe(true)
      expect(lines(wrapper)).toEqual(['Line 7: Another.'])
    })

    it('goes when another is opened, and an answer that does not say shows nothing', async () => {
      const wrapper = await openIt(broken)
      fetchTemplateMock.mockResolvedValue(stored())
      await wrapper.find('[data-test="template-item-entry.twig"]').trigger('click')
      await flushPromises()
      expect(note(wrapper).exists()).toBe(false)
      expect(lines(wrapper)).toEqual([])
    })
  })

  it('a successful save toasts and marks the template as a db override', async () => {
    saveTemplateMock.mockResolvedValue({ version_uuid: 'v00000000001' })
    const wrapper = mountPage()
    await flushPromises()
    await wrapper.find('[data-test="template-item-entry.twig"]').trigger('click')
    await flushPromises()
    await wrapper.find('[data-test="save-template"]').trigger('click')
    await flushPromises()

    expect(saveTemplateMock).toHaveBeenCalledWith(
      'entry.twig',
      '{% extends "layout.twig" %}',
      'default',
    )
    expect(notify.success).toHaveBeenCalled()
    expect(wrapper.find('[data-test="fs-origin-note"]').exists()).toBe(false) // now origin=db
  })
})
