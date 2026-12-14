// The theme routes as the server answers them (packages/thallo-render ThemesAdminController), under the
// real queries: `fetch` and XMLHttpRequest are the only things replaced, so a spec sees what was sent.
import { vi } from 'vitest'
import type { ThemeReview } from '@/queries/themes'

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
  more: { list?: string[]; review?: ThemeReview | null } = {},
) =>
  new Response(
    JSON.stringify({
      success: false,
      message,
      error: { code: status, details: { reason, message, list: [], review: null, ...more } },
    }),
    { status },
  )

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
    vi.fn(async (url: string, init: RequestInit = {}) => {
      const call: Call = {
        method: init.method ?? 'GET',
        path: String(url).replace(/^.*\/render/, ''),
        body: typeof init.body === 'string' ? JSON.parse(init.body) : null,
      }
      calls.push(call)
      const answer = routes[`${call.method} ${call.path}`]
      if (!answer) return ok([])
      const given = answer(call)
      if (!init.signal) return given
      const { signal } = init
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
