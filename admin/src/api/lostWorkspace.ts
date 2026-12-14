/**
 * What the server says where the selected workspace is not the user's to open, and not only something in it:
 * core's AdminTenantBindingMiddleware and glueful/tenancy's TenantMiddleware. It has no code for it.
 */
const NOT_THEIRS = /\bselected workspace\b|^Access to this tenant\b/

/**
 * After a 403 to a request that named a workspace the user may have lost it, so the list of theirs is read
 * again; the store goes on from there (stores/tenant.ts). Not when it was the themes that were refused
 * (`forbidden`, which only the theme routes say, after the workspace was accepted).
 */
export async function checkWorkspace(response: Response): Promise<void> {
  if (response.status !== 403) return
  const body = (await response
    .clone()
    .json()
    .catch(() => null)) as {
    message?: unknown
    error?: { details?: { reason?: unknown } | null }
  } | null
  if (body?.error?.details?.reason === 'forbidden') return
  try {
    const { useTenantStore } = await import('@/stores/tenant')
    // Not waited for: the request for the list may be the one that was refused.
    const tenant = useTenantStore()
    if (NOT_THEIRS.test(String(body?.message ?? ''))) void tenant.refuse()
    else void tenant.ensureLoaded(true)
  } catch {
    // before Pinia is installed there is none to lose
  }
}
