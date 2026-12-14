// A change of theme that was refused because it would hide content: goes on with the search until the list is
// complete, and holds that list and its owner's tick. What makes the change again is the caller's.
import { computed, onScopeDispose, ref, shallowRef } from 'vue'
import { ApiError } from '@/api/errors'
import {
  contentLossOf,
  continueContentLoss,
  fetchContentLoss,
  FIRST_ROWS,
  MOST_ROWS,
  placesIn,
  type ContentLoss,
} from '@/queries/contentLoss'

/** How often the change is made again by itself after one press. More than once is rare. */
const MOST_TRIES = 2

/** By what both have: a list may have been read further than the other. */
const isSameList = (a: ContentLoss, b: ContentLoss) => {
  const shown = ({ blocks, totals, rows }: ContentLoss) =>
    JSON.stringify([blocks, totals, rows.slice(0, Math.min(a.rows.length, b.rows.length))])
  return shown(a) === shown(b)
}

/**
 * @param makeAgain makes the change again, as it was asked for, with this confirmation: null where the search is
 *        gone and has to be started again, else of a complete one in which visitors lose nothing
 */
export function useContentLoss(makeAgain: (confirmation: string | null) => void) {
  const loss = shallowRef<ContentLoss | null>(null)
  /** "Hide these blocks from visitors": of the list that is shown, so another one clears it. */
  const hide = ref(false)
  /** What is different about this list, for whoever agreed to one before. */
  const note = ref('')
  /** Why it did not go on. */
  const problem = ref('')
  const isLoadingRows = ref(false)
  /** How many of the places were asked for. */
  const asked = ref(0)

  /** One for each change: what an earlier one is answered is of no interest any more. */
  let round = 0
  let request: AbortController | null = null
  let tries = 0
  let isGone = false
  let wasStartedAgain = false
  let agreedTo: ContentLoss | null = null

  /** What to send with the change; null where there is nothing to confirm, or nobody has yet. */
  const confirmation = computed(() =>
    loss.value?.complete && (!loss.value.asks || hide.value) ? loss.value.search : null,
  )
  /** The change cannot be made as things are. */
  const isWaiting = computed(() => loss.value !== null && confirmation.value === null)
  const isShown = computed(
    () => loss.value !== null && (isWaiting.value || loss.value.asks || problem.value !== ''),
  )
  const hasMore = computed(() => {
    if (!loss.value?.complete) return false
    const places = placesIn(loss.value)
    return asked.value < places && loss.value.rows_hidden < places
  })

  function stop(): void {
    request?.abort()
    request = null
    isLoadingRows.value = false
  }

  function clear(): void {
    round++
    stop()
    loss.value = null
    hide.value = false
    note.value = ''
    problem.value = ''
    isGone = false
    agreedTo = null
  }
  onScopeDispose(clear)

  /** Its owner asks for the change: what went before does not count any more. */
  function pressed(): void {
    tries = 0
    wasStartedAgain = false
    problem.value = ''
    if (hide.value) agreedTo = loss.value
  }

  /**
   * @param error what the change was refused with
   * @param from the `round()` in which it was asked for
   * @returns whether this takes care of it
   */
  function take(error: unknown, from: number): boolean {
    if (from !== round) return false
    const found = contentLossOf(error)
    if (found === null) {
      // Nothing is known then, and the change can be asked for again.
      if (isGone) clear()
      return false
    }
    show(found)
    if (!found.complete) void search()
    return true
  }

  function show(found: ContentLoss): void {
    stop()
    loss.value = found
    hide.value = false
    note.value = ''
    problem.value = ''
    isGone = false
    if (!found.complete) return
    asked.value = FIRST_ROWS
    if (found.asks) {
      if (agreedTo !== null) {
        note.value = isSameList(agreedTo, found)
          ? 'This list was made again after you ticked the box. Please check it and tick the box again.'
          : 'The list has changed since you ticked the box. Please check it and tick the box again.'
      }
      agreedTo = null
    } else if (tries++ < MOST_TRIES) {
      makeAgain(found.search)
    } else {
      problem.value =
        'Your content is being changed just now, so the theme was left as it was. Please try again.'
    }
  }

  async function search(): Promise<void> {
    const from = round
    problem.value = ''
    while (loss.value !== null && !loss.value.complete) {
      const mine = (request = new AbortController())
      try {
        const found = await continueContentLoss(loss.value.search, mine.signal)
        if (from !== round || mine.signal.aborted) return
        show(found)
      } catch (error) {
        if (from === round && !mine.signal.aborted) failed(error)
        return
      }
    }
  }

  function failed(error: unknown): void {
    const status = error instanceof ApiError ? error.status : 0
    if (status === 404 && !wasStartedAgain) {
      startAgain()
      return
    }
    isGone = status === 404
    problem.value = status === 0 ? 'The server did not answer.' : (error as ApiError).message
  }

  function startAgain(): void {
    wasStartedAgain = true
    isGone = true
    if (hide.value) agreedTo = loss.value
    hide.value = false
    problem.value = ''
    loss.value = { ...loss.value!, complete: false, progress: 0, rows: [] }
    makeAgain(null)
  }

  /** After a problem. */
  function tryAgain(): void {
    if (isGone) startAgain()
    else void search()
  }

  async function showAll(): Promise<void> {
    if (isLoadingRows.value) return
    const from = round
    const mine = (request = new AbortController())
    isLoadingRows.value = true
    problem.value = ''
    try {
      while (hasMore.value) {
        const { rows } = await fetchContentLoss(
          loss.value!.search,
          asked.value,
          MOST_ROWS,
          mine.signal,
        )
        if (from !== round || mine.signal.aborted) return
        loss.value = { ...loss.value!, rows: [...loss.value!.rows, ...rows] }
        asked.value += MOST_ROWS
      }
      isLoadingRows.value = false
    } catch (error) {
      if (from !== round || mine.signal.aborted) return
      isLoadingRows.value = false
      failed(error)
    }
  }

  return {
    loss,
    hide,
    note,
    problem,
    confirmation,
    isWaiting,
    isShown,
    hasMore,
    isLoadingRows,
    round: () => round,
    pressed,
    take,
    tryAgain,
    showAll,
    clear,
  }
}
