import { onBeforeUnmount, ref, type Ref } from 'vue'
import { useTenantStore } from '@/stores/tenant'
import type { LeaveConfirm } from './useSectionState'

/**
 * `useUnsavedGuard` for switching the workspace: a page that would lose unsaved edits is asked before another
 * one is picked by hand. Render `switchConfirm` with UnsavedChangesModal, and answer with `resolveSwitch`.
 * A workspace that is lost (api/lostWorkspace.ts) is gone without a question: the page has to see to that.
 *
 * @param unsaved what has unsaved edits that the switch would lose, by name; nothing: it goes through
 */
export function useSwitchGuard(unsaved: () => string[]): {
  switchConfirm: Ref<LeaveConfirm>
  resolveSwitch: (leave: boolean) => void
} {
  const switchConfirm = ref<LeaveConfirm>({ open: false, sections: [] })
  let pending: ((leave: boolean) => void) | null = null

  function resolveSwitch(leave: boolean): void {
    const resolve = pending
    pending = null
    switchConfirm.value = { open: false, sections: [] }
    resolve?.(leave)
  }

  const release = useTenantStore().guardSwitch(() => {
    resolveSwitch(false) // a newer choice takes the place of one that still waits
    const sections = unsaved()
    if (sections.length === 0) return true
    return new Promise<boolean>((resolve) => {
      pending = resolve
      switchConfirm.value = { open: true, sections }
    })
  })
  onBeforeUnmount(() => {
    release()
    resolveSwitch(false)
  })

  return { switchConfirm, resolveSwitch }
}
