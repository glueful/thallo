/**
 * After a 403 to a request that named a workspace: the user may not open that one any more, so it is let go
 * and chosen again. Not when it was the themes that were refused (`forbidden`, which only the theme routes
 * say, after the workspace was accepted): letting a good workspace go would send the next save elsewhere.
 */
export async function letGoOfLostWorkspace(response: Response): Promise<void> {
  if (response.status !== 403) return
  const body = (await response
    .clone()
    .json()
    .catch(() => null)) as { error?: { details?: { reason?: unknown } | null } } | null
  if (body?.error?.details?.reason === 'forbidden') return
  let tenant: ReturnType<(typeof import('@/stores/tenant'))['useTenantStore']>
  try {
    const { useTenantStore } = await import('@/stores/tenant')
    tenant = useTenantStore()
  } catch {
    return // before Pinia is installed there is none to let go of
  }
  tenant.clearSelection()
  await tenant.ensureLoaded(true)
  window.dispatchEvent(new CustomEvent('tenant-switch-required'))
}
