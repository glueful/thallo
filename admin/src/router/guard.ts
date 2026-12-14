import { useQueryCache } from '@pinia/colada'
import type { RouteLocationNormalized, RouteLocationRaw } from 'vue-router'
import { runtimeConfig } from '@/runtime/config'
import { useSessionStore } from '@/stores/session'
import { useCapabilitiesStore } from '@/stores/capabilities'
import { useTenantStore } from '@/stores/tenant'
import { isPageClosed, never } from '@/api/send'
import { nowOpening } from '@/runtime/restart'

/** A list of workspaces that does not come keeps nobody out. */
const PATIENCE = 5_000
/** The wait ran out, and the list is still to come. */
let isLate = false

/**
 * A page asks for its data as soon as it opens, and has to name the workspace then. Null where that is known:
 * always but for the first page after signing in, or for a browser that has not been here before.
 */
function workspaceSettled(to: RouteLocationNormalized): Promise<void> | null {
  const tenant = useTenantStore()
  if (tenant.isSettled) return null
  nowOpening(to.fullPath)
  let late: ReturnType<typeof setTimeout>
  const list = tenant.ensureLoaded()
  return Promise.race([
    list,
    new Promise<void>((resolve) => {
      late = setTimeout(() => {
        if (!isLate) void list.then(readAgain)
        isLate = true
        resolve()
      }, PATIENCE)
    }),
  ]).then(() => {
    clearTimeout(late)
    if (isPageClosed()) return never() // the admin is being loaded again, at this address
    nowOpening(null)
  })
}

/** A page was opened without its workspace. Now that it is known, what it asked for is asked again. */
function readAgain(): void {
  isLate = false
  if (useTenantStore().selectedUuid !== null && !isPageClosed())
    useQueryCache()
      .invalidateQueries()
      .catch(() => {}) // each query holds its own error, and its page shows it
}

declare module 'vue-router' {
  interface RouteMeta {
    // Protected pages opt in via definePage({ meta: { requiresAuth: true } }).
    requiresAuth?: boolean
    /**
     * Capability id (e.g. 'thallo.forms') that must be enabled for this route to be reachable.
     *
     * **Important:** a `requiresCapability` route should also set `requiresAuth: true`.
     * The capability gate only runs when the user is authenticated
     * (`cap !== undefined && session.isAuthenticated`), so a cap-gated route
     * without `requiresAuth` would be reachable while logged out — the guard
     * would skip the capability check entirely and return `true`.
     */
    requiresCapability?: string
    /** The page wants the whole width: the layout collapses the sidebar while it is shown. */
    collapseSidebar?: boolean
    /** It shows the same in every workspace: switching leaves the address as it is, with its query. */
    installWide?: boolean
  }
}

/**
 * Global navigation guard, extracted as a pure function so it can be unit-tested without a router.
 *
 * Order matters: the install gate runs first (a fresh instance has no admin to authenticate
 * against, so everything funnels to /setup), then the auth gate, then the capability gate. A page behind
 * the sign-in also waits until the selected workspace is known.
 *
 * Returns `true` to allow navigation, a redirect target, or a Promise of either.
 * The install + auth branches are synchronous; only waiting for the workspace and the capability return a
 * Promise.
 */
export function installAndAuthGuard(
  to: RouteLocationNormalized,
): true | RouteLocationRaw | Promise<true | RouteLocationRaw> {
  // (1) Install gate. Until setup has run, force everything to /setup; once installed, /setup is inert.
  if (!runtimeConfig.installed && to.path !== '/setup') return { path: '/setup' }
  if (runtimeConfig.installed && to.path === '/setup') return { path: '/login' }

  // (2) Auth gate. Protected pages opt in via meta.requiresAuth; /login bounces home when signed in.
  const session = useSessionStore()
  const signIn = { path: '/login', query: { redirect: to.fullPath } }
  if (to.meta.requiresAuth && !session.isAuthenticated) return signIn
  if (to.path === '/login' && session.isAuthenticated) return { path: '/' }

  if (to.meta.requiresAuth) {
    const settled = workspaceSettled(to)
    // The session may turn out to have ended.
    if (settled) return settled.then(() => (session.isAuthenticated ? capabilityGate(to) : signIn))
  }
  return capabilityGate(to)
}

function capabilityGate(
  to: RouteLocationNormalized,
): true | RouteLocationRaw | Promise<true | RouteLocationRaw> {
  const session = useSessionStore()

  // (3) Capability gate: a disabled pack's route is unreachable by direct URL.
  //     It returns a Promise.
  //
  //     "Unknown" is never treated as "disabled": the redirect fires only when discovery
  //     genuinely SUCCEEDED (`ready`) and the capability is absent. On `error` the route is
  //     allowed to resolve — the layout's capability boundary renders a Retry panel instead
  //     of the page, and the real feature endpoints stay authorized server-side — so a
  //     transient discovery failure can't masquerade as "this pack doesn't exist".
  const cap = to.meta.requiresCapability
  if (cap !== undefined && session.isAuthenticated) {
    const caps = useCapabilitiesStore()
    return caps.ensureLoaded().then((): true | RouteLocationRaw => {
      if (caps.status === 'error') return true
      return caps.isEnabled(cap) ? true : { path: '/' }
    })
  }

  return true
}
