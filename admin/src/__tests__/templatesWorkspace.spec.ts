// The Theme editor on a site with several workspaces: what is on the screen came from one of them, and is
// never written to another (helpers/workspaces.ts says what is real here).
import { beforeEach, describe, expect, it } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { undo } from '@codemirror/commands'
import { EditorView } from '@codemirror/view'
import {
  A,
  B,
  answer,
  click,
  hold,
  inBody,
  lose,
  reset,
  settle,
  start as load,
  world,
  writes,
  type Admin,
  type Asked,
} from './helpers/workspaces'
import { review } from './helpers/themeServer'

function answers({ method, path: asked, tenant }: Asked): unknown {
  const at = new URL(asked, 'http://localhost')
  const path = at.pathname.replace('/render/', '')
  const theme = at.searchParams.get('theme') ?? `theme-of-${tenant}`
  if (path === 'templates')
    return {
      theme,
      themes: [`theme-of-${tenant}`, 'shared'],
      templates: [
        { path: 'index.twig', origin: 'db', overridden: true, updated_at: null },
        { path: `only-in-${tenant}.twig`, origin: 'theme', overridden: false, updated_at: null },
      ],
    }
  if (path.endsWith('/versions'))
    return {
      versions: [
        {
          uuid: `v1-${tenant}`,
          created_by: null,
          created_at: `first of ${tenant}`,
          current: false,
        },
      ],
    }
  if (path === 'themes/duplicate/review')
    return { review: review({ action: 'duplicate', destination: 'copy', source: theme }) }
  if (path === 'themes') return { theme: 'copy', themes: ['copy'] }
  if (method === 'GET')
    return {
      path: path.slice(10),
      theme,
      origin: 'db',
      source: `text of ${tenant}${path.endsWith('/index.twig') ? '' : ` in ${path.slice(10)}`}`,
    }
  return { version_uuid: 'v2', warnings: ['a warning'] }
}

let admin: Admin
let page: VueWrapper
const at = (name: string) => page.find(`[data-test="${name}"]`)
const editor = () => page.findComponent({ name: 'TemplateEditor' })
const text = () => (editor().exists() ? (editor().props('modelValue') as string) : null)

/** @param workspace undefined: the one that is stored */
async function start(
  workspace: string | null | undefined,
  { stubs = { TemplateEditor: true } as Record<string, boolean>, path = '/templates' } = {},
) {
  admin = await load(() => import('@/pages/templates/index.vue'), {
    workspace,
    stubs,
    path,
    at: '/templates',
  })
  page = admin.page
}
async function openIndex() {
  await at('template-item-index.twig').trigger('click')
  await settle()
}
async function save() {
  await at('save-template').trigger('click')
  await settle()
}
async function type(what: string) {
  editor().vm.$emit('update:modelValue', what)
  await flushPromises()
}

beforeEach(() => reset(answers))

describe('switching the workspace by hand', () => {
  it('with nothing unsaved: starts afresh, with the list of the new workspace', async () => {
    await start(B)
    await openIndex()
    await type('mine')
    await save()
    expect(writes()).toMatchObject([{ method: 'PUT', tenant: B }])
    await admin.pick(A)
    expect(inBody('unsaved-modal-body')).toBeNull()
    expect(world.restarts).toHaveLength(1)

    await start(undefined)
    expect(at('template-detail').exists()).toBe(false)
    expect(at('theme-select').text()).toContain(`theme-of-${A}`)
    expect(at(`template-item-only-in-${A}.twig`).exists()).toBe(true)
    expect(at(`template-item-only-in-${B}.twig`).exists()).toBe(false)
  })

  it('with unsaved edits: asks first, and staying changes nothing', async () => {
    await start(B)
    await openIndex()
    await type('mine')
    const before = world.asked.length
    const instance = editor().vm

    await admin.pick(A)
    expect(inBody('unsaved-modal-body')!.textContent).toContain('index.twig')
    expect(inBody('unsaved-modal-body')!.textContent).toContain('workspace')
    await click('unsaved-keep')

    expect(admin.tenant.selectedUuid).toBe(B)
    expect(admin.switcher.findComponent({ name: 'SelectMenu' }).props('modelValue')).toBe(B)
    expect(text()).toBe('mine')
    expect(editor().vm).toBe(instance) // the cursor and the undo steps are in it
    expect(world.asked.length).toBe(before)
    await save()
    expect(writes()).toMatchObject([{ method: 'PUT', tenant: B }])
  })

  it('leaving discards them', async () => {
    await start(B)
    await openIndex()
    await type('mine')
    await admin.pick(A)
    await click('unsaved-discard')
    await save() // the page is still there for a moment
    expect(world.restarts).toMatchObject([{ workspace: A }])
    expect(writes()).toEqual([])
  })

  it('does not ask when the same workspace is picked, also in operator mode', async () => {
    await start(B)
    await openIndex()
    await type('mine')
    admin.tenant.setOperatorMode(true)
    await admin.pick(B)
    expect(inBody('unsaved-modal-body')).toBeNull()
    expect(text()).toBe('mine')
    await save()
    expect(writes()).toMatchObject([{ tenant: B, operator: false }])
  })

  it('staying keeps the operator mode', async () => {
    await start(B)
    await openIndex()
    await type('mine')
    admin.tenant.setOperatorMode(true)
    await admin.pick(A)
    await click('unsaved-keep')
    expect(admin.tenant.operatorMode).toBe(true)
  })

  it('line endings are not an edit', async () => {
    await start(B)
    await openIndex()
    await type(`text of ${B}`.replace(' ', '\r\n'))
    await save()
    await type(`text of ${B}`.replace(' ', '\n')) // as the editor writes them
    await admin.pick(A)
    expect(inBody('unsaved-modal-body')).toBeNull()
  })
})

describe('a workspace that is lost', () => {
  it('unsaved text stays, with the reason why it cannot be saved, and is written nowhere', async () => {
    await start(B)
    await openIndex()
    await type('mine')
    await lose(B)
    expect(text()).toBe('mine')
    expect(inBody('workspace-lost')!.textContent).toContain('Beta')
    expect(inBody('workspace-lost')!.textContent).toContain('can be saved any more')
    expect(writes()).toEqual([])
  })

  it('by the save itself: the text stays', async () => {
    await start(B)
    await openIndex()
    await type('mine')
    world.members = [A]
    await save()
    expect(world.notify.error).toHaveBeenCalled()
    expect(text()).toBe('mine')
    expect(inBody('workspace-lost')).not.toBeNull()
    expect(writes()).toMatchObject([{ tenant: B }])
  })

  it('a save that got through all the same: the page stays until the user goes on', async () => {
    await start(B)
    await openIndex()
    await type('mine')
    const arrive = hold('PUT /render/templates/index.twig')
    await at('save-template').trigger('click')
    await settle()
    await lose(B)
    expect(world.restarts).toEqual([])
    world.members = [A, B]
    await arrive()
    expect(text()).toBe('mine')
    expect(inBody('workspace-lost')).not.toBeNull()
    expect(world.restarts).toEqual([])
    expect(writes().map((w) => w.tenant)).toEqual([B])
  })

  it('while the dialog asks: staying keeps the text, unsaveable', async () => {
    await start(B)
    await openIndex()
    await type('mine')
    await admin.pick(A)
    await lose(B)
    await click('unsaved-keep')
    expect(text()).toBe('mine')
    expect(inBody('workspace-lost')).not.toBeNull()
  })

  it('a theme is not duplicated for another workspace, though it was asked for', async () => {
    await start(B)
    await at('clone-theme-open').trigger('click')
    await settle()
    const input = document.querySelector('input[data-test="clone-theme-name"]') as HTMLInputElement
    input.value = 'copy'
    input.dispatchEvent(new Event('input', { bubbles: true }))
    await settle()
    const arrive = hold('POST /render/themes/duplicate/review')
    await click('clone-theme-submit')
    await lose(B)
    await arrive()
    expect(writes().every((w) => w.tenant === B)).toBe(true)
  })
})

describe('undo in the text of a template', () => {
  const view = () => EditorView.findFromDOM(at('template-editor').element as HTMLElement)!
  const typeAtTheStart = (what: string) => view().dispatch({ changes: { from: 0, insert: what } })
  async function startForReal() {
    reset(answers, [])
    await start(null, { stubs: {} })
    await openIndex()
  }

  it('goes back within it, also after it was saved, and never to the template before it', async () => {
    await startForReal()
    typeAtTheStart('mine ')
    await save()
    const first = view()
    undo(first)
    expect(first.state.doc.toString()).toBe('text of null')
    typeAtTheStart('mine ')

    await at('template-item-only-in-null.twig').trigger('click')
    await settle()
    expect(view().state.doc.toString()).toBe('text of null in only-in-null.twig')
    undo(view())
    await settle()
    expect(view().state.doc.toString()).toBe('text of null in only-in-null.twig')
    await save()
    expect(writes()[1]).toMatchObject({
      path: expect.stringContaining('only-in-null.twig'),
      body: JSON.stringify({ source: 'text of null in only-in-null.twig' }),
    })
  })

  it('still undoes a restored version, which is the same template', async () => {
    await startForReal()
    typeAtTheStart('mine ')
    await new Promise((later) => setTimeout(later, 600)) // what follows sooner is the same undo step
    const before = view()
    await at('history-button').trigger('click')
    await settle()
    await click('restore-v1-null')
    expect(view()).toBe(before)
    expect(view().state.doc.toString()).toBe('text of null')
    undo(view())
    expect(view().state.doc.toString()).toBe('mine text of null')
  })
})

describe('a site without a choice of workspaces', () => {
  it('a single site saves as ever', async () => {
    reset(answers, [])
    await start(null)
    await openIndex()
    await type('mine')
    await save()
    expect(writes()).toMatchObject([{ method: 'PUT', tenant: null }])
  })

  it('with one workspace, any other 403 leaves the template open and reads nothing again', async () => {
    reset((r) => (r.path === '/secret' ? answer(null, 403) : answers(r)), [B])
    await start(B)
    await openIndex()
    const lists = () => world.asked.filter((a) => a.path === '/render/templates').length
    const before = lists()
    const { authFetch } = await import('@/api/authFetch')
    await authFetch('/v1/admin/secret').catch(() => undefined)
    await settle()
    expect(text()).toBe(`text of ${B}`)
    expect(world.restarts).toEqual([])
    expect(lists()).toBe(before)
  })

  it('a link is opened in the workspace that is settled first', async () => {
    reset(answers, [B])
    await start(null, { path: '/templates?path=index.twig' })
    expect(text()).toBe(`text of ${B}`)
    await save()
    expect(writes()).toMatchObject([{ tenant: B }])
  })
})
