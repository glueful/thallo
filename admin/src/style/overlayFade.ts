// Overlay fade spec, "Inspector": what the preview says about a fade's angle.

const SIDES = [
  'top',
  'top right',
  'right',
  'bottom right',
  'bottom',
  'bottom left',
  'left',
  'top left',
]

/** The side a fade at this angle is solid on: the angle points to the clear end, so the opposite one. */
export function solidEnd(angleDeg: number): string {
  return sideOf(angleDeg + 180)
}

/** The side a fade at this angle is clear on. */
export function clearEnd(angleDeg: number): string {
  return sideOf(angleDeg)
}

function sideOf(deg: number): string {
  const step = Math.round((((deg % 360) + 360) % 360) / 45) % 8
  return SIDES[step]!
}

/**
 * Overlay control spec, Part 2: the stops as CSS draws them — an end before the start moves to the
 * start (the colour-stop fix-up), a hard edge there.
 */
export function effectiveStops(start: number, end: number): { start: number; end: number } {
  return { start, end: Math.max(start, end) }
}
