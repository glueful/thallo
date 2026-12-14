// One slice of the general settings on its own page (useSettingsForm): a value the page adopts from
// the server never counts as an edit, and a save marks the form clean only if nothing was edited
// while it was in flight.
import { describe, it, expect } from 'vitest'
import { nextTick, ref } from 'vue'
import { useSettingsForm } from '@/composables/useSettingsForm'
import type { GeneralSettings } from '@/queries/generalSettings'

const settings = (over: Partial<GeneralSettings> = {}) =>
  ({ site_logo: '', theme_radius: 'round', ...over }) as GeneralSettings

describe('useSettingsForm', () => {
  it('adopting a value is not an edit', async () => {
    const data = ref<GeneralSettings | undefined>(settings())
    const { form, dirty, adopt } = useSettingsForm(data, { site_logo: '', theme_radius: 'round' })
    await nextTick()
    adopt({ site_logo: 'blob00000001' })
    await nextTick()
    expect(form.site_logo).toBe('blob00000001')
    expect(dirty.value).toBe(false)
  })

  it('what was typed before the settings were there stays; everything else is filled', async () => {
    const data = ref<GeneralSettings | undefined>(undefined)
    const { form, dirty, payload } = useSettingsForm(data, {
      site_name: '',
      site_logo: '',
      listing_types: [],
    })
    form.site_name = 'typed'
    await nextTick()
    data.value = settings({ site_name: 'stored', site_logo: 'blob00000001', listing_types: ['a'] })
    await nextTick()
    expect(payload()).toEqual({
      site_name: 'typed',
      site_logo: 'blob00000001',
      listing_types: ['a'],
    })
    expect(dirty.value).toBe(true)
    // Later readings leave an edited form alone.
    data.value = settings({ site_logo: 'blob00000002' })
    await nextTick()
    expect(form.site_logo).toBe('blob00000001')
  })

  it('a save marks the form clean only if nothing changed since it was sent', async () => {
    const data = ref<GeneralSettings | undefined>(settings())
    const { form, dirty, payload, saved } = useSettingsForm(data, {
      site_logo: '',
      theme_radius: 'round',
    })
    await nextTick()
    form.theme_radius = 'sharp'
    await nextTick()
    const sent = payload()
    form.site_logo = 'blob00000002' // edited while the save was in flight
    await nextTick()
    saved(sent)
    expect(dirty.value).toBe(true)
    saved(payload())
    expect(dirty.value).toBe(false)
  })

  it('leaves a manual key to the page: the server→form sync never writes it', async () => {
    const data = ref<GeneralSettings | undefined>(undefined)
    const { form, dirty } = useSettingsForm(
      data,
      { site_logo: '', theme_radius: 'round' },
      { manual: ['site_logo'] },
    )
    data.value = settings({ site_logo: 'blob00000003', theme_radius: 'sharp' })
    await nextTick()
    expect(form.theme_radius).toBe('sharp')
    expect(form.site_logo).toBe('')
    expect(dirty.value).toBe(false)
  })

  it('saved() with nothing sent behaves as before', async () => {
    const data = ref<GeneralSettings | undefined>(settings())
    const { form, dirty, saved } = useSettingsForm(data, { site_logo: '', theme_radius: 'round' })
    await nextTick()
    form.theme_radius = 'sharp'
    await nextTick()
    saved()
    expect(dirty.value).toBe(false)
  })

  it('a value adopted while a save is in flight does not keep the form dirty', async () => {
    const data = ref<GeneralSettings | undefined>(settings())
    const { form, dirty, payload, saved, adopt } = useSettingsForm(
      data,
      { site_logo: '', theme_radius: 'round' },
      { manual: ['site_logo'] },
    )
    await nextTick()
    form.theme_radius = 'sharp'
    await nextTick()
    const sent = payload()
    adopt({ site_logo: 'blob00000004' }) // a refetch the page took while the save was in flight
    await nextTick()
    saved(sent)
    expect(dirty.value).toBe(false)
    // …but an edit on top of an adopted value still counts
    adopt({ site_logo: 'blob00000005' })
    await nextTick()
    const again = payload()
    form.site_logo = 'blob00000006'
    await nextTick()
    saved(again)
    expect(dirty.value).toBe(true)
  })
})
