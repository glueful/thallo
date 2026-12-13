import { defineStore } from 'pinia'
import { ref } from 'vue'
import { useQueryCache } from '@pinia/colada'
import { fetchMyTenants, type TenantSummary } from '@/queries/tenants'
import type { PersistOptions } from '@/plugins/pinia-persist-plugin'

const tenantStoreOptions: { persist: PersistOptions } = {
  persist: {
    enabled: true,
    strategies: [{ key: 'thallo_tenant', storage: localStorage, paths: ['selectedUuid'] }],
  },
}

/** Asked before another workspace is picked by hand; false keeps the one that is selected. */
export type SwitchGuard = () => boolean | Promise<boolean>

export const useTenantStore = defineStore(
  'tenant',
  () => {
    const selectedUuid = ref<string | null>(null)
    const operatorMode = ref(false)
    const tenants = ref<TenantSummary[]>([])
    const loaded = ref(false)
    let inflight: Promise<void> | null = null
    let switchGuard: SwitchGuard | null = null

    function select(uuid: string): void {
      const changed = selectedUuid.value !== uuid
      operatorMode.value = false
      selectedUuid.value = uuid
      // Switching workspace changes the X-Tenant-Id header sent on every request, but the cached
      // queries still hold the previous workspace's data — so the UI would show stale data until a
      // hard reload. Invalidate the whole query cache so active views refetch for the new workspace.
      // Only on an actual change; re-selecting the current workspace is a no-op.
      if (changed) {
        useQueryCache().invalidateQueries()
      }
    }

    /** For the page on the screen (composables/useSwitchGuard.ts). Returns what takes the guard away. */
    function guardSwitch(guard: SwitchGuard): () => void {
      switchGuard = guard
      return () => {
        if (switchGuard === guard) switchGuard = null
      }
    }

    /** The user picks a workspace: as select(), once the page on the screen has nothing against it. */
    async function switchTo(uuid: string): Promise<void> {
      if (uuid !== selectedUuid.value && switchGuard && !(await switchGuard())) return
      select(uuid)
    }

    function clearSelection(): void {
      operatorMode.value = false
      selectedUuid.value = null
    }

    function setOperatorMode(enabled: boolean): void {
      operatorMode.value = enabled
    }

    async function load(): Promise<void> {
      try {
        tenants.value = await fetchMyTenants()
        if (!tenants.value.some((tenant) => tenant.uuid === selectedUuid.value)) {
          selectedUuid.value = tenants.value[0]?.uuid ?? null
        }
      } catch {
        tenants.value = []
        selectedUuid.value = null
      } finally {
        loaded.value = true
      }
    }

    function ensureLoaded(force = false): Promise<void> {
      if (loaded.value && !force) return Promise.resolve()
      inflight ??= load().finally(() => {
        inflight = null
      })
      return inflight
    }

    function reset(): void {
      operatorMode.value = false
      tenants.value = []
      selectedUuid.value = null
      loaded.value = false
      inflight = null
    }

    return {
      selectedUuid,
      operatorMode,
      tenants,
      loaded,
      select,
      guardSwitch,
      switchTo,
      clearSelection,
      setOperatorMode,
      ensureLoaded,
      reset,
    }
  },
  tenantStoreOptions,
)
