// What came of a change to the themes: said, and read again by whatever shows it. For the page where the
// change was made, and for after that page was left: what is here needs no component.
import { useQueryCache } from '@pinia/colada'
import { qk } from '@/queries/keys'
import { themeRefusal, type ChangedThemes, type ThemeReview } from '@/queries/themes'
import { isLost, isOfExisting, liveOn } from '@/utils/themeReview'
import { useAppearanceChanges } from './useAppearanceChanges'
import { useNotify } from './useNotify'

const DID = {
  install: 'installed',
  duplicate: 'created',
  replace: 'replaced',
  restore: 'restored',
  delete: 'deleted',
}

/** @param changes the caller's own, which then does not hear of what it did itself */
export function useThemeOutcome(changes = useAppearanceChanges()) {
  const queryCache = useQueryCache()
  const notify = useNotify()

  /** @param isLive whether visitors got another theme, or another version, by it */
  function changed(isLive: boolean): void {
    changes.notify('themes')
    if (!isLive) return
    for (const key of [['settings', 'general'], qk.styleSchema(), qk.blockTypes()]) {
      // What is shown stays when it cannot be read again.
      queryCache.invalidateQueries({ key }).catch(() => undefined)
    }
    changes.notify('appearance')
  }

  /** It was made all the same. No other place says this, so it stays until it is closed. */
  function warn(made: ChangedThemes): void {
    if (made.notice) notify.warning('Look at your latest pages', made.notice, { stays: true })
  }

  const nameOf = (review: ThemeReview) =>
    review.action === 'duplicate' ? `Theme “${review.destination}”` : review.card.title

  function done(review: ThemeReview, made: ChangedThemes & { left_behind?: string | null }): void {
    const isLive = liveOn(review).length > 0
    changed(isLive)
    notify.success(
      review.action === 'restore'
        ? `The previous version of ${nameOf(review)} is back`
        : `${nameOf(review)} was ${DID[review.action]}`,
      isLive ? 'Visitors see it on the next page view.' : (made.left_behind ?? undefined),
    )
  }

  function failed(review: ThemeReview, error: unknown): void {
    const refused = themeRefusal(error)
    if (isLost(refused)) {
      changed(true) // it may have been
      notify.warning(
        `It is not known whether ${nameOf(review)} was ${DID[review.action]}`,
        'The server’s answer did not arrive. Look at the themes under Site › Appearance.',
      )
      return
    }
    changed(false) // the lists may be out of date
    if (refused.reason === 'taken' && isOfExisting(review)) notify.success(refused.message)
    else notify.error(error, `${nameOf(review)} was not ${DID[review.action]}`)
  }

  return { changed, warn, done, failed }
}
