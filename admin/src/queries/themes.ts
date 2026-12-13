import { authFetch, authHeaders, authRequest, type AuthRequestInit } from '@/api/authFetch'
import { letGoOfLostWorkspace } from '@/api/lostWorkspace'
import { ApiError, apiErrorDetails, responseError } from '@/api/errors'
import { runtimeConfig } from '@/runtime/config'
import { useSessionStore } from '@/stores/session'
import type { ThemeCard } from './templates'

// Uploading, reviewing, installing, copying and downloading themes (glueful/thallo-render pack,
// /v1/admin/render/themes/*). Nothing is changed without a review: the server says what a change would
// do, with a token, and the token is what is confirmed. Every text in a review may be the theme's own, so it
// is only ever shown as text.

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

export interface ThemeReview {
  token: string
  action: string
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
    stops: ThemeProblem[]
    stops_with_page_cache: ThemeProblem[]
    warnings: ThemeProblem[]
    unread: ThemeProblem[]
    more: NotShown
  }
  left_out: string[]
  notices: string[]
  conflicts: (ThemeProblem & { workspace: ThemeWorkspace })[]
  overridden: { workspace: ThemeWorkspace; files: string[]; more: number }[]
  more: NotShown
  uses: ThemeWorkspace[]
  /** Who has chosen the name already, whether or not such a theme exists. */
  reserved: { render_theme: boolean; workspaces: ThemeWorkspace[] } | null
  goes_live_on: { workspace: ThemeWorkspace; before: string; after: string }[]
  /** A `data:` URI of a checked PNG, JPEG or WebP. */
  screenshot: string | null
}

/** Why a theme was not uploaded, reviewed or changed. */
export interface ThemeRefusal {
  /** 0: no answer came. */
  status: number
  /** `changed`, `busy`, `gone`, `invalid`, …; null when the answer was not the theme routes' own. */
  reason: string | null
  message: string
  list: string[]
  review: ThemeReview | null
}

export function themeRefusal(error: unknown): ThemeRefusal {
  const details = apiErrorDetails(error)
  const known = typeof details?.reason === 'string'
  return {
    status: error instanceof ApiError ? error.status : 0,
    reason: known ? (details!.reason as string) : null,
    message: error instanceof ApiError ? error.message : '',
    list: known && Array.isArray(details!.list) ? (details!.list as string[]) : [],
    review: known ? ((details!.review as ThemeReview | null) ?? null) : null,
  }
}

const base = () => `${runtimeConfig.apiBase}/render/themes`

/**
 * Asks again once with a new access token. A dialog stays open longer than a token lives, and a theme that
 * took a minute to send must not be lost to that.
 */
async function signedIn<T>(ask: () => Promise<T>): Promise<T> {
  try {
    return await ask()
  } catch (error) {
    if (!(error instanceof ApiError) || error.status !== 401) throw error
    if (!(await useSessionStore().refresh())) throw error
    return ask()
  }
}

/** authFetch makes `{}` of an answer that was cut short. That is none: what was asked may have been done. */
function dataOf(json: Record<string, unknown>): unknown {
  if (json.data === undefined || json.data === null) throw new TypeError('The answer is not whole.')
  return json.data
}

const post = (
  path: string,
  body: unknown,
  more: Pick<AuthRequestInit, 'signal' | 'workspace'> = {},
) =>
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
    const answer = await new Promise<Response>((resolve, reject) => {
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
      const form = new FormData()
      form.append('file', file)
      xhr.send(form)
    })
    if ('X-Tenant-Id' in headers) await letGoOfLostWorkspace(answer)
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
}

/** `live`: whether the owner allowed it to be live at once, where the name is in use. */
export const installTheme = (review: string, live: boolean): Promise<ChangedThemes> =>
  post('/install', { review, trust: true, live })

/** @param workspace the one it was reviewed in: where else it would be live is said for that one */
export const copyTheme = (
  review: string,
  live: boolean,
  workspace: string | null,
): Promise<ChangedThemes> => post('', { review, live }, { workspace })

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
