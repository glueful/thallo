// A change to the themes, as its owner confirms it: the review on the screen, and what came of confirming
// it. What is sent is always the token of THAT review, so nothing is approved that was not shown. Where visitors
// would lose content by it, that is looked for and confirmed here too: each review begins with its own list.
import { computed, onScopeDispose, ref, shallowRef } from 'vue'
import { themeRefusal, type ChangedThemes, type ThemeReview } from '@/queries/themes'
import { contentLossOf } from '@/queries/contentLoss'
import { isLost, isOfExisting, liveOn, subjectOf, toTick } from '@/utils/themeReview'
import { useContentLoss } from './useContentLoss'
import { useThemeOutcome } from './useThemeOutcome'

const LOOKED_AGAIN =
  'What visitors would no longer see had to be looked for again, so nothing was changed yet.'

interface Dialog {
  /** Somebody else was first, with the name or with the change: the list of themes is out of date. */
  onTaken: () => void
  /** Asks for a new review of the same change, and shows it. */
  renew: () => void
  /** Confirms once more what was confirmed, with this in the place of its list; see `confirm`. */
  goOn: (hide: string | null) => void
  /** What its button says. */
  button: () => string
}

export function useThemeConfirmation({ onTaken, renew, goOn, button }: Dialog) {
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

  const contentLoss = useContentLoss(goOn, undefined, {
    button: () => `“${button()}”`,
    done: 'changed',
  })

  const mayBeConfirmed = computed(
    () =>
      review.value?.installable === true &&
      (liveOn(review.value).length === 0 || live.value) &&
      !contentLoss.isWaiting.value,
  )

  /**
   * Why the button is off, where its owner can do something about it or has to wait.
   *
   * @param to what it does: "replace it"
   * @param trust whether that box is ticked, where there is one
   */
  function whyNot(to: string, trust?: boolean): string {
    if (review.value === null || confirming.value) return ''
    const stage = contentLoss.stage.value
    const content = `content that ${subjectOf(review.value)} would hide`
    if (stage === 'searching') return `Thallo is still looking for ${content}.`
    if (stage === 'failed')
      return `Thallo could not finish looking for ${content}. Try again above.`
    const hide = stage === 'ready' ? contentLoss.hide.value : undefined
    return toTick(review.value, { live: live.value, trust, hide }, to)
  }

  function say(text = '', rows: string[] = []): void {
    message.value = text
    list.value = rows
  }

  /** @param why it takes the place of another review of the same change; none: of nothing */
  function show(next: ThemeReview | null, why = ''): void {
    review.value = next
    live.value = false
    isDone.value = false
    say(why)
    beginLoss(why !== '')
    // With a reason, it takes the place of one whose name was free.
    if (why !== '' && next !== null && next.taken !== null) onTaken()
  }

  /**
   * Starts with what the review on the screen would hide. Of one that cannot be confirmed nobody has to know.
   *
   * @param isNext it takes the place of a review of the same change
   */
  function beginLoss(isNext = false): void {
    const { installable, disappears } = review.value ?? {}
    contentLoss.begin((installable && disappears) || null, renew, isNext)
  }

  /** What the last press confirmed. */
  let confirmed: { review: ThemeReview; live: boolean } | null = null

  /**
   * @param goesOn for what goes on by itself after a press: it sends what was confirmed then, whatever was
   *        ticked since, with this as what confirms its list
   * @returns what was made; 'changed' when a new review is on the screen; 'listed' when there is a list with
   *          the same review; 'again' when one has to be asked for; null when the same one can be confirmed again, or when the page was left
   */
  async function confirm<T extends ChangedThemes>(
    send: (token: string, live: boolean, hide: string | null) => Promise<T>,
    goesOn?: { hide: string | null },
  ): Promise<T | 'changed' | 'listed' | 'again' | null> {
    if (confirming.value) return null
    if (goesOn === undefined) {
      if (!mayBeConfirmed.value) return null
      contentLoss.pressed()
      confirmed = { review: review.value!, live: live.value }
    }
    const asked = confirmed!
    const hide =
      goesOn?.hide ?? (contentLoss.loss.value?.asks ? contentLoss.confirmation.value : null)
    const round = contentLoss.round()
    confirming.value = true
    say()
    let error: unknown
    try {
      const made = await send(asked.review.token, asked.live, hide)
      outcome.warn(made)
      if (!isLeft) return made
      outcome.done(asked.review, made)
      return null
    } catch (e) {
      error = e
    } finally {
      confirming.value = false
    }
    if (isLeft) {
      outcome.failed(asked.review, error)
      return null
    }
    const refused = themeRefusal(error)
    if (contentLossOf(error) !== null) {
      if (refused.review !== null) {
        show(refused.review, `${LOOKED_AGAIN} Here is a new review: look at it, and confirm it.`)
        return 'changed'
      }
      say(LOOKED_AGAIN)
      contentLoss.take(error, round)
      // Where nothing is asked it goes on by itself, and there is no list.
      return contentLoss.stage.value === null ? null : 'listed'
    }
    contentLoss.take(error, round) // a search that is gone is not waited for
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
    contentLoss,
    beginLoss,
    whyNot,
    show,
    say,
    confirm,
    reset,
  }
}
