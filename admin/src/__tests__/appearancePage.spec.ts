// Site › Appearance: how the site looks — the theme, its colours, the design settings, the logos
// and site icon. It shares the general settings endpoint with Settings › General and saves ONLY its
// own keys: the server leaves an omitted key unchanged, so neither page can overwrite the other's
// settings with a stale copy.
import { afterEach, describe, it, expect, vi, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { config, mount, flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import type { GeneralSettings } from '@/queries/generalSettings'

const settingsData = ref<GeneralSettings | undefined>(undefined)
const saveMock = vi.fn()
const notify = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }))

vi.mock('@/queries/generalSettings', () => ({
  useGeneralSettings: () => ({ data: settingsData, status: ref('success') }),
  useGeneralSettingsMutations: () => ({
    save: { mutateAsync: saveMock, isLoading: ref(false) },
  }),
}))
// "Preview on site" mints a preview session through the homepage entry.
const postMock = vi.hoisted(() => vi.fn())
vi.mock('@/api/client', () => ({ client: { POST: postMock } }))
vi.mock('@/composables/useNotify', () => ({
  useNotify: () => ({ success: notify.success, error: notify.error }),
}))
// The page renders FaviconPreview from blobDisplayUrl(form.site_favicon).
vi.mock('@/queries/media', () => ({
  blobDisplayUrl: (uuid: string) => `/blobs/${uuid}`,
  // The font fields (Custom typefaces) upload through it; their own spec covers the upload.
  useUploadMedia: () => ({ mutateAsync: vi.fn(), isLoading: { value: false } }),
}))
// Theme card options come from the render pack's themes endpoint.
const fetchRenderThemesMock = vi.hoisted(() => vi.fn())
vi.mock('@/queries/templates', () => ({
  fetchRenderThemes: fetchRenderThemesMock,
}))
// The open tab is the URL's ?tab=. One reactive route and router, shared by both module ids the
// page's router imports may resolve through (vue-router and vue-router/auto): push() and replace()
// record the call and move the route, as the router would.
const nav = await vi.hoisted(async () => {
  const { reactive } = await import('vue')
  const route = reactive({
    path: '/appearance',
    params: {},
    query: {} as Record<string, string>,
    hash: '',
  })
  const pushed = vi.fn()
  const replaced = vi.fn()
  const go = (to: { query: Record<string, string> }) => {
    route.query = { ...to.query }
  }
  // Recorded and then acted on: clearMocks drops a spy's implementation between tests.
  const router = {
    push: (to: { query: Record<string, string> }) => {
      pushed(to)
      go(to)
    },
    replace: (to: { query: Record<string, string> }) => {
      replaced(to)
      go(to)
    },
    resolve: () => ({}),
  }
  return { route, router, pushed, replaced }
})
const routeState = nav.route
const routerPush = nav.pushed
const routerReplace = nav.replaced
vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => nav.route,
  useRouter: () => nav.router,
}))
vi.mock('vue-router/auto', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => nav.route,
  useRouter: () => nav.router,
  RouterLink: { props: ['to'], template: '<a><slot /></a>' },
}))
// The real AssetField opens the blob picker; the page only needs v-model.
vi.mock('@/fields/components/AssetField.vue', () => ({
  default: {
    name: 'AssetField',
    props: {
      field: { type: Object, required: true },
      modelValue: { type: String, default: '' },
      emptyValue: { type: String, default: undefined },
    },
    emits: ['update:modelValue'],
    template:
      '<span><button type="button" data-test="stub-logo-pick" ' +
      "@click=\"$emit('update:modelValue', 'blob00000042')\">{{ modelValue }}</button>" +
      '<button type="button" data-test="stub-logo-clear" ' +
      '@click="$emit(\'update:modelValue\', emptyValue)">clear</button></span>',
  },
}))

// The font library (the Typefaces card, Custom's pickers): its own specs cover it; here, the fixture.
const fontLib = vi.hoisted(() => ({ data: null as unknown }))
vi.mock('@/queries/fontLibrary', async (importOriginal) => {
  const { ref: vref } = await import('vue')
  const { fontLibrary } = await import('./helpers/fontLibraryFixture')
  fontLib.data = vref(fontLibrary())
  const op = () => ({ mutateAsync: vi.fn(), isLoading: { value: false } })
  return {
    ...(await importOriginal<typeof import('@/queries/fontLibrary')>()),
    useFontLibrary: () => ({ data: fontLib.data }),
    fetchFontUsage: vi.fn(() => new Promise(() => {})),
    useFontLibraryMutations: () => ({
      create: op(),
      update: op(),
      addFace: op(),
      remove: op(),
      restore: op(),
      purge: op(),
      readAgain: op(),
    }),
  }
})
vi.mock('@/fonts/loadFamilyFaces', () => ({ loadFamilyFaces: vi.fn(() => Promise.resolve()) }))
// A saved appearance tells the admin's other tabs, whose open stages reload.
const told = vi.hoisted(() => vi.fn())
const heard = vi.hoisted(() => ({ listeners: [] as ((change: { kind: string }) => void)[] }))
vi.mock('@/composables/useAppearanceChanges', () => ({
  useAppearanceChanges: () => ({
    notify: told,
    onChange: (listener: (change: { kind: string }) => void) => {
      heard.listeners.push(listener)
      return () => {}
    },
    dispose: () => {},
  }),
}))

import AppearancePage from '@/pages/appearance/index.vue'

// The app's root provides the tooltips (the Typefaces card's Add button carries one).
config.global.stubs = { ...config.global.stubs, Tooltip: { template: '<div><slot /></div>' } }

const settings = (): GeneralSettings => ({
  site_name: 'Thallo',
  site_preview_url: '',
  default_locale: 'en',
  default_per_page: 20,
  max_per_page: 100,
  cache_ttl: 60,
  scheduler_enabled: true,
  webhooks_enabled: true,
  search_enabled: false,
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
  admin_url: '',
  listing_types: ['post'],
})

/** Exactly the keys this page owns, as the server sent them. */
const APPEARANCE = {
  theme: 'default',
  theme_accent: 'blue',
  theme_neutral: 'slate',
  theme_radius: 'round',
  theme_font: 'sans',
  theme_font_text_family: '',
  theme_font_headings_family: '',
  theme_background: 'plain',
  theme_color_mode: 'system',
  site_logo: '',
  site_logo_dark: '',
  site_favicon: '',
}
async function save(wrapper: ReturnType<typeof mount>) {
  const button = wrapper.find('[data-test="appearance-save"]')
  expect(button.exists()).toBe(true)
  await button.trigger('click')
  await flushPromises()
  const calls = saveMock.mock.calls
  return calls[calls.length - 1]![0] as Record<string, unknown>
}

const themeCard = (name: string, title: string) => ({
  name,
  title,
  version: null,
  description: null,
  author: null,
  tags: [],
  colors: null,
  screenshot_url: null,
})

describe('appearance page', () => {
  beforeEach(() => {
    routeState.query = {}
    routerPush.mockClear()
    routerReplace.mockClear()
    setActivePinia(createPinia())
    settingsData.value = settings()
    saveMock.mockReset().mockResolvedValue({ ...settings() })
    notify.success.mockClear()
    notify.error.mockClear()
    fetchRenderThemesMock.mockReset().mockResolvedValue({
      themes: ['default', 'corporate'],
      active: 'default',
      cards: [themeCard('default', 'Default'), themeCard('corporate', 'corporate')],
    })
  })

  it('shows the appearance cards and nothing of how the site behaves', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    for (const card of ['theme-card', 'theme-colors-card', 'theme-design-card', 'logos-card']) {
      expect(wrapper.find(`[data-test="${card}"]`).exists(), card).toBe(true)
    }
    expect(wrapper.find('[data-test="search-enabled"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Content delivery')
  })

  it('saves its own keys and no others', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    expect(await save(wrapper)).toEqual(APPEARANCE)
    expect(notify.success).toHaveBeenCalled()
  })

  it('picking a logo is saved; the current one is shown', async () => {
    settingsData.value = { ...settings(), site_logo: 'blob00000007' }
    const wrapper = mount(AppearancePage)
    await flushPromises()
    expect(wrapper.find('[data-test="site-logo-picker"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="stub-logo-pick"]').text()).toBe('blob00000007')
    await wrapper.find('[data-test="stub-logo-pick"]').trigger('click')
    expect(await save(wrapper)).toMatchObject({ site_logo: 'blob00000042' })
  })

  it('removing the logo saves it as unset, not as unchanged', async () => {
    // A missing key reads as "unchanged" to the settings save, so the picker must hand back ''.
    settingsData.value = { ...settings(), site_logo: 'blob00000007' }
    const wrapper = mount(AppearancePage)
    await flushPromises()
    await wrapper
      .get('[data-test="site-logo-picker"] [data-test="stub-logo-clear"]')
      .trigger('click')
    expect(await save(wrapper)).toMatchObject({ site_logo: '' })
  })

  it('saved colours and design settings hydrate and are sent back as they are', async () => {
    const stored = {
      theme_accent: 'emerald',
      theme_neutral: 'zinc',
      theme_radius: 'sharp',
      theme_font: 'editorial',
      theme_background: 'tinted',
      theme_color_mode: 'dark',
    }
    settingsData.value = { ...settings(), ...stored }
    const wrapper = mount(AppearancePage)
    await flushPromises()
    for (const field of [
      'theme-accent',
      'theme-neutral',
      'theme-radius',
      'theme-font',
      'theme-background',
      'theme-color-mode',
    ]) {
      expect(wrapper.find(`[data-test="${field}"]`).exists(), field).toBe(true)
    }
    expect(await save(wrapper)).toEqual({ ...APPEARANCE, ...stored })
  })

  it('the Theme card is a gallery of the themes; a failed fetch hides it without an error', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    // The saved theme is the chosen one and is marked live.
    const live = wrapper.find('[data-test="theme-option-default"]')
    expect(live.attributes('aria-checked')).toBe('true')
    expect(live.find('[data-test="theme-live"]').exists()).toBe(true)

    // Choosing another is only a choice until Save, which sends it with the rest of the form.
    await wrapper.find('[data-test="theme-option-corporate"]').trigger('click')
    expect(wrapper.find('[data-test="theme-pending"]').exists()).toBe(true)
    expect(saveMock).not.toHaveBeenCalled()
    expect(await save(wrapper)).toMatchObject({ theme: 'corporate' })

    fetchRenderThemesMock.mockRejectedValue(new Error('403'))
    const hidden = mount(AppearancePage)
    await flushPromises()
    expect(hidden.find('[data-test="theme-card"]').exists()).toBe(false)
    expect(notify.error).not.toHaveBeenCalled()
  })

  it('a themes response with no list hides the Theme card; the page still renders', async () => {
    // Not a failed request: a body that lacks the list. It once left the whole page on its
    // loading skeletons, because the template read the length of something that was not there.
    // The failure was a throw DURING a re-render, which Vue reports and survives with the old
    // DOM — so the DOM alone cannot show it. Any render error fails this test.
    const renderErrors: unknown[] = []
    fetchRenderThemesMock.mockResolvedValue({})
    const wrapper = mount(AppearancePage, {
      global: { config: { errorHandler: (error) => renderErrors.push(error) } },
    })
    await flushPromises()
    expect(renderErrors).toEqual([])
    expect(wrapper.find('[data-test="theme-card"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="theme-colors-card"]').exists()).toBe(true)
  })

  it('renders dark-logo and favicon fields; the favicon preview only when set', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    expect(wrapper.find('[data-test="site-logo-dark-picker"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="site-favicon-picker"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="favicon-preview"]').exists()).toBe(false)

    settingsData.value = { ...settings(), site_favicon: 'favic0000001' }
    await flushPromises()
    const preview = wrapper.find('[data-test="favicon-preview"]')
    expect(preview.exists()).toBe(true)
    const imgs = preview.findAll('img')
    expect(imgs.length).toBe(2)
    expect(imgs[0]!.attributes('src')).toBe('/blobs/favic0000001')
    expect(preview.text()).toContain('Thallo')
  })

  describe('managing themes', () => {
    const manage = {
      allowed: true,
      writable: true,
      reason: null,
      max_bytes: 20971520,
      command: 'php glueful render:theme:install theme.zip',
    }
    const themes = (more: Record<string, unknown> = {}, names = ['default']) => ({
      themes: names,
      active: 'default',
      cards: names.map((name) => themeCard(name, name)),
      ...more,
    })
    const Upload = {
      name: 'ThemeUploadDialog',
      props: ['open', 'manage', 'reload', 'replaces', 'from'],
      emits: ['update:open', 'installed', 'replaced'],
      template: '<div />',
    }
    const mountPage = () =>
      mount(AppearancePage, { global: { stubs: { ThemeUploadDialog: Upload } } })

    it('shows nothing of it to who may not, nor when the server says nothing of it', async () => {
      for (const answer of [
        themes(),
        themes({ manage: { allowed: false } }),
        themes({ manage: { allowed: false, download: false } }),
      ]) {
        fetchRenderThemesMock.mockResolvedValue(answer)
        const w = mountPage()
        await flushPromises()
        expect(w.find('[data-test="theme-option-default"]').exists()).toBe(true)
        expect(w.find('[data-test="theme-upload"]').exists()).toBe(false)
        expect(w.find('[data-test="theme-menu-default"]').exists()).toBe(false)
      }
    })

    it('whoever may only download has the menus and no Upload', async () => {
      fetchRenderThemesMock.mockResolvedValue(
        themes({ manage: { allowed: false, download: true } }),
      )
      const w = mountPage()
      await flushPromises()
      expect(w.find('[data-test="theme-menu-default"]').exists()).toBe(true)
      expect(w.find('[data-test="theme-upload"]').exists()).toBe(false)
      expect(w.findComponent({ name: 'ThemeUploadDialog' }).exists()).toBe(false)
    })

    it('a folder that cannot be written to turns Upload off, with the reason and the command', async () => {
      const reason = 'The site cannot write to the folder "themes" on the server.'
      fetchRenderThemesMock.mockResolvedValue(
        themes({ manage: { ...manage, writable: false, reason } }),
      )
      const w = mountPage()
      await flushPromises()
      const button = w.find('[data-test="theme-upload"]')
      expect(button.attributes('disabled')).toBeDefined()
      const why = w.find(`#${button.attributes('aria-describedby')}`)
      expect(why.text()).toContain(reason)
      expect(why.text()).toContain(manage.command)
      expect(w.find('[aria-label="Copy the command"]').exists()).toBe(true)
      // A theme can be downloaded all the same.
      expect(w.find('[data-test="theme-menu-default"]').exists()).toBe(true)
    })

    it('an installed theme is there to be chosen, and only Save makes it live', async () => {
      told.mockClear()
      fetchRenderThemesMock.mockResolvedValue(themes({ manage }))
      const w = mountPage()
      await flushPromises()
      await w.find('[data-test="theme-upload"]').trigger('click')
      const dialog = w.findComponent({ name: 'ThemeUploadDialog' })
      expect(dialog.props('open')).toBe(true)

      fetchRenderThemesMock.mockResolvedValue(themes({ manage }, ['default', 'aurora']))
      dialog.vm.$emit('installed', { name: 'aurora', title: 'Aurora', live: false })
      await flushPromises()
      const card = w.find('[data-test="theme-option-aurora"]')
      expect(card.attributes('aria-checked')).toBe('false')
      expect(String(notify.success.mock.calls[0])).toContain('Aurora')
      expect(String(notify.success.mock.calls[0])).toContain('Save')
      // The lists of themes in other tabs; no stage, which shows what it showed.
      expect(told.mock.calls).toEqual([['themes']])
      await card.trigger('click')
      expect(await save(w)).toMatchObject({ theme: 'aurora' })
    })

    it('what is still on the page stays when the list cannot be read again', async () => {
      fetchRenderThemesMock.mockResolvedValue(themes({ manage }))
      const w = mountPage()
      await flushPromises()
      fetchRenderThemesMock.mockRejectedValue(new Error('offline'))
      w.findComponent({ name: 'ThemeUploadDialog' }).vm.$emit('installed', {
        name: 'aurora',
        title: 'Aurora',
        live: false,
      })
      await flushPromises()
      expect(w.find('[data-test="theme-option-default"]').exists()).toBe(true)
      expect(String(notify.success.mock.calls[0])).toContain('Reload')
    })

    it('one that went live at once is said to be, and open stages hear of it', async () => {
      fetchRenderThemesMock.mockResolvedValue(themes({ manage }))
      const w = mountPage()
      await flushPromises()
      told.mockClear()
      w.findComponent({ name: 'ThemeUploadDialog' }).vm.$emit('installed', {
        name: 'aurora',
        title: 'Aurora',
        live: true,
      })
      await flushPromises()
      expect(String(notify.success.mock.calls[0])).toContain('live')
      expect(told).toHaveBeenCalledWith('appearance')
    })

    describe('replacing, restoring and deleting one', () => {
      const Action = {
        name: 'ThemeActionDialog',
        props: ['open', 'card', 'action', 'from', 'reload'],
        emits: ['update:open', 'done'],
        template: '<div />',
      }
      const Preview = { name: 'AppearancePreview', template: '<div />' }
      const aurora = { ...themeCard('aurora', 'Aurora'), has_previous: true }
      const answer = (cards = [themeCard('default', 'Default'), aurora]) => ({
        ...themes(
          { manage },
          cards.map((card) => card.name),
        ),
        cards,
      })
      const opened = async () => {
        fetchRenderThemesMock.mockResolvedValue(answer())
        const w = mount(AppearancePage, {
          global: {
            stubs: {
              ThemeUploadDialog: Upload,
              ThemeActionDialog: Action,
              AppearancePreview: Preview,
            },
          },
        })
        await flushPromises()
        told.mockClear()
        return w
      }
      type Page = Awaited<ReturnType<typeof opened>>
      const choose = async (w: Page, action: string, from = document.createElement('button')) => {
        w.findComponent({ name: 'ThemeGallery' }).vm.$emit('change', action, aurora, from)
        await flushPromises()
        return from
      }
      const replacing = (w: Page) => w.findAllComponents({ name: 'ThemeUploadDialog' })[1]!
      const acting = (w: Page) => w.findComponent({ name: 'ThemeActionDialog' })

      it('opens the dialog of that action for that card, with the button it came from', async () => {
        const w = await opened()
        expect(w.findComponent({ name: 'ThemeGallery' }).props('changeable')).toBe(true)
        const button = await choose(w, 'replace')
        expect(replacing(w).props()).toMatchObject({ open: true, replaces: aurora, from: button })
        for (const action of ['restore', 'delete']) {
          const from = await choose(w, action)
          expect(acting(w).props()).toMatchObject({ open: true, action, card: aurora, from })
        }
      })

      it('reads the gallery and what hangs on the theme again, and keeps what is being edited', async () => {
        const { useQueryCache } = await import('@pinia/colada')
        const { qk } = await import('@/queries/keys')
        const w = await opened()
        const invalidate = vi.spyOn(useQueryCache(), 'invalidateQueries')
        const page = w.vm as unknown as { form: Record<string, string> }
        page.form.theme_radius = 'sharp'
        page.form.theme = 'aurora' // chosen, not saved
        await flushPromises()
        const preview = w.findComponent(Preview).vm
        await choose(w, 'replace')
        fetchRenderThemesMock.mockClear()
        replacing(w).vm.$emit('replaced', { live: true })
        await flushPromises()
        expect(fetchRenderThemesMock).toHaveBeenCalledTimes(1)
        const keys = invalidate.mock.calls.map(([filter]) => filter!.key)
        expect(keys).toEqual(
          expect.arrayContaining([['settings', 'general'], qk.styleSchema(), qk.blockTypes()]),
        )
        expect(told.mock.calls).toEqual([['themes'], ['appearance']])
        expect(w.findComponent(Preview).vm).not.toBe(preview) // it shows the new version
        // The settings are read again and say what is stored: the edits stay.
        settingsData.value = { ...settings() }
        await flushPromises()
        expect(page.form).toMatchObject({ theme_radius: 'sharp', theme: 'aurora' })
        expect(String(notify.success.mock.calls[0])).toContain('Aurora was replaced')
        expect(String(notify.success.mock.calls[0])).toContain('next page view')
      })

      it('a dialog opened before the list was read again speaks of the version of now', async () => {
        const w = await opened()
        await choose(w, 'replace')
        let arrive = (_: unknown) => {}
        fetchRenderThemesMock.mockReturnValue(new Promise((resolve) => (arrive = resolve)))
        replacing(w).vm.$emit('replaced', { live: true })
        await choose(w, 'restore') // its card is the one from before the replacement
        const now = { ...aurora, version: '3.0.0', revision: 'three' }
        arrive({ ...answer(), cards: [themeCard('default', 'Default'), now] })
        await flushPromises()
        expect(acting(w).props('card')).toMatchObject({ version: '3.0.0' })
        // One that is gone keeps its name for the dialog that says so.
        fetchRenderThemesMock.mockResolvedValue(answer([themeCard('default', 'Default')]))
        await (acting(w).props('reload') as () => Promise<unknown>)()
        await flushPromises()
        expect(acting(w).props('card')).toMatchObject({ name: 'aurora', title: 'Aurora' })
      })

      it('where it is live nowhere, open stages are left alone', async () => {
        const w = await opened()
        await choose(w, 'restore')
        acting(w).vm.$emit('done', { live: false, left: null })
        await flushPromises()
        expect(told.mock.calls).toEqual([['themes']])
        expect(String(notify.success.mock.calls[0])).toContain('previous version of Aurora is back')
      })

      it('a deleted theme that was only chosen goes back to the live one; other edits stay', async () => {
        const w = await opened()
        const page = w.vm as unknown as { form: Record<string, string> }
        page.form.theme_radius = 'sharp'
        page.form.theme = 'aurora'
        await choose(w, 'delete')
        fetchRenderThemesMock.mockResolvedValue(answer([themeCard('default', 'Default')]))
        acting(w).vm.$emit('done', { live: false, left: null })
        await flushPromises()
        expect(w.find('[data-test="theme-option-aurora"]').exists()).toBe(false)
        expect(page.form).toMatchObject({ theme_radius: 'sharp', theme: 'default' })
        expect(acting(w).exists()).toBe(true) // it closes by itself
        expect(String(notify.success.mock.calls[0])).toContain('Aurora is deleted')
      })

      it('a deleted card takes no focus with it, however late the list is', async () => {
        fetchRenderThemesMock.mockResolvedValue(answer())
        const w = mount(AppearancePage, {
          attachTo: document.body,
          global: { stubs: { ThemeActionDialog: Action, AppearancePreview: Preview } },
        })
        await flushPromises()
        await choose(w as unknown as Page, 'delete')
        const menu = w.find<HTMLElement>('[data-test="theme-menu-aurora"]').element
        menu.focus() // as the dialog gave it back
        fetchRenderThemesMock.mockResolvedValue(answer([themeCard('default', 'Default')]))
        acting(w as unknown as Page).vm.$emit('done', { live: false, left: null })
        await flushPromises()
        expect(menu.isConnected).toBe(false)
        expect(document.activeElement).toBe(w.find('[data-test="theme-option-default"]').element)
        w.unmount()
      })

      it('gives every dialog the button that gets the focus back', async () => {
        const w = await opened()
        const replaced = await choose(w, 'replace')
        expect(replacing(w).props('from')).toBe(replaced)
        const deleted = await choose(w, 'delete')
        expect(acting(w).props('from')).toBe(deleted)
      })

      it('a deleted theme goes from the gallery when the list cannot be read', async () => {
        const w = await opened()
        await choose(w, 'delete')
        fetchRenderThemesMock.mockRejectedValue(new Error('offline'))
        acting(w).vm.$emit('done', { live: false, left: null })
        await flushPromises()
        expect(w.find('[data-test="theme-option-aurora"]').exists()).toBe(false)
        expect(w.find('[data-test="theme-option-default"]').exists()).toBe(true)
      })

      it('where nobody knows whether it was made, the other tabs read again, list or no list', async () => {
        for (const read of [
          () => Promise.resolve(answer()),
          () => Promise.reject(new Error('off')),
        ]) {
          const w = await opened()
          fetchRenderThemesMock.mockImplementation(read)
          const dialogs = [w.findComponent({ name: 'ThemeUploadDialog' })]
          await choose(w, 'restore')
          dialogs.push(acting(w))
          for (const dialog of dialogs) {
            told.mockClear()
            await (dialog.props('reload') as () => Promise<unknown>)().catch(() => undefined)
            expect(told.mock.calls).toEqual([['themes'], ['appearance']])
          }
          w.unmount()
        }
      })

      it('the preview of a chosen theme shows its new files, though it is not live', async () => {
        const w = await opened()
        ;(w.vm as unknown as { form: Record<string, string> }).form.theme = 'aurora'
        await flushPromises()
        const preview = w.findComponent(Preview).vm
        await choose(w, 'replace')
        replacing(w).vm.$emit('replaced', { live: false })
        await flushPromises()
        expect(w.findComponent(Preview).vm).not.toBe(preview)
        // Of a theme that it does not show, it stays as it is.
        const now = w.findComponent(Preview).vm
        ;(w.vm as unknown as { form: Record<string, string> }).form.theme = 'default'
        await choose(w, 'replace')
        replacing(w).vm.$emit('replaced', { live: false })
        await flushPromises()
        expect(w.findComponent(Preview).vm).toBe(now)
      })

      it('what a Delete left behind is said in its dialog, not in a toast', async () => {
        const w = await opened()
        await choose(w, 'delete')
        acting(w).vm.$emit('done', { live: false, left: 'Some of its files are still there.' })
        await flushPromises()
        expect(notify.success).not.toHaveBeenCalled()
      })

      it('a change made in another tab has the gallery read again', async () => {
        heard.listeners = []
        await opened()
        fetchRenderThemesMock.mockClear()
        heard.listeners.forEach((listener) => listener({ kind: 'fonts' }))
        expect(fetchRenderThemesMock).not.toHaveBeenCalled()
        heard.listeners.forEach((listener) => listener({ kind: 'themes' }))
        expect(fetchRenderThemesMock).toHaveBeenCalledTimes(1)
      })
    })

    it('a refused theme says why under the gallery, all of it, until the next save', async () => {
      const files = Array.from({ length: 20 }, (_, i) => `partials/<b>${i}</b>.twig: is missing`)
      const why = `The theme "corporate" does not work with changes saved for it: ${files.join('; ')}.`
      const { ApiError } = await import('@/api/errors')
      saveMock.mockRejectedValueOnce(new ApiError(why, 422, { theme: why }, null))
      const w = mount(AppearancePage)
      await flushPromises()
      await w.find('[data-test="theme-option-corporate"]').trigger('click')
      await save(w)
      const error = w.find('[data-test="theme-error"]')
      expect(error.attributes('role')).toBe('alert')
      expect(error.text()).toBe(why)
      expect(notify.error).toHaveBeenCalled()
      // Choosing another does not take it away: it is about what was sent.
      await w.find('[data-test="theme-option-default"]').trigger('click')
      expect(w.find('[data-test="theme-error"]').exists()).toBe(true)
      await save(w)
      expect(w.find('[data-test="theme-error"]').exists()).toBe(false)
    })
  })

  describe('the live preview', () => {
    const withHomepage = () => ({
      ...settings(),
      homepage_entry: 'homeentry001',
      default_locale: 'fr',
      theme_accent: 'emerald',
    })
    const mintedWith = (n: number) =>
      postMock.mock.calls[n]![1] as { body: Record<string, unknown> }

    beforeEach(() => {
      routeState.query = {}

      routerPush.mockClear()

      routerReplace.mockClear()
      vi.useFakeTimers()
      let minted = 0
      postMock.mockReset().mockImplementation(() => {
        minted += 1
        return Promise.resolve({ data: { data: { theme_url: `/_preview/tok${minted}` } } })
      })
    })
    afterEach(() => {
      vi.useRealTimers()
    })

    it('frames the homepage with every PENDING look setting, in the site’s default locale — nothing saved', async () => {
      settingsData.value = withHomepage()
      const wrapper = mount(AppearancePage)
      await flushPromises()
      await vi.runAllTimersAsync()
      await flushPromises()

      expect(postMock).toHaveBeenCalledTimes(1)
      expect(postMock.mock.calls[0]![0]).toBe('/entries/{uuid}/preview/{locale}')
      expect(postMock.mock.calls[0]![1]).toMatchObject({
        params: { path: { uuid: 'homeentry001', locale: 'fr' } },
      })
      // No `theme`: the live theme is unchanged, so this is an ordinary preview, served from the
      // site's usual asset URLs — naming a theme makes it a THEMED session with its own.
      expect(mintedWith(0).body).toEqual({
        accent: 'emerald',
        neutral: 'slate',
        radius: 'round',
        font: 'sans',
        background: 'plain',
      })
      expect(wrapper.find('[data-test="appearance-preview-frame"]').attributes('src')).toBe(
        '/_preview/tok1',
      )
      expect(saveMock).not.toHaveBeenCalled()
    })

    it('a change re-mints, once the choosing has settled, and the frame follows', async () => {
      settingsData.value = withHomepage()
      const wrapper = mount(AppearancePage)
      await flushPromises()
      await vi.runAllTimersAsync()
      await flushPromises()

      const page = wrapper.vm as unknown as { form: Record<string, string> }
      page.form.theme_font = 'editorial'
      page.form.theme_radius = 'sharp'
      await flushPromises()
      expect(postMock).toHaveBeenCalledTimes(1) // debounced: two quick choices, no request yet
      await vi.runAllTimersAsync()
      await flushPromises()

      expect(postMock).toHaveBeenCalledTimes(2)
      expect(mintedWith(1).body).toMatchObject({ font: 'editorial', radius: 'sharp' })
      expect(wrapper.find('[data-test="appearance-preview-frame"]').attributes('src')).toBe(
        '/_preview/tok2',
      )
      // A logo is a saved setting, not a previewed one: choosing one asks for nothing.
      await wrapper.find('[data-test="stub-logo-pick"]').trigger('click')
      await vi.runAllTimersAsync()
      await flushPromises()
      expect(postMock).toHaveBeenCalledTimes(2)
    })

    it('previews a brand colour and Custom’s font families before they are saved', async () => {
      settingsData.value = { ...withHomepage(), theme_font_headings_family: 'Hd3dE5fG7hJ9' }
      const wrapper = mount(AppearancePage)
      await flushPromises()
      await vi.runAllTimersAsync()
      await flushPromises()
      // A saved family rides along only with the pairing that uses it.
      expect(mintedWith(0).body).not.toHaveProperty('font_headings_family')
      expect(wrapper.find('[data-test="custom-fonts"]').exists()).toBe(false)

      const page = wrapper.vm as unknown as { form: Record<string, string> }
      page.form.theme_accent = '#0a7c66'
      page.form.theme_font = 'custom'
      page.form.theme_font_text_family = 'Tx3dE5fG7hJ9'
      page.form.theme_font_headings_family = '' // the saved headings family, taken off
      await flushPromises()
      await vi.runAllTimersAsync()
      await flushPromises()

      expect(wrapper.find('[data-test="custom-fonts"]').exists()).toBe(true)
      expect(mintedWith(1).body).toMatchObject({
        accent: '#0a7c66',
        font: 'custom',
        font_text_family: 'Tx3dE5fG7hJ9',
        font_headings_family: 'none', // '' would mean "as saved" to the preview
      })
      expect(saveMock).not.toHaveBeenCalled()
      expect(await save(wrapper)).toMatchObject({
        theme_accent: '#0a7c66',
        theme_font: 'custom',
        theme_font_text_family: 'Tx3dE5fG7hJ9',
        theme_font_headings_family: '',
      })
    })

    it('names the theme only once another one is chosen — and drops it again when the choice goes back', async () => {
      settingsData.value = withHomepage()
      const wrapper = mount(AppearancePage)
      await flushPromises()
      await vi.runAllTimersAsync()
      await flushPromises()
      const page = wrapper.vm as unknown as { form: Record<string, string> }

      page.form.theme = 'corporate'
      await flushPromises()
      await vi.runAllTimersAsync()
      await flushPromises()
      expect(mintedWith(1).body).toMatchObject({ theme: 'corporate' })

      page.form.theme = 'default'
      await flushPromises()
      await vi.runAllTimersAsync()
      await flushPromises()
      expect(mintedWith(2).body).not.toHaveProperty('theme')
    })

    it('opens what it shows in a new tab', async () => {
      const open = vi.spyOn(window, 'open').mockReturnValue(null)
      settingsData.value = withHomepage()
      const wrapper = mount(AppearancePage)
      await flushPromises()
      await vi.runAllTimersAsync()
      await flushPromises()
      await wrapper.find('[data-test="appearance-preview-open"]').trigger('click')
      expect(open).toHaveBeenCalledWith('/_preview/tok1', '_blank', 'noopener')
      open.mockRestore()
    })

    it('with no homepage there is nothing to preview through: it says where to set one, and asks for nothing', async () => {
      const wrapper = mount(AppearancePage)
      await flushPromises()
      await vi.runAllTimersAsync()
      await flushPromises()
      expect(postMock).not.toHaveBeenCalled()
      expect(wrapper.find('[data-test="appearance-preview-frame"]').exists()).toBe(false)
      expect(wrapper.find('[data-test="appearance-preview-empty"]').text()).toContain('General')
    })

    it('a failed preview keeps the last good frame, says so in the pane, and does not toast', async () => {
      settingsData.value = withHomepage()
      const wrapper = mount(AppearancePage)
      await flushPromises()
      await vi.runAllTimersAsync()
      await flushPromises()

      postMock.mockRejectedValueOnce(new Error('boom'))
      ;(wrapper.vm as unknown as { form: Record<string, string> }).form.theme_accent = 'rose'
      await flushPromises()
      await vi.runAllTimersAsync()
      await flushPromises()
      expect(wrapper.find('[data-test="appearance-preview-frame"]').attributes('src')).toBe(
        '/_preview/tok1',
      )
      expect(wrapper.find('[data-test="appearance-preview-stale"]').exists()).toBe(true)
      expect(notify.error).not.toHaveBeenCalled()
    })
  })

  it('a refetch never overwrites an unsaved edit', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    await wrapper.find('[data-test="stub-logo-pick"]').trigger('click')
    settingsData.value = { ...settings(), site_logo: 'fromserver01' }
    await flushPromises()
    expect(await save(wrapper)).toMatchObject({ site_logo: 'blob00000042' })
  })

  // Fonts (block typeface plan Task 11): the Typefaces card, and Custom's pickers from the library.
  it('shows the Typefaces card, where the Typeface control’s Restore link leads', async () => {
    settingsData.value = settings()
    const wrapper = mount(AppearancePage)
    await flushPromises()
    expect(wrapper.find('#typefaces[data-test="typefaces-card"]').exists()).toBe(true)
  })

  it('Custom picks Text and Headings from the library', async () => {
    settingsData.value = { ...settings(), theme_font: 'custom' }
    const wrapper = mount(AppearancePage)
    await flushPromises()
    await wrapper
      .find('[data-test="font-family-text"] [data-test="family-option-Ab3dE5fG7hJ9"]')
      .trigger('click')
    await wrapper
      .find('[data-test="font-family-headings"] [data-test="family-option-serif"]')
      .trigger('click')
    expect(await save(wrapper)).toMatchObject({
      theme_font_text_family: 'Ab3dE5fG7hJ9',
      theme_font_headings_family: 'serif',
    })
  })

  it('a save tells the other tabs; a failed one does not', async () => {
    settingsData.value = settings()
    told.mockReset()
    const wrapper = mount(AppearancePage)
    await flushPromises()
    saveMock.mockResolvedValueOnce({})
    await save(wrapper)
    expect(told).toHaveBeenCalledWith('appearance')
    told.mockReset()
    saveMock.mockRejectedValueOnce(new Error('nope'))
    await save(wrapper)
    expect(told).not.toHaveBeenCalled()
  })
})

const tabButton = (wrapper: ReturnType<typeof mount>, label: string) =>
  wrapper.findAll('[role="tab"]').find((t) => t.text().startsWith(label))!
async function openTab(wrapper: ReturnType<typeof mount>, label: string) {
  await tabButton(wrapper, label).trigger('mousedown', { button: 0 })
  await flushPromises()
}
/** The real UTabs panel around a tab's content: hidden with the `hidden` attribute, never unmounted. */
const tabpanel = (wrapper: ReturnType<typeof mount>, tab: string) =>
  wrapper.get(`[data-test="appearance-panel-${tab}"]`).element.closest('[role="tabpanel"]')!
const shown = (wrapper: ReturnType<typeof mount>, tab: string) =>
  !tabpanel(wrapper, tab).hasAttribute('hidden')

describe('appearance tabs', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    settingsData.value = settings()
    saveMock.mockReset().mockResolvedValue({ ...settings() })
    notify.error.mockClear()
    routeState.query = {}
    routerPush.mockClear()
    routerReplace.mockClear()
    fetchRenderThemesMock.mockReset().mockResolvedValue({
      themes: ['default'],
      active: 'default',
      cards: [themeCard('default', 'Default')],
    })
  })

  it('shows five tabs, opening on Theme with no query', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    expect(wrapper.findAll('[role="tab"]').map((t) => t.text())).toEqual([
      'Theme',
      'Colours',
      'Design',
      'Typefaces',
      'Logos & site icon',
    ])
    expect(shown(wrapper, 'theme')).toBe(true)
    expect(shown(wrapper, 'colours')).toBe(false)
  })

  it('puts each control on its own tab', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    const panel = (tab: string) => wrapper.get(`[data-test="appearance-panel-${tab}"]`)
    expect(panel('theme').find('[data-test="theme-card"]').exists()).toBe(true)
    expect(panel('colours').find('[data-test="theme-colors-card"]').exists()).toBe(true)
    expect(panel('design').find('[data-test="theme-radius"]').exists()).toBe(true)
    expect(panel('design').find('[data-test="theme-background"]').exists()).toBe(true)
    expect(panel('design').find('[data-test="theme-color-mode"]').exists()).toBe(true)
    expect(panel('design').find('[data-test="theme-font"]').exists()).toBe(false)
    expect(panel('typefaces').find('[data-test="theme-font"]').exists()).toBe(true)
    expect(panel('typefaces').find('[data-test="typefaces-card"]').exists()).toBe(true)
    expect(panel('logos').find('[data-test="logos-card"]').exists()).toBe(true)
  })

  it('opens the tab the URL names, writes the tab back, and leaves the default without a query', async () => {
    routeState.query = { tab: 'colours' }
    const wrapper = mount(AppearancePage)
    await flushPromises()
    expect(shown(wrapper, 'colours')).toBe(true)

    await openTab(wrapper, 'Logos')
    expect(routerPush).toHaveBeenLastCalledWith({ query: { tab: 'logos' } })
    expect(shown(wrapper, 'logos')).toBe(true)

    await openTab(wrapper, 'Theme')
    expect(routerPush).toHaveBeenLastCalledWith({ query: {} })
    expect(shown(wrapper, 'theme')).toBe(true)
    // A choice is a history entry; nothing was replaced.
    expect(routerReplace).not.toHaveBeenCalled()
  })

  it('wires each panel to its tab, and moves between tabs with the arrow keys', async () => {
    const wrapper = mount(AppearancePage, { attachTo: document.body })
    await flushPromises()
    const tab = tabButton(wrapper, 'Colours')
    const panel = tabpanel(wrapper, 'colours')
    expect(tab.attributes('aria-controls')).toBe(panel.id)
    expect(panel.getAttribute('aria-labelledby')).toBe(tab.attributes('id'))
    ;(tabButton(wrapper, 'Theme').element as HTMLElement).focus()
    await tabButton(wrapper, 'Theme').trigger('keydown', { key: 'ArrowRight' })
    await flushPromises()
    expect(document.activeElement).toBe(tab.element)
    wrapper.unmount()
  })

  it('keeps a hidden tab’s controls mounted', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    expect(shown(wrapper, 'logos')).toBe(false)
    expect(wrapper.find('[data-test="logos-card"]').exists()).toBe(true)
  })

  it('follows back and forward', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    // What a history step does to the route: it changes under the page without a click.
    const { useRouter } = await import('vue-router')
    void useRouter().replace({ query: { tab: 'design' } })
    await flushPromises()
    expect(shown(wrapper, 'design')).toBe(true)
  })

  it('falls back to the default for an unknown tab', async () => {
    routeState.query = { tab: 'nope' }
    const wrapper = mount(AppearancePage)
    await flushPromises()
    expect(shown(wrapper, 'theme')).toBe(true)
  })

  it('hides Theme when there are no themes, opening on Colours', async () => {
    fetchRenderThemesMock.mockReset().mockRejectedValue(new Error('no pack'))
    routeState.query = { tab: 'theme' }
    const wrapper = mount(AppearancePage)
    await flushPromises()
    expect(wrapper.findAll('[role="tab"]').map((t) => t.text())[0]).toBe('Colours')
    expect(shown(wrapper, 'colours')).toBe(true)
  })

  it('does not jump from Colours to Theme while the theme list is still loading', async () => {
    let resolve!: (v: unknown) => void
    fetchRenderThemesMock.mockReset().mockReturnValue(new Promise((r) => (resolve = r)))
    const wrapper = mount(AppearancePage)
    await flushPromises()
    expect(shown(wrapper, 'theme')).toBe(true)
    resolve({ themes: ['default'], active: 'default', cards: [themeCard('default', 'Default')] })
    await flushPromises()
    expect(shown(wrapper, 'theme')).toBe(true)
    expect(routerPush).not.toHaveBeenCalled()
    expect(routerReplace).not.toHaveBeenCalled()
  })

  it('marks the tab holding an unsaved change, and keeps the change across a tab switch', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    await openTab(wrapper, 'Logos')
    await wrapper.find('[data-test="stub-logo-pick"]').trigger('click')
    await flushPromises()
    const dot = wrapper.get('[data-test="appearance-tab-dirty-logos"]')
    // The tab's own label already names it: the dot adds only what it means.
    expect(dot.text()).toBe('unsaved changes')
    expect(wrapper.find('[data-test="appearance-tab-dirty-colours"]').exists()).toBe(false)

    await openTab(wrapper, 'Colours')
    await openTab(wrapper, 'Logos')
    expect(wrapper.find('[data-test="stub-logo-pick"]').text()).toBe('blob00000042')
    expect(wrapper.find('[data-test="appearance-tab-dirty-logos"]').exists()).toBe(true)
  })

  it('saves every tab’s changes from any tab, and clears the dots', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    await openTab(wrapper, 'Logos')
    await wrapper.find('[data-test="stub-logo-pick"]').trigger('click')
    await openTab(wrapper, 'Design')
    // The Nuxt UI select whose rendered trigger carries the test id (appearance-palette.spec's idiom).
    const radius = wrapper
      .findAllComponents({ name: 'Select' })
      .find((c) => c.find('[data-test="theme-radius"]').exists())!
    radius.vm.$emit('update:modelValue', 'sharp')
    await flushPromises()
    expect(await save(wrapper)).toMatchObject({ site_logo: 'blob00000042', theme_radius: 'sharp' })
    settingsData.value = { ...settings(), site_logo: 'blob00000042', theme_radius: 'sharp' }
    await flushPromises()
    expect(wrapper.find('[data-test^="appearance-tab-dirty-"]').exists()).toBe(false)
  })

  it('a refused save opens the first tab holding a named field and marks every such tab', async () => {
    const { ApiError } = await import('@/api/errors')
    saveMock
      .mockReset()
      .mockRejectedValue(
        new ApiError(
          'The given data was invalid.',
          422,
          { theme_brand_colors: 'too long', site_favicon: 'not an image' },
          {},
        ),
      )
    routeState.query = { tab: 'design' }
    const wrapper = mount(AppearancePage)
    await flushPromises()
    await wrapper.get('[data-test="appearance-save"]').trigger('click')
    await flushPromises()
    expect(shown(wrapper, 'colours')).toBe(true)
    expect(wrapper.get('[data-test="appearance-tab-error-colours"]').text()).toBe('has errors')
    expect(wrapper.find('[data-test="appearance-tab-error-logos"]').exists()).toBe(true)
    expect(notify.error).toHaveBeenCalled()

    // The next save starts clean.
    saveMock.mockReset().mockResolvedValue({ ...settings() })
    await wrapper.get('[data-test="appearance-save"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test^="appearance-tab-error-"]').exists()).toBe(false)
  })

  it('a failure that names no field stays on the open tab', async () => {
    saveMock.mockReset().mockRejectedValue(new Error('network'))
    routeState.query = { tab: 'design' }
    const wrapper = mount(AppearancePage)
    await flushPromises()
    await wrapper.get('[data-test="appearance-save"]').trigger('click')
    await flushPromises()
    expect(shown(wrapper, 'design')).toBe(true)
  })

  it('clears the dots as soon as a save succeeds, before the settings are read again', async () => {
    const wrapper = mount(AppearancePage)
    await flushPromises()
    await openTab(wrapper, 'Logos')
    await wrapper.find('[data-test="stub-logo-pick"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="appearance-tab-dirty-logos"]').exists()).toBe(true)
    // The save answers with what it stored; the query keeps its old value (no refetch yet).
    saveMock.mockReset().mockResolvedValue({ ...settings(), site_logo: 'blob00000042' })
    await save(wrapper)
    expect(wrapper.find('[data-test^="appearance-tab-dirty-"]').exists()).toBe(false)
  })

  it('the arrow keys move focus between tabs without opening one', async () => {
    const wrapper = mount(AppearancePage, { attachTo: document.body })
    await flushPromises()
    ;(tabButton(wrapper, 'Theme').element as HTMLElement).focus()
    await tabButton(wrapper, 'Theme').trigger('keydown', { key: 'ArrowRight' })
    await flushPromises()
    expect(document.activeElement).toBe(tabButton(wrapper, 'Colours').element)
    expect(shown(wrapper, 'theme')).toBe(true)
    expect(routerPush).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('each tab keeps its own scroll position', async () => {
    const wrapper = mount(AppearancePage, { attachTo: document.body })
    await flushPromises()
    const body = wrapper.get('[data-slot="body"]').element as HTMLElement
    body.scrollTop = 300
    await openTab(wrapper, 'Logos')
    expect(body.scrollTop).toBe(0)
    body.scrollTop = 40
    await openTab(wrapper, 'Theme')
    expect(body.scrollTop).toBe(300)
    wrapper.unmount()
  })

  it('a link to a card on a tab scrolls to it', async () => {
    const scrolled = vi.spyOn(HTMLElement.prototype, 'scrollIntoView')
    routeState.query = { tab: 'typefaces' }
    routeState.hash = '#typefaces'
    const wrapper = mount(AppearancePage, { attachTo: document.body })
    await flushPromises()
    expect(scrolled).toHaveBeenCalled()
    expect((scrolled.mock.contexts[0] as HTMLElement).id).toBe('typefaces')
    routeState.hash = ''
    scrolled.mockRestore()
    wrapper.unmount()
  })

  it('a hidden tab in the address is corrected to the default, without a history entry', async () => {
    fetchRenderThemesMock
      .mockReset()
      .mockResolvedValue({ themes: [], active: 'default', cards: [] })
    routeState.query = { tab: 'theme' }
    const wrapper = mount(AppearancePage)
    await flushPromises()
    expect(shown(wrapper, 'colours')).toBe(true)
    expect(routerReplace).toHaveBeenCalledWith({ query: {} })
    expect(routerPush).not.toHaveBeenCalled()
  })
})
