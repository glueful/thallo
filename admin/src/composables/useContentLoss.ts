// The content that a change of theme would hide: goes on with the search until the list is complete, and holds
// that list and its owner's tick. It begins with a change that was refused for it, or with the review of one that
// nobody has asked for yet. What makes the change, or the review, again is the caller's.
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

/** `old`: the list cannot be gone on with. `stopped`: it is complete, and the change did not get through. */
export type ContentLossStage = 'searching' | 'failed' | 'ready' | 'old' | 'stopped'

/** How it is spoken of: the button that its owner presses for the change, and what that would have done. */
interface Words {
  button: () => string
  done: 'saved' | 'changed'
}

/**
 * @param makeAgain makes the change again, exactly as it was asked for, with this confirmation: null where the
 *        search is gone and has to be started again, else of a complete one in which visitors lose nothing
 * @param ended the search has ended by itself, with a list to agree to or a problem; not told where it goes on
 */
export function useContentLoss(
  makeAgain: (confirmation: string | null) => void,
  ended: () => void = () => {},
  words: Words = { button: () => 'Save', done: 'saved' },
) {
  const loss = shallowRef<ContentLoss | null>(null)
  /** "Hide these blocks from visitors": of the list that is shown, so another one clears it. */
  const hide = ref(false)
  /** What is different about this list, for whoever agreed to one before. */
  const note = ref('')
  /** Why it did not go on. */
  const problem = ref('')
  const isLoadingRows = ref(false)
  /** The server has let go of the list. */
  const isOld = ref(false)
  /** How many of the places were asked for. */
  const asked = ref(0)

  /** One for each change: what an earlier one is answered is of no interest any more. */
  let round = 0
  let request: AbortController | null = null
  let tries = 0
  let isGone = false
  let wasStartedAgain = false
  let agreedTo: ContentLoss | null = null
  /** The change was asked for, so it is made where visitors turn out to lose nothing. */
  let isAskedFor = false
  /** What the search is started again by, once the server has let go of it. */
  let startSearch: () => void = () => {}

  /** What to send with the change; null where there is nothing to confirm, or nobody has yet. */
  const confirmation = computed(() =>
    loss.value?.complete && !isOld.value && (!loss.value.asks || hide.value)
      ? loss.value.search
      : null,
  )
  /** The change cannot be made as things are. */
  const isWaiting = computed(
    () => loss.value !== null && !isOld.value && confirmation.value === null,
  )
  /** null where there is nothing to show. */
  const stage = computed((): ContentLossStage | null => {
    if (loss.value === null) return null
    if (isOld.value) return 'old'
    if (!loss.value.complete) return problem.value === '' ? 'searching' : 'failed'
    if (loss.value.asks) return 'ready'
    return problem.value === '' ? null : 'stopped'
  })
  const hasMore = computed(() => {
    if (!loss.value?.complete || isOld.value) return false
    const places = placesIn(loss.value)
    return asked.value < places && loss.value.rows_hidden < places
  })

  function stop(): void {
    request?.abort()
    request = null
    isLoadingRows.value = false
  }

  /** Nothing goes on any more. What is shown stays, for whatever fades out with it. */
  function end(): void {
    round++
    stop()
  }

  function clear(): void {
    end()
    loss.value = null
    hide.value = false
    note.value = ''
    problem.value = ''
    isOld.value = false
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
    if (isOld.value) {
      const before = agreedTo
      clear()
      agreedTo = before
    }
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
    isAskedFor = true
    startSearch = () => makeAgain(null)
    show(found)
    if (!found.complete) void search()
    return true
  }

  /**
   * Of the review of a change: what went before ends, and nothing is changed until its owner asks for it.
   *
   * @param found what the review would hide; null: nothing
   * @param renew asks for a new review, which is then begun with: the search of this one is gone
   * @param isNext the review takes the place of one of the same change, whose list may have been agreed to
   */
  function begin(found: ContentLoss | null, renew: () => void, isNext = false): void {
    const before = isNext ? agreedTo : null
    if (!isNext) wasStartedAgain = false
    clear()
    if (found === null) return
    agreedTo = before
    isAskedFor = false
    startSearch = renew
    show(found)
    if (!found.complete) void search()
  }

  function show(found: ContentLoss): void {
    stop()
    loss.value = found
    hide.value = false
    note.value = ''
    problem.value = ''
    isGone = false
    isOld.value = false
    if (!found.complete) return
    asked.value = FIRST_ROWS
    if (found.asks) {
      if (agreedTo !== null) {
        note.value = isSameList(agreedTo, found)
          ? 'This list was made again after you ticked the box. Please check it and tick the box again.'
          : 'The list has changed since you ticked the box. Please check it and tick the box again.'
      }
      agreedTo = null
    } else if (!isAskedFor) {
      // Its owner has still to press the button, and finds nothing in the way then.
    } else if (tries++ < MOST_TRIES) {
      makeAgain(found.search)
    } else {
      problem.value = `Your content is being changed just now, so nothing was ${words.done}. Press ${words.button()} again.`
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
    if (from === round && stage.value !== null) ended()
  }

  const statusOf = (error: unknown) => (error instanceof ApiError ? error.status : 0)
  const reasonOf = (error: unknown) =>
    statusOf(error) === 0 ? 'The server did not answer.' : (error as ApiError).message

  function failed(error: unknown): void {
    const status = statusOf(error)
    if (status === 404 && !wasStartedAgain) {
      startAgain()
      return
    }
    isGone = status === 404
    problem.value = reasonOf(error)
    ended()
  }

  function startAgain(): void {
    wasStartedAgain = true
    isGone = true
    problem.value = ''
    loss.value = { ...loss.value!, complete: false, progress: 0, rows: [] }
    startSearch()
  }

  /** Nothing is made again for it: whoever only wanted to read the list did not ask for the change. */
  function becomeOld(): void {
    if (hide.value) agreedTo = loss.value
    hide.value = false
    note.value = ''
    isOld.value = true
    problem.value =
      `It can no longer be used, and nothing was ${words.done}. ` +
      `Press ${words.button()} for a new one.`
    ended()
  }

  /** After a search that failed. */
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
      if (statusOf(error) === 404) becomeOld()
      else problem.value = reasonOf(error)
    }
  }

  return {
    loss,
    hide,
    note,
    problem,
    confirmation,
    isWaiting,
    stage,
    hasMore,
    isLoadingRows,
    round: () => round,
    pressed,
    take,
    begin,
    tryAgain,
    showAll,
    end,
    clear,
  }
}

export type ContentLossState = ReturnType<typeof useContentLoss>
