import { afterEach, describe, it, expect } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import ThemeGallery from '@/pages/appearance/components/ThemeGallery.vue'
import type { ThemeCard } from '@/queries/templates'

// A theme was a name in a select. It is now a card: what it looks like, what it is called, who
// made it — and choosing one is still only a choice, applied by the page's Save like every other
// field here.
const card = (name: string, more: Partial<ThemeCard> = {}): ThemeCard => ({
  name,
  title: name,
  version: null,
  description: null,
  author: null,
  tags: [],
  colors: null,
  screenshot_url: null,
  ...more,
})
const DEFAULT = card('default', {
  title: 'Default',
  version: '1.0.0',
  description: 'Thallo’s own theme.',
  author: 'Thallo',
  tags: ['general', 'light and dark'],
  screenshot_url: '/_thallo/theme-screenshot/default?v=1',
})
const AURORA = card('aurora', { colors: { background: '#0b1020', accent: '#7c3aed' } })

function mountGallery(modelValue = 'default', live = 'default', cards = [DEFAULT, AURORA]) {
  return mount(ThemeGallery, {
    props: { cards, modelValue, live },
    global: { stubs: { UBadge: { template: '<span><slot /></span>' } } },
  })
}
const theme = (w: ReturnType<typeof mountGallery>, name: string) =>
  w.find(`[data-test="theme-option-${name}"]`)

describe('ThemeGallery', () => {
  it('keeps a theme visible when its extra files are left out', () => {
    const warning = 'Blocks and starter pages were left out.'
    const w = mountGallery('default', 'default', [card('default', { parts_warning: warning })])
    expect(w.text()).toContain(warning)
  })

  it('names on the live theme’s card each block it cannot bring', () => {
    const conflict =
      'Its block “shop_tile” clashes with This site’s shop_tile block. Its field title differs.'
    const w = mountGallery('default', 'default', [card('default', { block_conflicts: [conflict] })])
    expect(w.findAll('[data-test="theme-block-conflict"]').map((e) => e.text())).toEqual([conflict])
  })

  it('shows each theme as a card: its screenshot, title, version, author and description', () => {
    const w = mountGallery()
    const def = theme(w, 'default')
    expect(def.find('img').attributes('src')).toBe('/_thallo/theme-screenshot/default?v=1')
    expect(def.text()).toContain('Default')
    expect(def.text()).toContain('1.0.0')
    expect(def.text()).toContain('Thallo')
    expect(def.text()).toContain('Thallo’s own theme.')
    expect(def.text()).toContain('general')
  })

  it('draws a thumbnail from the theme’s own colours when it ships no screenshot', () => {
    const w = mountGallery()
    const aurora = theme(w, 'aurora')
    expect(aurora.find('img').exists()).toBe(false)
    const drawn = aurora.find('[data-test="theme-thumbnail-drawn"]')
    expect(drawn.exists()).toBe(true)
    expect(drawn.attributes('style')).toContain('--thumb-bg: #0b1020')
    expect(drawn.attributes('style')).toContain('--thumb-accent: #7c3aed')
  })

  it('falls back to the drawn thumbnail when the screenshot does not load', async () => {
    const w = mountGallery()
    await theme(w, 'default').find('img').trigger('error')
    expect(theme(w, 'default').find('img').exists()).toBe(false)
    expect(theme(w, 'default').find('[data-test="theme-thumbnail-drawn"]').exists()).toBe(true)
  })

  it('is a radio group: one theme is chosen, and the live one is marked', () => {
    const w = mountGallery('aurora', 'default')
    expect(w.find('[role="radiogroup"]').exists()).toBe(true)
    expect(theme(w, 'default').attributes('aria-checked')).toBe('false')
    expect(theme(w, 'aurora').attributes('aria-checked')).toBe('true')
    expect(theme(w, 'default').find('[data-test="theme-live"]').exists()).toBe(true)
    expect(theme(w, 'aurora').find('[data-test="theme-live"]').exists()).toBe(false)
    // Chosen but not live yet: the card says what will make it so.
    expect(theme(w, 'aurora').find('[data-test="theme-pending"]').text()).toContain('Save')
    expect(theme(w, 'default').find('[data-test="theme-pending"]').exists()).toBe(false)
  })

  it('chooses a theme on click and with the arrow keys', async () => {
    const w = mountGallery()
    await theme(w, 'aurora').trigger('click')
    expect(w.emitted('update:modelValue')).toEqual([['aurora']])

    await theme(w, 'default').trigger('keydown', { key: 'ArrowRight' })
    expect(w.emitted('update:modelValue')![1]).toEqual(['aurora'])
    // Only the chosen card is in the tab order, as in any radio group.
    expect(theme(w, 'default').attributes('tabindex')).toBe('0')
    expect(theme(w, 'aurora').attributes('tabindex')).toBe('-1')
  })

  it('has a menu beside each card, not in it, only for who may manage themes', async () => {
    const w = mountGallery()
    expect(w.find('[data-test^="theme-menu-"]').exists()).toBe(false)
    await w.setProps({ manageable: true })
    const menu = w.find('[data-test="theme-menu-aurora"]')
    expect(menu.attributes('aria-label')).toBe('More for aurora')
    expect(menu.element.closest('[role="radio"]')).toBeNull()
    expect(menu.attributes('tabindex')).not.toBe('-1')
  })

  it('the arrow keys move between the cards with the menus there, and the focus goes along', async () => {
    const w = mount(ThemeGallery, {
      props: {
        cards: [DEFAULT, AURORA, card('third')],
        modelValue: 'default',
        live: 'default',
        manageable: true,
      },
      attachTo: document.body,
    })
    for (const [from, key, to] of [
      ['default', 'ArrowRight', 'aurora'],
      ['aurora', 'ArrowDown', 'third'],
      ['third', 'ArrowRight', 'default'],
      ['default', 'ArrowLeft', 'third'],
    ] as const) {
      await w.find(`[data-test="theme-option-${from}"]`).trigger('keydown', { key })
      expect(w.emitted('update:modelValue')!.slice(-1)[0]).toEqual([to])
      expect((document.activeElement as HTMLElement).dataset.test).toBe(`theme-option-${to}`)
    }
  })

  it('Download is in the menu', async () => {
    const w = mount(ThemeGallery, {
      props: { cards: [AURORA], modelValue: '', live: '', manageable: true },
      attachTo: document.body,
    })
    const trigger = w.find('[data-test="theme-menu-aurora"]')
    ;(trigger.element as HTMLElement).focus()
    await trigger.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    const item = [...document.querySelectorAll<HTMLElement>('[role="menuitem"]')].find((i) =>
      i.textContent!.includes('Download'),
    )!
    item.click()
    await flushPromises()
    expect(w.emitted('download')).toEqual([[AURORA, trigger.element]])
    expect(w.emitted('update:modelValue')).toBeUndefined()
  })

  describe('what can be changed, in the menu', () => {
    let last: { unmount(): void } | null = null
    afterEach(() => {
      last?.unmount()
      last = null
    })
    const items = async (card: ThemeCard, more: Record<string, unknown> = {}) => {
      last?.unmount()
      const w = mount(ThemeGallery, {
        props: {
          cards: [card],
          modelValue: '',
          live: '',
          manageable: true,
          changeable: true,
          ...more,
        },
        attachTo: document.body,
      })
      last = w
      const trigger = w.find(`[data-test="theme-menu-${card.name}"]`)
      ;(trigger.element as HTMLElement).focus()
      await trigger.trigger('keydown', { key: 'Enter' })
      await flushPromises()
      return { w, trigger, rows: [...document.querySelectorAll<HTMLElement>('[role="menuitem"]')] }
    }
    const names = (rows: HTMLElement[]) => rows.map((row) => row.textContent!.trim())

    it('Download comes first, and Restore is there only with something to go back to', async () => {
      expect(names((await items(AURORA)).rows)).toEqual(['Download…', 'Replace…', 'Delete…'])
      expect(names((await items({ ...AURORA, has_previous: true })).rows)).toEqual([
        'Download…',
        'Replace…',
        'Restore previous',
        'Delete…',
      ])
    })

    it('nothing is offered that nobody can do, or that this user may not', async () => {
      expect(names((await items({ ...DEFAULT, has_previous: true })).rows)).toEqual(['Download…'])
      expect(names((await items(AURORA, { changeable: false })).rows)).toEqual(['Download…'])
    })

    it('says which theme is to be changed, and gives the menu’s button along', async () => {
      const card = { ...AURORA, has_previous: true }
      for (const [label, action] of [
        ['Replace', 'replace'],
        ['Restore', 'restore'],
        ['Delete', 'delete'],
      ] as const) {
        const { w, trigger, rows } = await items(card)
        rows.find((row) => row.textContent!.includes(label))!.click()
        await flushPromises()
        expect(w.emitted('change')).toEqual([[action, card, trigger.element]])
      }
    })

    it('where the server cannot write, only Download works', async () => {
      const { rows } = await items(AURORA, { writable: false })
      expect(rows.map((row) => row.hasAttribute('data-disabled'))).toEqual([false, true, true])
    })
  })

  it('says of a hand-copied folder that it is kept and not used', async () => {
    const w = mountGallery('default', 'default', [
      DEFAULT,
      { ...AURORA, hidden_folder: 'themes/aurora/' },
    ])
    expect(theme(w, 'aurora').text()).toContain(
      'Your own copy in themes/aurora/ is kept, but not used.',
    )
    expect(theme(w, 'default').text()).not.toContain('Your own copy')
  })

  it('a replaced theme gets its own chance to show a screenshot', async () => {
    const w = mountGallery()
    await theme(w, 'default').find('img').trigger('error')
    await w.setProps({ cards: [{ ...DEFAULT, screenshot_url: '/shot?v=2' }, AURORA] })
    expect(theme(w, 'default').find('img').attributes('src')).toBe('/shot?v=2')
  })
})
