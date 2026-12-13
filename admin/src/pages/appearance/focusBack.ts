/**
 * Gives the focus back to a card's menu when its dialog closes: the menu's item that opened it is gone. Where
 * the card is gone as well, the gallery's chosen card gets it, so that the keyboard goes on from there.
 */
export function focusBack(event: Event, from: HTMLElement | null | undefined): void {
  const to = from?.isConnected
    ? from
    : from && document.querySelector<HTMLElement>('[data-test="theme-gallery"] [tabindex="0"]')
  if (!to) return
  event.preventDefault()
  to.focus()
}
