import { useRouter } from 'vue-router'
import { useTenancyAccessStore } from '@/stores/tenancyAccess'
import { useTenantStore } from '@/stores/tenant'

export function useTenantTarget() {
  const router = useRouter()
  const tenant = useTenantStore()
  const access = useTenancyAccessStore()

  /**
   * Whether the user may open this workspace. Where another one is selected the admin is loaded again, at
   * `path`, for this one: the promise then stays open, and it is false only if the user stays after all.
   */
  async function ensureTargetSelected(uuid: string, path?: string): Promise<boolean> {
    await tenant.ensureLoaded()
    if (!tenant.tenants.some((candidate) => candidate.uuid === uuid)) return false
    if (tenant.selectedUuid !== uuid) await tenant.switchTo(uuid, path)
    if (tenant.selectedUuid !== uuid) return false
    await access.refresh()
    return true
  }

  async function selectThenNavigate(uuid: string, section: 'domains' | 'members'): Promise<void> {
    const path = `/workspaces/${uuid}/${section}`
    if (await ensureTargetSelected(uuid, path)) await router.push(path)
  }

  return { ensureTargetSelected, selectThenNavigate }
}
