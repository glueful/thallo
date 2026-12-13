import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { toApiError } from '@/api/errors'
import { core } from '@/api/client'
import { decryptData, encryptData, type PersistOptions } from '@/plugins/pinia-persist-plugin'

export interface SessionUser {
  uuid: string
  email: string
}

// Glueful auth is COOKIELESS: login returns the access + refresh tokens in the JSON body, and the
// refresh endpoint expects the refresh token in the request BODY (there is no httpOnly cookie). So
// we hold BOTH tokens client-side and send the access token as a Bearer header and the refresh
// token in the refresh body. These auth routes live OUTSIDE the typed /v1/admin surface, so they go
// through the `core` openapi-fetch client (baseUrl '', full spec paths) — typed, no hand-written
// path strings to drift.

// Encrypted-localStorage persistence (maintainer's accepted tradeoff). The access + refresh tokens
// and user are persisted; everything else is derived. Because the backend is cookieless, the
// refresh token lives here too — client-side encryption-at-rest is obfuscation, not secrecy, so
// short token lifetimes + rotation are the real defense. The router guard always re-checks
// isAuthenticated, so restore is best-effort.
//
// SECURITY DECISION (accepted risk, v1). localStorage tokens mean an XSS can steal credentials,
// including the durable refresh token.
//   Reason:     Thallo admin uses Glueful's cookieless token flow (tokens returned in the JSON body,
//               refresh sent in the request body). A real fix needs framework-level httpOnly
//               refresh-cookie support — it cannot be done as a SPA-only patch, and half-measures
//               (encrypting localStorage "harder", or moving only the access token to memory while
//               the refresh token stays persisted) do not change the threat model, so we don't.
//   Mitigation: prioritize XSS prevention, keep access-token lifetime short, rotate refresh tokens,
//               and never log tokens.
//   Future:     design a framework auth mode for an httpOnly refresh cookie + in-memory access token.
//
// Declared as a named const (not a fresh object literal at the defineStore call site) so the
// `persist` key — contributed by the pinia-persist-plugin module augmentation — passes the
// options type structurally without tripping an excess-property check.
// Single source of truth for the persisted-session storage key — the persist strategy and
// clear()'s deterministic purge must never drift apart.
export const SESSION_PERSIST_KEY = 'thallo_session'
export const SESSION_PERSIST_SECRET: string =
  import.meta.env.VITE_ADMIN_PERSIST_SECRET ?? 'thallo-admin-dev'

const sessionStoreOptions: { persist: PersistOptions } = {
  persist: {
    enabled: true,
    strategies: [
      {
        key: SESSION_PERSIST_KEY,
        storage: localStorage,
        encrypt: { secret: SESSION_PERSIST_SECRET },
        mergeStrategy: 'shallow',
        debounce: 100,
      },
    ],
  },
}

// Pull the token fields out of an auth response, tolerating either the framework's success envelope
// ({ data: { access_token, ... } }, used by login) or a flat DTO body (used by refresh-token).
function readAuthBody(json: unknown): {
  access: string | null
  refresh: string | null
  user: SessionUser | null
} {
  const root = (json ?? {}) as { data?: unknown }
  const body = (root.data ?? json ?? {}) as {
    access_token?: unknown
    refresh_token?: unknown
    user?: unknown
  }
  return {
    access: typeof body.access_token === 'string' ? body.access_token : null,
    refresh: typeof body.refresh_token === 'string' ? body.refresh_token : null,
    user: (body.user ?? null) as SessionUser | null,
  }
}

/** What login returns when the account has two-factor on: complete it with completeTwoFactor(). */
export interface TwoFactorChallenge {
  token: string
  expiresIn: number
  deliveredTo: string
}

function readChallenge(json: unknown): TwoFactorChallenge | null {
  const root = (json ?? {}) as { data?: unknown }
  const body = (root.data ?? json ?? {}) as {
    two_factor_required?: unknown
    challenge_token?: unknown
    expires_in?: unknown
    delivered_to?: unknown
  }
  if (body.two_factor_required !== true || typeof body.challenge_token !== 'string') return null
  return {
    token: body.challenge_token,
    expiresIn: typeof body.expires_in === 'number' ? body.expires_in : 0,
    deliveredTo: typeof body.delivered_to === 'string' ? body.delivered_to : '',
  }
}

// SEVERAL TABS, ONE SESSION. Every admin tab holds its own copy of the tokens, and refresh tokens are
// one-time: presenting a used one makes the framework revoke the whole session (replay protection),
// which signed every tab out about every access-token lifetime. So (1) a refresh runs under a lock
// shared by the tabs (Web Locks), (2) inside it a tab first checks whether another tab has already
// rotated the token, and adopts that pair instead of replaying its own, (3) a rotated pair is saved
// before the lock is released, not on the persist plugin's debounce, and (4) a tab takes up a pair
// another tab saves (the `storage` event), so it is never left holding a used token.
const REFRESH_LOCK = 'thallo-session-refresh'

interface PersistedSession {
  accessToken: string | null
  refreshToken: string | null
  user: SessionUser | null
}

async function readPersistedSession(raw?: string | null): Promise<PersistedSession | null> {
  try {
    const blob = raw === undefined ? localStorage.getItem(SESSION_PERSIST_KEY) : raw
    if (blob === null || blob === '') return null
    const state = JSON.parse(await decryptData(blob, SESSION_PERSIST_SECRET)) as PersistedSession
    return typeof state === 'object' && state !== null ? state : null
  } catch {
    return null
  }
}

/** Runs `work` while no other tab of this origin is refreshing; alone where Web Locks are missing. */
function withRefreshLock<T>(work: () => Promise<T>): Promise<T> {
  const locks = typeof navigator === 'undefined' ? undefined : navigator.locks
  return locks ? (locks.request(REFRESH_LOCK, work) as Promise<T>) : work()
}

export const useSessionStore = defineStore(
  'session',
  () => {
    const accessToken = ref<string | null>(null)
    const refreshToken = ref<string | null>(null)
    const user = ref<SessionUser | null>(null)
    const isAuthenticated = computed(() => accessToken.value !== null)

    function setSession(access: string, refresh: string | null, u: SessionUser) {
      accessToken.value = access
      refreshToken.value = refresh
      user.value = u
    }
    function clear() {
      accessToken.value = null
      refreshToken.value = null
      user.value = null

      // Purge the persisted token snapshot DETERMINISTICALLY. The persist plugin only
      // re-serializes the nulled state on a 100ms debounce — a tab closed (or hard-navigated)
      // inside that window would leave the PRE-logout blob, access + refresh token included,
      // restorable on the next visit. `removeItem` is synchronous and cannot lose that race.
      // The plugin's trailing debounced write then recreates the key holding encrypted NULLS
      // (harmless, but it reads as residual token data in devtools), so a second sweep after
      // the debounce window keeps storage genuinely empty. Tokens are unrecoverable from the
      // synchronous removal onward regardless of what happens to the timer.
      purgePersistedSession()
      setTimeout(purgePersistedSession, 250)

      // Drop the previous user's capability set so the next account reloads its own (lazy import
      // avoids a store<->store cycle). NOT called on token refresh — only on identity changes.
      void import('@/stores/capabilities').then((m) => m.useCapabilitiesStore().reset())
      void import('@/stores/tenant').then((m) => m.useTenantStore().reset())
      void import('@/stores/tenancyAccess').then((m) => m.useTenancyAccessStore().reset())
    }

    function purgePersistedSession(): void {
      try {
        localStorage.removeItem(SESSION_PERSIST_KEY)
      } catch {
        // storage unavailable (privacy mode) — nothing was persisted to purge
      }
    }

    // Resolves null once signed in, or with the challenge when the account has two-factor on:
    // the caller asks for the emailed code and passes it to completeTwoFactor().
    async function login(email: string, password: string): Promise<TwoFactorChallenge | null> {
      // The endpoint accepts username OR email in the `username` field.
      const { data, error, response } = await core.POST('/v1/auth/login', {
        body: { username: email, password },
      })
      // Surface the backend's own message (toApiError falls back to a cause-neutral generic only
      // when the response carries none); login.vue adds the "Sign in failed" title.
      if (error) throw toApiError(error, response)
      const challenge = readChallenge(data)
      if (challenge !== null) return challenge
      await startSession(data)
      return null
    }

    // The second step of a two-factor login: the challenge token plus the emailed code return the
    // same session a plain login does.
    async function completeTwoFactor(challengeToken: string, code: string): Promise<void> {
      const { data, error, response } = await core.POST('/v1/2fa/verify', {
        body: { challenge_token: challengeToken, code } as never,
      })
      if (error) throw toApiError(error, response)
      await startSession(data)
    }

    async function startSession(data: unknown): Promise<void> {
      const { access, refresh, user: u } = readAuthBody(data)
      if (access === null || u === null) throw new Error('Malformed login response.')
      setSession(access, refresh, u)
      // New identity → force the capability set to reload for this user on the next guard check.
      const { useCapabilitiesStore } = await import('@/stores/capabilities')
      useCapabilitiesStore().reset()
      const { useTenantStore } = await import('@/stores/tenant')
      useTenantStore().reset()
      const { useTenancyAccessStore } = await import('@/stores/tenancyAccess')
      useTenancyAccessStore().reset()
    }

    // Mint a fresh access token by POSTing the stored refresh token in the body (no cookie). Refresh
    // tokens are one-time/rotating, so the response carries a NEW refresh token we must store for
    // next time. Returns true on success, false otherwise.
    async function refresh(): Promise<boolean> {
      const token = refreshToken.value
      if (token === null || token === '') return false
      return withRefreshLock(async () => {
        // Another tab rotated this token while we waited (or before): take its pair, never replay.
        const saved = await readPersistedSession()
        if (adopt(saved, token)) return true
        try {
          const { data, error } = await core.POST('/v1/auth/refresh-token', {
            body: { refresh_token: refreshToken.value ?? token },
          })
          if (error || data === undefined) return false
          const { access, refresh: nextRefresh, user: u } = readAuthBody(data)
          if (access === null) return false
          accessToken.value = access
          if (nextRefresh !== null) refreshToken.value = nextRefresh
          if (u !== null) user.value = u
          await persistNow()
          return true
        } catch {
          return false
        }
      })
    }

    /** Takes a saved pair whose refresh token differs from `stale`; false when there is none. */
    function adopt(saved: PersistedSession | null, stale: string | null): boolean {
      const next = saved?.refreshToken
      if (typeof next !== 'string' || next === '' || next === stale) return false
      if (typeof saved?.accessToken !== 'string' || saved.accessToken === '') return false
      if (refreshToken.value !== next) refreshToken.value = next
      if (accessToken.value !== saved.accessToken) accessToken.value = saved.accessToken
      if (saved.user !== null && saved.user?.uuid !== user.value?.uuid) user.value = saved.user
      return true
    }

    /** Saves the pair now, for the other tabs; the persist plugin's own write is debounced. */
    async function persistNow(): Promise<void> {
      try {
        const state: PersistedSession = {
          accessToken: accessToken.value,
          refreshToken: refreshToken.value,
          user: user.value,
        }
        localStorage.setItem(
          SESSION_PERSIST_KEY,
          await encryptData(JSON.stringify(state), SESSION_PERSIST_SECRET),
        )
      } catch {
        // storage unavailable (privacy mode): this tab keeps the pair in memory
      }
    }

    // Another tab saved a pair: take it up while this tab is signed in to the same account.
    if (typeof window !== 'undefined') {
      window.addEventListener('storage', (event) => {
        if (event.key !== SESSION_PERSIST_KEY || !event.newValue || refreshToken.value === null) {
          return
        }
        void readPersistedSession(event.newValue).then((saved) => {
          if (saved?.user?.uuid !== undefined && saved.user.uuid !== user.value?.uuid) return
          adopt(saved, refreshToken.value)
        })
      })
    }

    async function logout(): Promise<void> {
      try {
        // The core client attaches the Bearer; the server identifies the session to terminate from it.
        await core.POST('/v1/auth/logout', {})
      } finally {
        clear()
      }
    }

    return {
      accessToken,
      refreshToken,
      user,
      isAuthenticated,
      setSession,
      clear,
      login,
      completeTwoFactor,
      refresh,
      persistNow,
      logout,
    }
  },
  sessionStoreOptions,
)
