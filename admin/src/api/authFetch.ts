import { ApiError, responseError } from './errors'
import { letGoOfLostWorkspace } from './lostWorkspace'
import { useSessionStore } from '@/stores/session'

type TenantStore = ReturnType<(typeof import('@/stores/tenant'))['useTenantStore']>

async function tenantStore(): Promise<TenantStore | null> {
  try {
    const { useTenantStore } = await import('@/stores/tenant')
    return useTenantStore()
  } catch {
    // Some pre-app/bootstrap callers run before Pinia is installed. They retain the legacy request.
    return null
  }
}

/** Who asks, and for which workspace: what every request outside the typed client has to carry. */
export async function authHeaders(): Promise<Record<string, string>> {
  const token = useSessionStore().accessToken
  const tenant = await tenantStore()
  const headers: Record<string, string> = {}
  if (token) headers.authorization = `Bearer ${token}`
  if (tenant?.selectedUuid) {
    headers['X-Tenant-Id'] = tenant.selectedUuid
    if (tenant.operatorMode) headers['X-Tenant-Operator-Mode'] = '1'
  }
  return headers
}

export interface AuthRequestInit extends RequestInit {
  /**
   * The workspace that what is sent came from; null: a site that has none. With another one selected by
   * now it is not sent. Left out, a request is for whichever workspace is selected.
   */
  workspace?: string | null
}

/** authFetch for an answer that is not JSON (a file): the Response itself, or an ApiError. */
export async function authRequest(
  path: string,
  { workspace, ...init }: AuthRequestInit = {},
): Promise<Response> {
  const headers: Record<string, string> = {
    'content-type': 'application/json',
    ...(await authHeaders()),
  }
  if (workspace !== undefined && workspace !== (headers['X-Tenant-Id'] ?? null)) {
    throw new ApiError('The workspace changed, so nothing was sent.', 409, {}, null)
  }
  const res = await fetch(path, {
    ...init,
    headers: { ...headers, ...(init.headers as Record<string, string> | undefined) },
  })
  if (!res.ok) {
    if ('X-Tenant-Id' in headers) await letGoOfLostWorkspace(res)
    throw await responseError(res, 'Request failed.')
  }
  return res
}

// Authenticated, same-origin fetch for endpoints that aren't in the generated OpenAPI schema yet
// (or whose responses are untyped in the spec). `path` is the FULL same-origin path — callers
// prefix runtimeConfig.apiBase for /v1/admin routes, or pass a root path like '/i18n/locales'.
// Attaches the Bearer from the session store and normalizes failures into an ApiError. Regenerate
// the spec to move these onto the typed client later.
export async function authFetch(
  path: string,
  init: AuthRequestInit = {},
): Promise<Record<string, unknown>> {
  const res = await authRequest(path, init)
  return (await res.json().catch(() => ({}))) as Record<string, unknown>
}
