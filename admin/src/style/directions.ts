// The one direction picker (gradient backgrounds and overlay fade specs): a background gradient's
// direction and an overlay fade's share it, Up first. An angle points from the solid (or From) end
// to the clear (or Fade to) end, as in CSS: Up is 0deg, solid at the bottom.
export const DIRECTIONS = ['up', 'down', 'across', 'diagonal', 'radial']
export const DIRECTION_ICONS: Record<string, string> = {
  up: 'i-lucide-arrow-up',
  down: 'i-lucide-arrow-down',
  across: 'i-lucide-arrow-right',
  diagonal: 'i-lucide-arrow-down-right',
  radial: 'i-lucide-circle-dot',
}
export const DIRECTION_LABELS: Record<string, string> = {
  up: 'Up',
  down: 'Down',
  across: 'Across',
  diagonal: 'Diagonal',
  radial: 'Radial',
}
/** Each linear direction's angle, in degrees. */
export const DIRECTION_ANGLES: Record<string, number> = {
  up: 0,
  down: 180,
  across: 90,
  diagonal: 135,
}
