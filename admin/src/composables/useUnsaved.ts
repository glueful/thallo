import { onScopeDispose, toValue, type MaybeRefOrGetter } from 'vue'

const sources = new Set<() => string[]>()

/** What the page on the screen has unsaved edits in, by name. */
export const unsaved = (): string[] => [...new Set([...sources].flatMap((names) => names()))]

/** `useUnsaved` for a page that has several things to name. */
export function useUnsavedNames(names: () => string[]): void {
  sources.add(names)
  onScopeDispose(() => sources.delete(names))
}

/**
 * Says that a page has unsaved edits, for as long as it is mounted: the admin asks before another workspace
 * is selected, and where a workspace is lost it leaves them on the screen. A page without it is loaded
 * again for the other workspace without a question; its edits never reach that one either way.
 */
export function useUnsaved(name: MaybeRefOrGetter<string>, isUnsaved: () => boolean): void {
  useUnsavedNames(() => (isUnsaved() ? [toValue(name)] : []))
}

/**
 * `useUnsaved` for a form that does not know by itself whether it was edited: it was, once it is not what
 * it was when `kept()` was last called. Before that (nothing is loaded yet) it was not.
 *
 * @param form null while it is not on the screen
 */
export function useUnsavedForm(name: MaybeRefOrGetter<string>, form: () => unknown) {
  const now = () => JSON.stringify(form())
  let stored: string | null = null
  const isEdited = () => stored !== null && form() !== null && now() !== stored
  useUnsaved(name, isEdited)
  return {
    now,
    isEdited,
    /** @param what `now()` from when it was sent: what is typed during a save is not saved by it */
    kept: (what = now()): void => {
      stored = what
    },
  }
}
