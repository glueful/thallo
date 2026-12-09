import { literalUnits, type LiteralUnits } from './schema'
import type { LiteralValue, StyleValue } from './types'

// Custom style values spec §1–2: a typed length, `{type: 'literal', number, unit}`, checked as
// `Thallo\Contracts\Style\LiteralValue::check` checks it — a unit the path offers, the number
// rounded to three places and inside that unit's bounds.

export function isLiteral(value: unknown): value is LiteralValue {
  return (
    typeof value === 'object' && value !== null && (value as { type?: unknown }).type === 'literal'
  )
}

/** A number as the server writes it: three places at most, never exponent notation. */
export function formatNumber(n: number): string {
  return String(Math.round(n * 1000) / 1000)
}

/** CSS text for a literal: `420px`, `4.5rem`. */
export function formatLiteral(value: LiteralValue): string {
  return formatNumber(value.number) + value.unit
}

/**
 * What is wrong with a number and unit for these units, in a few words; null when it is valid.
 * `raw` is what was typed, so an empty field reads as such rather than as zero.
 */
export function literalError(units: LiteralUnits, raw: string, unit: string): string | null {
  const bounds = units[unit]
  if (bounds === undefined) return 'Choose a unit'
  if (raw.trim() === '') return 'Enter a number'
  const n = Number(raw)
  if (!Number.isFinite(n)) return 'Enter a number'
  const rounded = Math.round(n * 1000) / 1000
  if (rounded < bounds.min || rounded > bounds.max) {
    return `Between ${formatNumber(bounds.min)} and ${formatNumber(bounds.max)}`
  }
  return null
}

/** The literal a valid number and unit make, rounded as the server stores it. */
export function toLiteral(raw: string, unit: string): LiteralValue {
  const n = Math.round(Number(raw) * 1000) / 1000
  return { type: 'literal', number: Object.is(n, -0) ? 0 : n, unit }
}

/** Whether a value may be placed on a path: anything but a literal, or a literal its units take. */
export function placeable(path: string, value: StyleValue): boolean {
  if (value.type !== 'literal') return true
  const units = literalUnits(path)
  return units !== null && literalError(units, String(value.number), value.unit) === null
}

/** The message where a block's template cannot draw a custom value on the target (spec §5). */
export const CUSTOM_NEEDS_TEMPLATE = "This block's template needs updating to use custom values"

/** Where a row may offer Custom: on, or shown disabled because the template cannot draw it. */
export type CustomAvailability = 'on' | 'needs-template'

/** What a control's Custom entry needs: the row's units, the literal in force, and any reason it is off. */
export interface CustomOffer {
  units: LiteralUnits
  value: LiteralValue | null
  /** Why Custom cannot be chosen here; null when it can. */
  unavailable: string | null
}

/** A row's Custom entry, or null where the row takes no literal or the context does not offer it. */
export function customOffer(
  units: LiteralUnits | null | undefined,
  availability: CustomAvailability | undefined,
  value: StyleValue | null,
): CustomOffer | null {
  if (!units || availability === undefined) return null
  return {
    units,
    value: isLiteral(value) ? value : null,
    unavailable: availability === 'needs-template' ? CUSTOM_NEEDS_TEMPLATE : null,
  }
}
