import { defineStore } from 'pinia'
import { computed, nextTick, ref } from 'vue'
import { useQueryCache } from '@pinia/colada'
import { ApiError } from '@/api/errors'
import { closePage, never, writesAnswered } from '@/api/send'
import { unsaved } from '@/composables/useUnsaved'
import { fetchMyTenants, type TenantSummary } from '@/queries/tenants'
import { HERE, leaveNote, restart } from '@/runtime/restart'
import type { PersistOptions } from '@/plugins/pinia-persist-plugin'

const tenantStoreOptions: { persist: PersistOptions } = {
  persist: {
    enabled: true,
    strategies: [
      { key: 'thallo_tenant', storage: localStorage, paths: ['selectedUuid', 'isAlone'] },
    ],
  },
}

export const useTenantStore = defineStore(
  'tenant',
  () => {
    /**
     * The workspace that every request names. Once a page is shown it stays what it is: another one is
     * selected with switchTo(), which loads the admin again.
     */
    const selectedUuid = ref<string | null>(null)
    const operatorMode = ref(false)
    const tenants = ref<TenantSummary[]>([])
    const loaded = ref(false)
    /** The last list was empty: a site without workspaces, whose pages need not wait for the next one. */
    const isAlone = ref(false)
    /** What a request has to name is known: before that a page would ask for nobody's workspace. */
    const isSettled = computed(() => loaded.value || selectedUuid.value !== null || isAlone.value)
    /** Set while the user may not open the selected workspace any more, and a page of it is shown. */
    const lost = ref<{ name?: string } | null>(null)
    /** The server took the user for nobody in the selected workspace: they have to pick another. */
    const isRefused = ref(false)
    /** The names of what has unsaved edits, while the user is asked whether to switch all the same. */
    const question = ref<string[] | null>(null)
    let inflight: Promise<void> | null = null
    let answer: ((leave: boolean) => void) | null = null
    /** Counts what the user picked: an older choice that still waits for something is dropped. */
    let choice = 0
    let isLeaving = false
    /** The first workspace that was selected since the admin was loaded. It outlives a sign-out. */
    let shown: string | null = null

    const nameOf = (uuid: string | null) =>
      tenants.value.find((tenant) => tenant.uuid === uuid)?.name

    /** Only where no page of a workspace is on the screen (after signup). Otherwise: switchTo(). */
    function select(uuid: string): void {
      operatorMode.value = false
      selectedUuid.value = uuid
      void useQueryCache().invalidateQueries()
    }

    function answerQuestion(leave: boolean): void {
      const resolve = answer
      answer = null
      question.value = null
      resolve?.(leave)
    }

    function mayLeave(): Promise<boolean> {
      const names = unsaved()
      if (names.length === 0) return Promise.resolve(true)
      return new Promise((resolve) => {
        answer = resolve
        question.value = names
      })
    }

    async function leave(uuid: string | null, path?: string): Promise<void> {
      isLeaving = true
      closePage()
      operatorMode.value = false
      lost.value = null
      selectedUuid.value = uuid
      await nextTick() // it is stored by then
      await restart(uuid, path)
      return never()
    }

    /**
     * The user picks another workspace. Resolves only if they stay in this one; otherwise the admin is
     * loaded again, at `path` or at the place of this page in that workspace.
     */
    async function switchTo(uuid: string, path?: string): Promise<void> {
      const mine = ++choice
      answerQuestion(false)
      if (uuid === selectedUuid.value) {
        operatorMode.value = false
        return
      }
      const isAsked = unsaved().length > 0
      if (!(await mayLeave()) || mine !== choice) return
      await writesAnswered()
      if (mine !== choice || isLeaving) return
      // A save that was under way and failed has left its edits.
      if (!isAsked && (!(await mayLeave()) || mine !== choice)) return
      await leave(uuid, path)
    }

    /** From a workspace that is lost to the first that is left, without its edits. */
    function leaveLost(): Promise<void> {
      choice++
      return leave(tenants.value[0]?.uuid ?? null)
    }

    /**
     * The selected workspace is not among the user's any more. Only while the admin is being loaded is the
     * next one opened right away: later on something may be typed, on a page that does not say so.
     */
    async function lose(name: string | undefined, isLoading: boolean): Promise<void> {
      const of = selectedUuid.value
      await writesAnswered()
      if (isLeaving || of !== selectedUuid.value) return
      if (!isLoading || unsaved().length > 0) {
        lost.value = { name }
        return
      }
      const next = tenants.value[0]
      leaveNote(
        `You no longer have access to ${name ? `the workspace “${name}”` : 'the workspace you were in'}.` +
          (next ? ` You are in “${next.name}” now.` : ''),
      )
      await leaveLost()
    }

    function setOperatorMode(enabled: boolean): void {
      operatorMode.value = enabled
    }

    async function load(): Promise<void> {
      const isLoading = !loaded.value
      let mine: TenantSummary[]
      try {
        mine = await fetchMyTenants()
      } catch (error) {
        // Not known is not lost: what is on the screen is of the selected one. Without workspaces
        // (the address does not exist) there is none.
        if (error instanceof ApiError && error.status === 404) {
          selectedUuid.value = null
          isAlone.value = true
        }
        return
      } finally {
        loaded.value = true
      }
      const name = nameOf(selectedUuid.value) ?? lost.value?.name
      tenants.value = mine
      isAlone.value = mine.length === 0
      if (isAlone.value) {
        // There is no other one to go to, and the site may still be theirs (one workspace, and no member of
        // it). What is on the screen stays of the one it was read for.
        if (isLoading) selectedUuid.value = null
        return
      }
      selectedUuid.value ??= mine[0]!.uuid
      if (!mine.some((tenant) => tenant.uuid === selectedUuid.value)) {
        void lose(name, isLoading)
        return
      }
      lost.value = null
      shown ??= selectedUuid.value
      // Signed out of one workspace and in to another: what was read for the first is still in memory.
      if (shown !== selectedUuid.value && !isLeaving) void leave(selectedUuid.value, HERE)
    }

    function ensureLoaded(force = false): Promise<void> {
      if (loaded.value && !force) return Promise.resolve()
      inflight ??= load().finally(() => {
        inflight = null
      })
      return inflight
    }

    /** After a 403 that was about the workspace itself, though it is on the list: an operator's is. */
    async function refuse(): Promise<void> {
      await ensureLoaded(true)
      if (lost.value === null && tenants.value.length > 1) isRefused.value = true
    }

    function reset(): void {
      choice++
      answerQuestion(false)
      operatorMode.value = false
      tenants.value = []
      selectedUuid.value = null
      lost.value = null
      isRefused.value = false
      isAlone.value = false
      loaded.value = false
      inflight = null
    }

    return {
      selectedUuid,
      operatorMode,
      tenants,
      loaded,
      isAlone,
      isSettled,
      lost,
      isRefused,
      question,
      select,
      answerQuestion,
      switchTo,
      leaveLost,
      setOperatorMode,
      ensureLoaded,
      refuse,
      reset,
    }
  },
  tenantStoreOptions,
)
