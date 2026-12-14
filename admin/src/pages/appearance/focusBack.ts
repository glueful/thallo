import { nextTick } from 'vue'

const inGallery = () =>
  document.querySelector<HTMLElement>('[data-test="theme-gallery"] [tabindex="0"]')

/** A button that is switched off loses the focus too, only not at once in every browser. */
export function isFocusLost(): boolean {
  const now = document.activeElement
  return now === null || now === document.body || now.matches(':disabled')
}

/**
 * Gives the focus back to a card's menu when its dialog closes: the menu's item that opened it is gone. Where
 * the card is gone as well, the gallery's chosen card gets it, so that the keyboard goes on from there.
 */
export function focusBack(event: Event, from: HTMLElement | null | undefined): void {
  const to = from?.isConnected ? from : from && inGallery()
  if (!to) return
  event.preventDefault()
  to.focus()
}

/** For a card that goes after its menu got the focus back. */
export async function focusGallery(): Promise<void> {
  await nextTick()
  if (isFocusLost()) inGallery()?.focus()
}

/**
 * The button of a dialog is switched off while it works, and may be gone or wait for a tick afterwards: the
 * focus goes back to it where it can be pressed, or else to the dialog.
 */
export async function keepFocus(button: HTMLElement | undefined): Promise<void> {
  await nextTick()
  const dialog = document.querySelector<HTMLElement>('[role="dialog"]')
  if (!isFocusLost() && dialog?.contains(document.activeElement)) return
  const isThere = button?.isConnected && !button.matches(':disabled')
  ;(isThere ? button : dialog)?.focus({ preventScroll: true })
}
