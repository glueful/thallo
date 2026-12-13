// A change to the themes, as its owner confirms it: the review on the screen, and what came of confirming
// it. What is sent is always the token of THAT review, so nothing is approved that was not shown.
import { computed, onScopeDispose, ref, shallowRef } from 'vue'
import { themeRefusal, type ChangedThemes, type ThemeReview } from '@/queries/themes'
import { isLost, isOfExisting, liveOn } from '@/utils/themeReview'
import { useThemeOutcome } from './useThemeOutcome'

/** @param onTaken somebody else was first, with the name or with the change: the list of themes is out of date */
export function useThemeConfirmation(onTaken: () => void) {
  const review = shallowRef<ThemeReview | null>(null)
  /** "Make it live on: …": for the name it was ticked for, so a new review clears it. */
  const live = ref(false)
  /** Why the last confirmation changed nothing, or that it is not known whether it did. */
  const message = ref('')
  const list = ref<string[]>([])
  const confirming = ref(false)
  /** An answer to a confirmation never came: the theme may be there. */
  const unsure = ref(false)
  /** Somebody else did it already, to a theme that was there: the same confirmation changes nothing. */
  const isDone = ref(false)

  // The page can be left while a change is made. Nobody is there then to say how it ended, so this does.
  const outcome = useThemeOutcome()
  let isLeft = false
  onScopeDispose(() => (isLeft = true))

  const mayBeConfirmed = computed(
    () => review.value?.installable === true && (liveOn(review.value).length === 0 || live.value),
  )

  function say(text = '', rows: string[] = []): void {
    message.value = text
    list.value = rows
  }

  function show(next: ThemeReview | null, why = ''): void {
    review.value = next
    live.value = false
    isDone.value = false
    say(why)
    // With a reason, it takes the place of one whose name was free.
    if (why !== '' && next !== null && next.taken !== null) onTaken()
  }

  /**
   * @returns what was made; 'changed' when a new review is on the screen; 'again' when one has to be asked
   *          for; null when the same one can be confirmed again, or when the page was left
   */
  async function confirm<T extends ChangedThemes>(
    send: (token: string, live: boolean) => Promise<T>,
  ): Promise<T | 'changed' | 'again' | null> {
    if (confirming.value || !mayBeConfirmed.value) return null
    const confirmed = review.value!
    confirming.value = true
    say()
    try {
      const made = await send(confirmed.token, live.value)
      if (!isLeft) return made
      outcome.done(confirmed, made)
      return null
    } catch (error) {
      if (isLeft) {
        outcome.failed(confirmed, error)
        return null
      }
      const refused = themeRefusal(error)
      if (refused.status === 409 && refused.reason === 'changed') {
        if (refused.review === null) {
          say(refused.message)
          return 'again'
        }
        show(refused.review, refused.message)
        return 'changed'
      }
      if (isLost(refused)) {
        unsure.value = true
        say(
          'The server’s answer did not arrive, so it may or may not have worked. It is safe to press the ' +
            'button again: nothing is done twice.',
        )
      } else {
        say(refused.message || 'It did not work, and nothing was changed.', refused.list)
        if (refused.reason === 'taken') {
          isDone.value = isOfExisting(review.value!)
          onTaken()
        }
      }
      return null
    } finally {
      confirming.value = false
    }
  }

  function reset(): void {
    show(null)
    unsure.value = false
  }

  return {
    review,
    live,
    message,
    list,
    confirming,
    unsure,
    isDone,
    mayBeConfirmed,
    show,
    say,
    confirm,
    reset,
  }
}
