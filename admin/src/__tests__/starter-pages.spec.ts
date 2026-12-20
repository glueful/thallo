import { describe, it, expect, vi, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, ref } from 'vue'
import { ApiError } from '@/api/errors'
import type { BlockType } from '@/queries/blockTypes'
import type { FieldDef } from '@/fields/types'
import type { FieldEditorExposed, RevisionPair, StageHost } from '@/editor/stage/types'

// Choosing a theme's starter page (theme blocks and pages plan, Task 18): the editor asks the server
// for the page, gives every block a fresh id, inserts it as one undo step, and lists what is left to
// fill in — each row taking the author to its block and field, wherever the block was moved since.

const starter = vi.hoisted(() => ({ insert: vi.fn() }))
vi.mock('@/queries/patterns', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/queries/patterns')>()),
  insertStarterPage: starter.insert,
}))

const blockTypes = ref<BlockType[]>([])
vi.mock('@/queries/blockTypes', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/queries/blockTypes')>()),
  useBlockTypes: () => ({ data: blockTypes }),
}))
vi.mock('@/queries/styleSchema', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/queries/styleSchema')>()),
  useStyleSchema: () => ({ data: ref(null) }),
}))
vi.mock('@/queries/styleClasses', () => ({
  useStyleClasses: () => ({ data: ref({ generation: 0, classes: [] }), refetch: vi.fn() }),
  useStyleClassMutations: () => ({
    create: { mutateAsync: vi.fn(), isLoading: ref(false) },
    deleteUnreferenced: { mutateAsync: vi.fn(), isLoading: ref(false) },
  }),
}))
vi.mock('@/queries/blockFactory', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/queries/blockFactory')>()),
  useBlockFactory: () => ({ make: vi.fn(), instance: vi.fn() }),
}))
const notify = vi.hoisted(() => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }))
vi.mock('@/composables/useNotify', () => ({ useNotify: () => notify }))

const callbacks = vi.hoisted(() => ({}) as Record<string, (...args: never[]) => void>)
const bridge = vi.hoisted(() => {
  const noop = () => {}
  return new Proxy(
    {
      editFlush: async () => undefined,
      stageRefresh: async () => ({ mode: 'patched', epoch: null, revision: null }),
      stageFragments: async () => ({ mode: 'patched', epoch: null, revision: null }),
    } as Record<string, unknown>,
    {
      get: (target, key: string) =>
        target[key] ??
        (key.startsWith('on') ? (cb: (...args: never[]) => void) => (callbacks[key] = cb) : noop),
    },
  )
})
vi.mock('@/composables/useCanvasBridge', () => ({ useCanvasBridge: () => bridge }))

import { mount as mountComponent } from '@vue/test-utils'
import { useStageEditor, type StageEditor } from '@/editor/stage/useStageEditor'
import type { Pattern, PatternBlock, StarterPage } from '@/queries/patterns'
import { blockAtValidationPath } from '@/editor/validationPath'
import {
  isDone,
  ownFieldRow,
  placeholderTargets,
  typingTarget,
} from '@/editor/starter/placeholders'
import PlaceholderList from '@/editor/PlaceholderList.vue'

const SCHEMA: FieldDef[] = [{ name: 'body', type: 'blocks', label: 'Body' } as FieldDef]
const TREE = { body: [{ id: 'blockaaa0001', type: 'card', data: { title: 'A' }, settings: {} }] }
const PAIR: RevisionPair = { epoch: 'e1', revision: 4 }

let revision = 10
function fakeHost(): StageHost {
  return {
    schema: ref(SCHEMA),
    initial: ref<Record<string, unknown> | null>(null),
    mint: vi.fn<StageHost['mint']>(async () => ({
      token: 't1',
      themeUrl: 'https://site.test/_preview/t1',
      accepted: PAIR,
    })),
    apply: vi.fn<StageHost['apply']>(async () => ({
      epoch: 'e1',
      revision: ++revision,
      baseline: revision - 1,
      style_generation: 0,
      applied_at: '2026-12-18T00:00:00Z',
      fragments: null,
    })),
    reconcileOnOpen: false,
    renew: vi.fn<StageHost['renew']>(),
    appearanceFingerprint: vi.fn<StageHost['appearanceFingerprint']>(async () => 'fp'),
    patterns: () => [PAGE],
  } as unknown as StageHost
}

const type = (slug: string, schema: unknown[]) =>
  ({
    uuid: slug,
    slug,
    label: slug === 'card' ? 'Card' : 'Container',
    icon: null,
    category: 'Content',
    active: true,
    schema,
    style_capabilities: [],
    style_targets: null,
  }) as unknown as BlockType
const CARD = type('card', [
  { name: 'title', type: 'string', required: true },
  { name: 'link', type: 'string' },
])
const CONTAINER = type('container', [{ name: 'content', type: 'blocks' }])

/** The page as the server answers it: a container holding two cards, then a card, no ids. */
const BLOCKS: PatternBlock[] = [
  {
    type: 'container',
    data: {
      content: [
        { type: 'card', data: { title: 'One', link: '#' }, settings: {} },
        { type: 'card', data: { title: '', link: '' }, settings: {} },
      ],
    },
    settings: {},
  },
  { type: 'card', data: { title: 'Three', link: '' }, settings: {} },
]
const PLACEHOLDERS = [
  { at: [0, 'data', 'content', 0, 'data', 'link'], kind: 'link', label: 'Where the first goes' },
  { at: [0, 'data', 'content', 1, 'data', 'title'], kind: 'reference', label: 'Its name' },
  // A picture left out: the path points at nothing, and is not listed.
  { at: [5, 'data', 'image'], kind: 'image', label: 'Gone' },
]
const PAGE: Pattern = {
  slug: 'theme:shop:home',
  kind: 'page',
  label: 'Home',
  category: 'Pages',
  description: '',
  blocks: structuredClone(BLOCKS),
  insert: true,
  placeholders: PLACEHOLDERS,
  preview: null,
}
const answer = (over: Partial<StarterPage> = {}): StarterPage => ({
  blocks: structuredClone(BLOCKS),
  placeholders: structuredClone(PLACEHOLDERS),
  without_pictures: false,
  ...over,
})

async function ready(): Promise<{ editor: StageEditor; unmount: () => void }> {
  blockTypes.value = [CARD, CONTAINER]
  let editor!: StageEditor
  const host = fakeHost()
  const wrapper = mount(
    defineComponent({
      setup() {
        editor = useStageEditor(host, {
          iframe: ref(null),
          fieldEditor: ref<FieldEditorExposed | null>(null),
          stage: ref(null),
        })
        return () => null
      },
    }),
  )
  host.initial.value = structuredClone(TREE)
  await flushPromises()
  editor.fields.value = {
    body: [{ id: 'blockaaa0001', type: 'card', data: { title: 'A' }, settings: {} }],
  }
  await flushPromises()
  return { editor, unmount: () => wrapper.unmount() }
}

const body = (editor: StageEditor) =>
  editor.fields.value.body as { id: string; type: string; data: Record<string, unknown> }[]
function ids(value: unknown, into: string[] = []): string[] {
  if (Array.isArray(value)) value.forEach((v) => ids(v, into))
  else if (value !== null && typeof value === 'object') {
    const record = value as Record<string, unknown>
    if (typeof record.id === 'string' && typeof record.type === 'string') into.push(record.id)
    Object.values(record).forEach((v) => ids(v, into))
  }
  return into
}

beforeEach(() => {
  setActivePinia(createPinia())
  starter.insert.mockImplementation(async () => answer())
})

describe('choosing a starter page', () => {
  it('asks the server, and every block gets a fresh id at every depth', async () => {
    const { editor, unmount } = await ready()
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    expect(starter.insert).toHaveBeenCalledWith('theme:shop:home')
    const inserted = body(editor).slice(1)
    expect(inserted.map((b) => b.type)).toEqual(['container', 'card'])
    const minted = ids(inserted)
    expect(minted).toHaveLength(4)
    expect(new Set(minted).size).toBe(4)
    unmount()
  })

  it('two inserts of one page share no id', async () => {
    const { editor, unmount } = await ready()
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    const first = ids(body(editor).slice(1))
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    const all = ids(body(editor))
    expect(all).toHaveLength(1 + 4 + 4)
    expect(new Set(all).size).toBe(all.length)
    expect(first.every((id) => all.includes(id))).toBe(true)
    unmount()
  })

  it('a failed copy inserts nothing, and says why', async () => {
    const { editor, unmount } = await ready()
    notify.error.mockClear()
    const refused = new ApiError('The picture img/a.png could not be copied.', 503, {}, null)
    starter.insert.mockRejectedValueOnce(refused)
    const before = JSON.stringify(editor.fields.value)
    const sequence = editor.currentSequence()
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    expect(JSON.stringify(editor.fields.value)).toBe(before)
    expect(editor.currentSequence()).toBe(sequence)
    expect(notify.error).toHaveBeenCalledWith(refused, 'Couldn’t insert the page')
    expect(editor.placeholders.value).toEqual([])
    unmount()
  })

  it('a page without its pictures says so', async () => {
    const { editor, unmount } = await ready()
    notify.warning.mockClear()
    starter.insert.mockResolvedValueOnce(answer({ without_pictures: true }))
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    expect(notify.warning).toHaveBeenCalledWith(
      'Inserted without its pictures',
      expect.stringContaining('may not upload'),
    )
    unmount()
  })

  it('each placeholder takes the author to its block and field, after other blocks were moved', async () => {
    const { editor, unmount } = await ready()
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    const list = editor.placeholders.value
    // The picture that was left out points at nothing, and is not listed.
    expect(list.map((p) => p.label)).toEqual(['Where the first goes', 'Its name'])
    expect(list.map((p) => p.done)).toEqual([false, false])
    const [container, third] = body(editor).slice(1)
    const cards = container!.data.content as { id: string }[]

    // The author moves blocks about: the page's own card to the top, the container last.
    editor.fields.value = { body: [third, body(editor)[0], container] }
    await flushPromises()
    editor.goToPlaceholder(list[1]!.key)
    await flushPromises()
    expect(editor.selected.value).toBe(cards[1]!.id)
    expect(editor.inspectorTab.value).toBe('block')
    expect(editor.placeholderFocus.value).toMatchObject({ block: cards[1]!.id, field: 'title' })
    editor.goToPlaceholder(list[0]!.key)
    await flushPromises()
    expect(editor.selected.value).toBe(cards[0]!.id)
    expect(editor.placeholderFocus.value).toMatchObject({ block: cards[0]!.id, field: 'link' })
    unmount()
  })

  it('a placeholder is done once its field has a value, and the list is not stored', async () => {
    const { editor, unmount } = await ready()
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    const before = JSON.stringify(editor.fields.value)
    const doc = JSON.parse(before) as { body: { data: { content: { data: object }[] } }[] }
    doc.body[1]!.data.content[0]!.data = { title: 'One', link: '/shop' }
    editor.fields.value = doc
    await flushPromises()
    expect(editor.placeholders.value.map((p) => p.done)).toEqual([true, false])
    // Nothing about the list is in the document the page saves.
    expect(JSON.stringify(editor.fields.value)).not.toContain('Where the first goes')
    editor.dismissPlaceholders()
    expect(editor.placeholders.value).toEqual([])
    unmount()
  })

  it('one undo takes the whole page out, and its placeholders with it', async () => {
    const { editor, unmount } = await ready()
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    expect(body(editor)).toHaveLength(3)
    await editor.undo()
    await flushPromises()
    expect(body(editor).map((b) => b.data.title)).toEqual(['A'])
    expect(editor.placeholders.value).toEqual([])
    unmount()
  })

  it('a page with a required placeholder cannot be published, and the refusal names the field', async () => {
    const { editor, unmount } = await ready()
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    // The server refuses the publish by the field's path, as for any required field left empty.
    const at = blockAtValidationPath(editor.fields.value, 'body.1.content.1.title')
    const cards = body(editor)[1]!.data.content as { id: string }[]
    expect(at).toEqual({ id: cards[1]!.id, type: 'card', field: 'title' })
    expect(CARD.schema).toContainEqual(expect.objectContaining({ name: 'title', required: true }))
    unmount()
  })
})

describe('choosing a starter page: what the review asked for', () => {
  it('a field is gone to once: reselecting its block later takes no focus', async () => {
    const { editor, unmount } = await ready()
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    const [link] = editor.placeholders.value
    editor.goToPlaceholder(link!.key)
    await flushPromises()
    expect(editor.placeholderFocus.value).toMatchObject({ block: link!.block, field: 'link' })
    editor.clearSelection()
    await flushPromises()
    expect(editor.placeholderFocus.value).toBeNull()
    editor.selectOne(link!.block)
    await flushPromises()
    expect(editor.placeholderFocus.value).toBeNull()
    unmount()
  })

  it('a placeholder in a block’s settings goes to the block', async () => {
    const { editor, unmount } = await ready()
    starter.insert.mockResolvedValueOnce(
      answer({
        placeholders: [{ at: [1, 'settings', 'style'], kind: 'font', label: 'Its typeface' }],
      }),
    )
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    const [font] = editor.placeholders.value
    expect(font).toMatchObject({ label: 'Its typeface', field: null })
    editor.goToPlaceholder(font!.key)
    await flushPromises()
    expect(editor.selected.value).toBe(body(editor)[2]!.id)
    expect(editor.placeholderFocus.value).toBeNull()
    unmount()
  })

  it('the card says while the page is prepared; an answer the author moved on from is said, not inserted', async () => {
    const { editor, unmount } = await ready()
    notify.warning.mockClear()
    notify.error.mockClear()
    let release!: (page: StarterPage) => void
    starter.insert.mockImplementationOnce(() => new Promise((r) => (release = r)))
    const before = JSON.stringify(editor.fields.value)
    const pending = editor.insertPage('theme:shop:home')
    await flushPromises()
    expect(editor.pageInserting.value).toBe('theme:shop:home')
    editor.selectOne('blockaaa0001') // the author clicks a block meanwhile
    release(answer())
    await pending
    await flushPromises()
    expect(editor.pageInserting.value).toBeNull()
    expect(JSON.stringify(editor.fields.value)).toBe(before)
    expect(notify.warning).toHaveBeenCalledWith('The page was not inserted', expect.any(String))

    // A failure of a request the author moved on from says nothing.
    let fail!: (e: unknown) => void
    starter.insert.mockImplementationOnce(() => new Promise((_, r) => (fail = r)))
    const failing = editor.insertPage('theme:shop:home')
    await flushPromises()
    editor.selectOne('blockaaa0001')
    fail(new ApiError('nope', 503, {}, null))
    await failing
    await flushPromises()
    expect(notify.error).not.toHaveBeenCalled()
    expect(editor.pageInserting.value).toBeNull()
    unmount()
  })

  it('a page still being prepared when another page or language opens never lands there', async () => {
    const { editor, unmount } = await ready()
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    expect(editor.placeholders.value).toHaveLength(2)
    notify.warning.mockClear()
    let release!: (page: StarterPage) => void
    starter.insert.mockImplementationOnce(() => new Promise((r) => (release = r)))
    const before = JSON.stringify(editor.fields.value)
    const pending = editor.insertPage('theme:shop:home')
    await flushPromises()
    editor.leaveDocument() // the author opens another language meanwhile
    expect(editor.placeholders.value).toHaveLength(0)
    release(answer())
    await pending
    await flushPromises()
    expect(JSON.stringify(editor.fields.value)).toBe(before)
    expect(editor.placeholders.value).toHaveLength(0)
    expect(notify.warning).toHaveBeenCalledWith(
      'The page was not inserted',
      expect.stringContaining('another page or language'),
    )
    unmount()
  })

  it('a second page adds its placeholders to the first page’s', async () => {
    const { editor, unmount } = await ready()
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    await editor.insertPage('theme:shop:home')
    await flushPromises()
    expect(editor.placeholders.value).toHaveLength(4)
    expect(new Set(editor.placeholders.value.map((p) => p.key)).size).toBe(4)
    unmount()
  })
})

describe('what counts as done', () => {
  const block = (data: Record<string, unknown>) => ({
    id: 'blockaaa0001',
    type: 'card',
    data,
    settings: {},
  })
  it('a stand-in the page came with is not done until the author changes it', () => {
    const [target] = placeholderTargets(
      [block({ link: '/sample' })],
      [{ at: [0, 'data', 'link'], kind: 'link', label: 'Where it goes' }],
    )
    expect(isDone(block({ link: '/sample' }), target!)).toBe(false)
    expect(isDone(block({ link: '/shop' }), target!)).toBe(true)
    expect(isDone(block({ link: '#' }), target!)).toBe(false)
  })

  it('a path deeper than the value (a picture’s alt, once the picture is a media id) still counts', () => {
    const [target] = placeholderTargets(
      [block({ image: { theme_asset: 'a.png', alt: '' } })],
      [{ at: [0, 'data', 'image', 'alt'], kind: 'image', label: 'The picture' }],
    )
    expect(isDone(block({ image: 'blobpic00001' }), target!)).toBe(true)
    expect(isDone(block({ image: '' }), target!)).toBe(false)
  })
})

describe('finding a field in the inspector', () => {
  it('finds the block’s own row, not a child card’s of the same name, and the place to type', () => {
    const root = document.createElement('div')
    root.innerHTML = `
      <div data-block-field="aside"><div data-block-field="text"><input id="child" /></div></div>
      <div data-block-field="text">
        <button id="bold">B</button>
        <input type="hidden" /><input id="off" disabled /><input id="mine" />
      </div>`
    const row = ownFieldRow(root, 'text')!
    expect(row.querySelector('#mine')).not.toBeNull()
    expect(typingTarget(row)!.id).toBe('mine')
    expect(ownFieldRow(root, 'a"]')).toBeNull()
    const buttonsOnly = document.createElement('div')
    buttonsOnly.innerHTML = '<button id="pick">Choose</button>'
    expect(typingTarget(buttonsOnly)!.id).toBe('pick')
  })
})

describe('the list of what to fill in', () => {
  it('a field left out is still listed; a path to no block is not', () => {
    // As the server answers a page whose picture was not copied: the block has no fields at all.
    const blocks = [
      { id: 'blockaaa0001', type: 'card', data: { title: '' }, settings: {} },
      { id: 'blockaaa0002', type: 'image', data: {}, settings: {} },
    ]
    const targets = placeholderTargets(blocks, [
      { at: [0, 'data', 'title'], kind: 'reference', label: 'Name' },
      { at: [1, 'data', 'image'], kind: 'image', label: 'The picture' },
      { at: [1, 'data', 'images', 2], kind: 'image', label: 'One of a gallery' },
      { at: [3, 'data', 'title'], kind: 'image', label: 'Gone block' },
      { at: ['x'], kind: 'link', label: 'Broken' },
    ])
    expect(targets.map((p) => [p.label, p.block, p.field])).toEqual([
      ['Name', 'blockaaa0001', 'title'],
      ['The picture', 'blockaaa0002', 'image'],
      ['One of a gallery', 'blockaaa0002', 'images'],
    ])
  })

  it('takes the author to a row, marks done ones, and closes', async () => {
    const w = mountComponent(PlaceholderList, {
      props: {
        items: [
          { key: 'a', label: 'Where it goes', kind: 'link', done: false },
          { key: 'b', label: 'Its name', kind: 'reference', done: true },
        ],
      },
      global: {
        stubs: { UButton: { template: '<button @click="$emit(\'click\')" />' }, UIcon: true },
      },
    })
    expect(w.get('[data-test="placeholder-left"]').text()).toContain('1 left')
    expect(w.get('[data-test="placeholder-left"]').attributes('role')).toBe('status')
    expect(w.get('[data-test="placeholder-b"]').attributes('data-done')).toBe('true')
    await w.get('[data-test="placeholder-a"]').trigger('click')
    expect(w.emitted('go')).toEqual([['a']])
    await w.get('[data-test="placeholder-close"]').trigger('click')
    expect(w.emitted('close')).toHaveLength(1)
  })

  it('is not there when there is nothing to fill in', () => {
    const w = mountComponent(PlaceholderList, { props: { items: [] } })
    expect(w.find('[data-test="placeholder-list"]').exists()).toBe(false)
  })
})
