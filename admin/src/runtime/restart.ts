// Loads the admin again for another workspace (api/send.ts says why it is loaded again).
import type { RouteLocationNormalizedLoaded, Router } from 'vue-router'
import { useSessionStore } from '@/stores/session'

let router: Router | null = null

/** main.ts names the router: a store that imported it would import every page with it. */
export function restartWith(used: Router): void {
  router = used
}

/**
 * Where the same page is in the other workspace. A page about one thing (an entry, an order, a block type)
 * goes to the list that the thing is in, because the other workspace need not have it. For the same reason
 * what the address asks for after the `?` is left out, except on a page that shows the same in every
 * workspace (`meta.installWide`).
 */
export function placeIn(
  route: Pick<RouteLocationNormalizedLoaded, 'matched' | 'params' | 'fullPath' | 'meta'>,
  workspace: string | null,
  exists: (path: string) => boolean,
): string {
  if (route.meta.installWide) return route.fullPath
  const parts = (route.matched[route.matched.length - 1]?.path ?? '/').split('/').filter(Boolean)
  const kept: string[] = []
  for (const part of parts) {
    const param = /^:(\w+)/.exec(part)?.[1]
    if (param === undefined) kept.push(part)
    else if (param === 'type')
      kept.push(encodeURIComponent(String((route.params as Record<string, unknown>).type)))
    else if (kept[0] === 'workspaces' && workspace !== null) kept.push(workspace)
    else break
  }
  const path = `/${kept.join('/')}`
  return exists(path) ? path : '/'
}

/** As the path to restart at: the address as it is, or the one that is being opened. */
export const HERE = ''

let opening: string | null = null
/** The router's guard names the address while it waits: the router still has the one before. */
export function nowOpening(path: string | null): void {
  opening = path
}

/** @param path where to; without it, the place of this page in that workspace */
export async function restart(workspace: string | null, path?: string): Promise<void> {
  const session = useSessionStore()
  // A token that is only a moment old may not be stored yet.
  if (session.isAuthenticated) await session.persistNow()
  const route = router!.currentRoute.value
  const to =
    path === HERE
      ? (opening ?? route.fullPath)
      : (path ?? placeIn(route, workspace, (p) => router!.resolve(p).matched.length > 0))
  // A browser that keeps a page it left would show this one again, which cannot send anything any more.
  window.addEventListener('pageshow', (shown) => shown.persisted && window.location.reload())
  // With a hash the same address would be a jump within the page, which loads nothing.
  window.location.replace(router!.resolve(to).href.replace(/#.*$/, ''))
}

const NOTE = 'thallo:workspace-note'

/** Something to say once it is loaded. */
export function leaveNote(text: string): void {
  try {
    sessionStorage.setItem(NOTE, text)
  } catch {
    // without storage it is not said
  }
}

export function takeNote(): string | null {
  try {
    const text = sessionStorage.getItem(NOTE)
    sessionStorage.removeItem(NOTE)
    return text
  } catch {
    return null
  }
}
