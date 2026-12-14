// The theme routes as the server answers them (packages/thallo-render ThemesAdminController), under the
// real queries: `fetch` and XMLHttpRequest are the only things replaced, so a spec sees what was sent.
import { vi } from 'vitest'
import type { ThemeReview } from '@/queries/themes'
import type { ContentLoss, ContentLossRow } from '@/queries/contentLoss'

export function review(more: Partial<ThemeReview> = {}): ThemeReview {
  return {
    token: 'token-1',
    action: 'install',
    destination: 'aurora',
    source: null,
    taken: null,
    installable: true,
    card: {
      name: 'aurora',
      title: 'Aurora',
      version: '1.2.0',
      description: null,
      author: 'Studio North',
      tags: [],
      colors: null,
    },
    check: {
      passes: true,
      problems: [],
      notices: [],
      scripts: [],
      disk_only: [],
      counts: { templates: 84, stylesheets: 3, fonts: 2 },
      stops: [],
      stops_with_page_cache: [],
      warnings: [],
      unread: [],
      more: [],
    },
    left_out: [],
    notices: [],
    in_use: [],
    conflicts: [],
    overridden: [],
    more: [],
    uses: [],
    reserved: null,
    goes_live_on: [],
    screenshot: null,
    disappears: null,
    keeps_current: more.action === 'replace' ? true : null,
    ...more,
  }
}

export const workspace = (name: string | null, more: Record<string, unknown> = {}) => ({
  uuid: name, // null for the site itself, as its name
  name,
  active: true,
  chose: true,
  live: false,
  ...more,
})

/** A review under a name that a workspace has chosen. */
export const liveReview = (name: string | null = 'Shop', more: Partial<ThemeReview> = {}) =>
  review({
    reserved: { render_theme: false, workspaces: [workspace(name)] },
    goes_live_on: [{ workspace: workspace(name), before: 'default', after: 'aurora' }],
    ...more,
  })

/** A review of deleting a theme, as the server sends it: nothing is checked for that. */
export const deleteReview = (more: Partial<ThemeReview> = {}) =>
  review({ action: 'delete', check: [] as never, ...more })

export const ok = (data: unknown, status = 200) =>
  new Response(JSON.stringify({ success: true, message: 'ok', data }), { status })
export const refusal = (
  status: number,
  reason: string,
  message: string,
  more: { list?: string[]; review?: ThemeReview | null; code?: string; loss?: ContentLoss } = {},
) =>
  new Response(
    JSON.stringify({
      success: false,
      message,
      error: { code: status, details: { reason, message, list: [], review: null, ...more } },
    }),
    { status },
  )

export const lossRow = (more: Partial<ContentLossRow> = {}): ContentLossRow => ({
  workspace: null,
  source: 'entry_published',
  id: 'entry0000001',
  locale: 'en',
  blocks: ['Card'],
  seen: true,
  scheduled_for: null,
  title: 'About us',
  link: '/content/page/entry0000001?locale=en',
  ...more,
})

/** A complete list of one place that visitors would lose. */
export const contentLoss = (more: Partial<ContentLoss> = {}): ContentLoss => ({
  search: 'search000001',
  complete: true,
  progress: 100,
  asks: true,
  blocks: { lostcard: 'Card' },
  totals: { seen: 1, drafts: 0, saved_sections: 0 },
  rows: [lossRow()],
  rows_hidden: 0,
  ...more,
})

/** The change would hide content that was not confirmed, or not all of it. */
export const wouldHide = (loss: ContentLoss, next: ThemeReview | null) =>
  refusal(409, 'would_hide', 'Visitors would lose content in 1 place. Nothing was changed yet.', {
    list: ['Card'],
    review: next && { ...next, disappears: loss },
    code: 'CONTENT_WOULD_DISAPPEAR',
    loss,
  })

export interface Call {
  method: string
  path: string
  body: Record<string, unknown> | null
}
type Answer = Response | Promise<Response>

/** An upload as the browser makes it; the spec says when it is sent and what comes back. */
export class FakeUpload {
  static all: FakeUpload[] = []
  static get last(): FakeUpload {
    return FakeUpload.all[FakeUpload.all.length - 1]!
  }
  upload: {
    onprogress?: (e: { lengthComputable: boolean; loaded: number; total: number }) => void
    onload?: () => void
  } = {}
  onload?: () => void
  onerror?: () => void
  status = 0
  responseText = ''
  url = ''
  headers: Record<string, string> = {}
  sent: FormData | null = null
  aborted = false
  constructor() {
    FakeUpload.all.push(this)
  }
  open(_method: string, url: string) {
    this.url = url
  }
  setRequestHeader(name: string, value: string) {
    this.headers[name] = value
  }
  send(body: FormData) {
    this.sent = body
  }
  abort() {
    this.aborted = true
  }
  progress(loaded: number, total: number) {
    this.upload.onprogress?.({ lengthComputable: true, loaded, total })
  }
  arrived() {
    this.upload.onload?.()
  }
  async answer(response: Response) {
    this.status = response.status
    this.responseText = await response.text()
    this.onload?.()
  }
  fail() {
    this.onerror?.()
  }
}

/** Replaces the network. `routes` maps "POST /themes/install" to an answer, or to a function of the call. */
export function themeServer(routes: Record<string, (call: Call) => Answer> = {}) {
  const calls: Call[] = []
  FakeUpload.all = []
  vi.stubGlobal('XMLHttpRequest', FakeUpload)
  vi.stubGlobal(
    'fetch',
    vi.fn(async (asked: string | Request, init: RequestInit = {}) => {
      // The generated client, which the search for content goes by, asks with a Request.
      const from = typeof asked === 'string' ? { url: asked, ...init } : asked
      const call: Call = {
        method: from.method ?? 'GET',
        path: from.url.replace(/^.*\/render/, '').replace(/^.*\/v1\/admin/, ''),
        body: typeof init.body === 'string' ? JSON.parse(init.body) : null,
      }
      calls.push(call)
      const answer = routes[`${call.method} ${call.path}`]
      if (!answer) return ok([])
      const given = answer(call)
      const { signal } = from
      if (!signal) return given
      return Promise.race([
        given,
        new Promise<Response>((_, no) =>
          signal.addEventListener('abort', () => no(new DOMException('', 'AbortError'))),
        ),
      ])
    }),
  )
  return {
    calls,
    routes,
    to: (path: string) => calls.filter((c) => `${c.method} ${c.path}` === path),
  }
}
