import { authFetch, authHeaders, authRequest } from '@/api/authFetch'
import { checkWorkspace } from '@/api/lostWorkspace'
import { track } from '@/api/send'
import { signedIn } from '@/api/signedIn'
import { ApiError, apiErrorDetails, responseError } from '@/api/errors'
import { runtimeConfig } from '@/runtime/config'
import type { ContentLoss } from './contentLoss'
import type { ThemeCard } from './templates'

// Uploading, reviewing, installing, copying, replacing, restoring, deleting and downloading themes
// (glueful/thallo-render pack, /v1/admin/render/themes/*). Nothing is changed without a review: the server
// says what a change would do, with a token, and the token is what is confirmed. Every text in a review may be
// the theme's own, so it is only ever shown as text.

/** What the server says about taking a theme from this user (`GET /render/themes`, `manage`). */
export interface ThemeManagement {
  /** Whether they may upload, duplicate and change themes. The rest but `download` is there only then. */
  allowed: boolean
  /** Whether they may download one; an older answer does not say. */
  download?: boolean
  writable?: boolean
  /** Why it is not writable, for the owner. */
  reason?: string | null
  /** The largest zip that gets through PHP. */
  max_bytes?: number
  /** What installs a theme from a terminal. */
  command?: string
}

export interface ThemeProblem {
  file: string
  line: number
  message: string
  refuses: boolean
}

export interface ThemeWorkspace {
  uuid: string | null
  /** null: the site itself, where there are no workspaces. */
  name: string | null
  active: boolean
  chose: boolean
  live: boolean
}

/** How many rows of a list are not in it. An empty one arrives as `[]`. */
export type NotShown = Record<string, number> | never[]

/** By block, across the sites that get the theme. */
export interface ThemeReviewBlocks {
  /** workspace: null on a site without workspaces */
  added: { slug: string; label: string; workspace: string | null }[]
  changed: { slug: string; label: string; notices: string[] }[]
  /** Each refuses the change; `why` names the block and field and both ways out. */
  conflicts: { workspace: string; block: string; field: string | null; why: string }[]
  /** Published pages that lack a field that becomes required; they stay published. */
  lacking: { slug: string; label: string; pages: number; workspace: string | null }[]
  /** Fields the version declares that the site migrated away: left out. */
  migrated_away: { slug: string; label: string; field: string; workspace: string | null }[]
  /** How many rows each list left out, past the most a review shows */
  more?: Partial<Record<'added' | 'changed' | 'conflicts' | 'lacking' | 'migrated_away', number>>
}

export interface ThemeReview {
  token: string
  action: 'install' | 'duplicate' | 'replace' | 'restore' | 'delete'
  destination: string
  source: string | null
  /** Why the name cannot be had. */
  taken: string | null
  installable: boolean
  card: Omit<ThemeCard, 'screenshot_url'>
  check: {
    passes: boolean
    problems: ThemeProblem[]
    notices: ThemeProblem[]
    scripts: { file: string; line: number; what: string }[]
    disk_only: string[]
    counts: { templates: number; stylesheets: number; fonts: number }
    parts?: {
      blocks: { slug: string; label: string }[]
      /** Each page with the extensions it needs, and whether each is on here; older reviews have none. */
      pages: {
        name: string
        label: string
        needs?: { id: string; label: string; enabled: boolean }[]
      }[]
    }
    stops: ThemeProblem[]
    stops_with_page_cache: ThemeProblem[]
    warnings: ThemeProblem[]
    unread: ThemeProblem[]
    more: NotShown
  }
  left_out: string[]
  notices: string[]
  /** What keeps a theme from being deleted, a sentence for each. */
  in_use: string[]
  conflicts: (ThemeProblem & { workspace: ThemeWorkspace })[]
  overridden: { workspace: ThemeWorkspace; files: string[]; more: number }[]
  more: NotShown
  uses: ThemeWorkspace[]
  /** Who has chosen the name already, whether or not such a theme exists. */
  reserved: { render_theme: boolean; workspaces: ThemeWorkspace[] } | null
  goes_live_on: { workspace: ThemeWorkspace; before: string; after: string }[]
  /** A `data:` URI of a checked PNG, JPEG or WebP. */
  screenshot: string | null
  /** What the change does to the theme's blocks; absent for a theme that brings none. */
  blocks?: ThemeReviewBlocks
  /** The content that visitors would lose, perhaps not looked for to the end yet; null: they lose none. */
  disappears: ContentLoss | null
  /**
   * Whether the version of now is kept, so that "Restore previous" brings exactly that one back. Nothing is said
   * of it where that means nothing.
   */
  keeps_current?: boolean | null
}

/** Why a theme was not uploaded, reviewed or changed. */
export interface ThemeRefusal {
  /** 0: no answer came. */
  status: number
  /** `changed`, `would_hide`, `busy`, `gone`, `invalid`, …; null when the answer was not the theme routes' own. */
  reason: string | null
  message: string
  list: string[]
  review: ThemeReview | null
}

/** Nothing is checked for a Delete, and its review says so with an empty list. */
function whole(review: ThemeReview): ThemeReview {
  if (!Array.isArray(review.check)) return review
  return {
    ...review,
    check: {
      passes: true,
      problems: [],
      notices: [],
      scripts: [],
      disk_only: [],
      counts: { templates: 0, stylesheets: 0, fonts: 0 },
      stops: [],
      stops_with_page_cache: [],
      warnings: [],
      unread: [],
      more: [],
    },
  }
}

export function themeRefusal(error: unknown): ThemeRefusal {
  const details = apiErrorDetails(error)
  const known = typeof details?.reason === 'string'
  const review = known ? ((details!.review as ThemeReview | null) ?? null) : null
  return {
    status: error instanceof ApiError ? error.status : 0,
    reason: known ? (details!.reason as string) : null,
    message: error instanceof ApiError ? error.message : '',
    list: known && Array.isArray(details!.list) ? (details!.list as string[]) : [],
    review: review && whole(review),
  }
}

const base = () => `${runtimeConfig.apiBase}/render/themes`

/** authFetch makes `{}` of an answer that was cut short. That is none: what was asked may have been done. */
function dataOf(json: Record<string, unknown>): unknown {
  if (json.data === undefined || json.data === null) throw new TypeError('The answer is not whole.')
  return json.data
}

const post = (path: string, body: unknown, more: Pick<RequestInit, 'signal' | 'method'> = {}) =>
  signedIn(async () => {
    const json = await authFetch(`${base()}${path}`, {
      method: 'POST',
      body: JSON.stringify(body),
      ...more,
    })
    return dataOf(json) as never
  })

export interface ThemeUpload {
  /** What the server calls it, and the first review. */
  done: Promise<{ upload: string; review: ThemeReview }>
  /** Stops it. What the server has by then is thrown away as soon as its name is known. */
  cancel(): void
}

/** fetch() cannot say how much of a file was sent, and a theme may be 20 MB: hence XMLHttpRequest. */
export function uploadTheme(file: File, onProgress: (percent: number) => void): ThemeUpload {
  let cancelled = false
  let isSent = false
  let request: XMLHttpRequest | null = null

  const send = async () => {
    const headers = await authHeaders()
    const upload = () =>
      new Promise<Response>((resolve, reject) => {
        if (cancelled) return reject(new Error('Cancelled.'))
        isSent = false
        const xhr = (request = new XMLHttpRequest())
        xhr.open('POST', `${base()}/uploads`)
        for (const [name, value] of Object.entries(headers)) xhr.setRequestHeader(name, value)
        xhr.setRequestHeader('accept', 'application/json')
        xhr.upload.onprogress = (event) => {
          if (event.lengthComputable) onProgress(Math.floor((event.loaded / event.total) * 100))
        }
        xhr.upload.onload = () => {
          isSent = true
          onProgress(100)
        }
        xhr.onload = () => resolve(new Response(xhr.responseText, { status: xhr.status }))
        xhr.onerror = () => reject(new TypeError('The connection was lost.'))
        xhr.onabort = () => reject(new Error('Cancelled.'))
        const form = new FormData()
        form.append('file', file)
        xhr.send(form)
      })
    const answer = await track(true, upload)
    if ('X-Tenant-Id' in headers) await checkWorkspace(answer)
    if (!answer.ok) throw await responseError(answer, '')
    const { data } = (await answer.json().catch(() => ({}))) as {
      data?: { upload: string; review: ThemeReview }
    }
    if (!data?.upload || !data.review) throw new ApiError('', answer.status, {}, null)
    return data
  }

  const done = signedIn(send)
  return {
    done,
    cancel() {
      cancelled = true
      if (!isSent) request?.abort()
      // The server has all of it and is at work: only its answer says what to throw away.
      done.then(({ upload }) => discardThemeUpload(upload)).catch(() => undefined)
    },
  }
}

/** It is not missed if this fails: the server clears it away after an hour. */
export async function discardThemeUpload(upload: string): Promise<void> {
  await signedIn(() => authFetch(`${base()}/uploads/${upload}`, { method: 'DELETE' })).catch(
    () => undefined,
  )
}

export async function reviewThemeUpload(
  upload: string,
  name: string,
  signal?: AbortSignal,
): Promise<ThemeReview> {
  const { review } = await post(`/uploads/${upload}/review`, { name }, { signal })
  return review
}

export async function reviewThemeCopy(from: string, name: string): Promise<ThemeReview> {
  const { review } = await post('/duplicate/review', { from, name })
  return review
}

export interface ChangedThemes {
  theme: string
  themes: string[]
  /** What its owner should look at: content may have been published in the very moment of the change. */
  notice?: string | null
}

/** @param hide the search whose list of content that visitors would lose was confirmed, where there is one */
const hiding = (hide: string | null) => (hide === null ? {} : { hide_blocks: hide })

/** `live`: whether the owner allowed it to be live at once, where the name is in use. */
export const installTheme = (
  review: string,
  live: boolean,
  hide: string | null = null,
): Promise<ChangedThemes> => post('/install', { review, trust: true, live, ...hiding(hide) })

export const copyTheme = (
  review: string,
  live: boolean,
  hide: string | null = null,
): Promise<ChangedThemes> => post('', { review, live, ...hiding(hide) })

const of = (theme: string) => `/${encodeURIComponent(theme)}`

/** Of putting an upload in the place of `theme`. */
export async function reviewThemeReplacement(
  theme: string,
  upload: string,
  signal?: AbortSignal,
): Promise<ThemeReview> {
  const { review } = await post(`${of(theme)}/replace/review`, { upload }, { signal })
  return review
}

/** `live`: whether the owner allowed visitors to get it at once, where the theme is live. */
export const replaceTheme = (
  theme: string,
  review: string,
  live: boolean,
  hide: string | null = null,
): Promise<ChangedThemes> =>
  post(`${of(theme)}/replace`, { review, trust: true, live, ...hiding(hide) })

/** Of going back to the previous version of `theme`, or of deleting it for good. */
export async function reviewThemeAction(
  action: 'restore' | 'delete',
  theme: string,
  signal?: AbortSignal,
): Promise<ThemeReview> {
  const { review } = await post(`${of(theme)}/${action}/review`, {}, { signal })
  return whole(review)
}

export const restoreTheme = (
  theme: string,
  review: string,
  live: boolean,
  hide: string | null = null,
): Promise<ChangedThemes> => post(`${of(theme)}/restore`, { review, live, ...hiding(hide) })

export interface DeletedTheme extends ChangedThemes {
  /** Why some of its files are on the server still; null: none are. */
  left_behind: string | null
}
export const deleteTheme = (theme: string, review: string): Promise<DeletedTheme> =>
  post(of(theme), { review }, { method: 'DELETE' })

export interface ThemeDownloadCheck {
  left_out: string[]
  problems: ThemeProblem[]
  more: { left_out: number; problems: number }
}

const downloadUrl = (name: string, withOverrides: boolean, check = '') =>
  `${base()}/${encodeURIComponent(name)}/download${check}${withOverrides ? '?overrides=1' : ''}`

export async function checkThemeDownload(
  name: string,
  withOverrides: boolean,
  signal?: AbortSignal,
): Promise<ThemeDownloadCheck> {
  const json = await signedIn(() =>
    authFetch(downloadUrl(name, withOverrides, '/check'), { signal }),
  )
  return dataOf(json) as ThemeDownloadCheck
}

/** Fetched with the session's token, which a plain link cannot carry, and saved under the server's name. */
export async function downloadTheme(
  name: string,
  withOverrides: boolean,
  signal?: AbortSignal,
): Promise<void> {
  const res = await signedIn(() => authRequest(downloadUrl(name, withOverrides), { signal }))
  await save(res, name)
}

async function save(res: Response, name: string): Promise<void> {
  const named = /filename="?([\w.-]+)"?/.exec(res.headers.get('content-disposition') ?? '')
  const url = URL.createObjectURL(await res.blob())
  const link = document.createElement('a')
  link.href = url
  link.download = named?.[1] ?? `${name}.zip`
  document.body.appendChild(link)
  link.click()
  link.remove()
  URL.revokeObjectURL(url)
}

// The workspace's own pages and blocks in the zip of the theme in effect. Choosing them takes `content.view`:
// without it there is nothing to choose. The review makes every file of the zip; the zip is made again and is
// what was reviewed, or there is none (409 `EXPORT_CHANGED`) and a new review is needed.

/** A page that may go in: in one language, as published, or its draft where it never was. */
export interface ExportablePage {
  uuid: string
  title: string | null
  locale: string
  draft: boolean
}

export interface ExportContent {
  in_effect: boolean
  /** False without `content.view`, and for a theme that is not in effect. */
  may_choose: boolean
  pages: ExportablePage[]
  /** The site's own blocks that the theme has a template for. */
  blocks: { slug: string; label: string }[]
  /** Pages not in the list. */
  more: number
}

/** A page chosen, and the page file it becomes. */
export interface ExportPageChoice {
  uuid: string
  locale: string
  name: string
  label: string
}

export interface ExportChoice {
  pages: ExportPageChoice[]
  blocks: string[]
  overrides: boolean
  /** Pictures of the pages, by their id, left out as placeholders. */
  without_pictures: string[]
}

/** What became of something of this site that a file depended on. */
export interface ExportNote {
  file: string
  place: string
  kind: string
  what: string
  becomes: string
}

export interface ExportReview {
  token: string
  pages: (ExportPageChoice & { title: string | null; draft: boolean })[]
  /** Those chosen, and those a page or another block uses, which go with it. */
  blocks: { slug: string; label: string; chosen: boolean; used_by: string[] }[]
  notes: ExportNote[]
  pictures: { uuid: string; path: string; size: number; files: string[] }[]
  /** In bytes: the zip, and the largest another site like this one takes. */
  size: { zip: number; limit: number }
  left_out: string[]
  problems: ThemeProblem[]
  more: { notes: number; left_out: number; problems: number }
}

const exportBase = (name: string) => `${base()}/${encodeURIComponent(name)}/export`

export async function exportContent(name: string, signal?: AbortSignal): Promise<ExportContent> {
  const json = await signedIn(() => authFetch(`${exportBase(name)}/content`, { signal }))
  return dataOf(json) as ExportContent
}

export async function reviewExport(
  name: string,
  choice: ExportChoice,
  signal?: AbortSignal,
): Promise<ExportReview> {
  const said = (await post(`/${encodeURIComponent(name)}/export/review`, choice, { signal })) as {
    review: ExportReview
  }
  return said.review
}

/** The zip of what was reviewed, saved under the server's name. */
export async function downloadExport(
  name: string,
  review: string,
  signal?: AbortSignal,
): Promise<void> {
  const res = await signedIn(() =>
    authRequest(exportBase(name), { method: 'POST', body: JSON.stringify({ review }), signal }),
  )
  await save(res, name)
}
